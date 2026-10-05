<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rekonsiliasi inventaris harian dari sisa onboard (ROB).
 *
 * Untuk satu kapal, sisa hari berikutnya seharusnya sama dengan sisa hari ini
 * dikurangi pemakaian, ditambah pengiriman. Selisih yang tersisa tidak bisa
 * dijelaskan oleh pemakaian — bisa berupa pengiriman yang tidak tercatat,
 * kehilangan, penguapan, atau salah pengukuran.
 *
 * Batasan yang harus dinyatakan, bukan disembunyikan:
 * - Data pengiriman (Bunker Delivery Note) tidak ada di empat dokumen ini,
 *   sehingga selisih positif tidak bisa dipastikan sebagai pengiriman.
 * - Asumsi sementara: ROB tanggal D adalah saldo akhir periode laporan D.
 *   Saldo berikutnya = saldo sebelumnya - konsumsi di antaranya + penerimaan.
 *   Bila ROB sebenarnya saldo awal, jendela konsumsi bergeser satu periode.
 *   Perlu dikonfirmasi ke pemilik data.
 * - Laporan harian hanya mencakup HSD dan MFO; oli mesin dan oli hidrolis ada
 *   di laporan noon, tidak di sini.
 * - Kalau ada hari yang hilang di tengah, selisihnya mewakili rentang beberapa
 *   hari, bukan satu hari. Hari yang hilang ditandai.
 */
class InventoryReconciliation
{
    /** Selisih di bawah ini dianggap pembulatan pengukuran, bukan selisih berarti. */
    private const NOISE_LITERS = 50;

    public function forVessel(string $vesselId, Carbon $start, Carbon $end): array
    {
        $rows = $this->dailyQuery($start, $end, $vesselId, null)
            ->orderBy('d.report_date')->orderByDesc('d.session_type')->get();

        return $this->walk($rows->all(), $vesselId);
    }

    /**
     * @return array<string, mixed>
     */
    public function fleet(Carbon $start, Carbon $end, ?string $vesselId = null, ?string $routeKey = null): array
    {
        $query = $this->dailyQuery($start, $end, $vesselId, $routeKey);
        $rows = (clone $query)->orderBy('d.vessel_id')->orderBy('d.report_date')
            ->orderByDesc('d.session_type')->get();

        $vessels = [];
        $groups = $rows->groupBy(fn ($row) => $row->vessel_id.'|'.($row->inventory_partition ?? 'all'));
        foreach ($groups as $groupRows) {
            $group = $groupRows->first();
            $result = $this->walk($groupRows->all(), $group->vessel_id);
            if ($result['comparable_days'] > 0) {
                $result['partition_id'] = $group->inventory_partition ?? null;
                $vessels[] = $result;
            }
        }

        $sortValue = fn (array $vessel): float => max(array_map(
            fn (array $fuel): float => (float) ($fuel['abs_unexplained_l'] ?? 0),
            $vessel['by_fuel']
        ));
        usort($vessels, fn ($a, $b) => $sortValue($b) <=> $sortValue($a));
        $entries = collect($vessels)->flatMap(fn (array $vessel) => collect($vessel['by_fuel'])
            ->map(fn (array $fuel) => [
                'vessel_id' => $vessel['vessel_id'],
                'fuel' => $fuel['fuel'],
                'unexplained_l' => $fuel['unexplained_l'],
                'comparable_days' => $fuel['comparable_days'],
            ]))->filter(fn (array $entry) => abs((float) $entry['unexplained_l']) > self::NOISE_LITERS);

        return [
            'vessels' => $vessels,
            'vessels_with_data' => collect($vessels)->pluck('vessel_id')->unique()->count(),
            'largest_negative' => $entries->filter(fn ($entry) => $entry['unexplained_l'] < 0)
                ->sortBy('unexplained_l')->take(5)->values()->all(),
            'largest_positive' => $entries->filter(fn ($entry) => $entry['unexplained_l'] > 0)
                ->sortByDesc('unexplained_l')->take(5)->values()->all(),
            'noise_threshold_l' => self::NOISE_LITERS,
            'distinct_dates' => (clone $query)->distinct()->count('d.report_date'),
            'note' => 'MFO dan HSD direkonsiliasi terpisah. Saldo akhir hari D yang diharapkan dihitung dari '
                .'saldo pengukuran sebelumnya dikurangi semua konsumsi tercatat setelahnya sampai D, dengan asumsi ROB adalah saldo akhir periode laporan. Selisih '
                .'yang tersisa bisa berarti pengiriman yang tidak tercatat, kehilangan, atau salah pengukuran. '
                .'Data pengiriman tidak ada di keempat dokumen ini, sehingga selisih positif belum bisa dipastikan '
                .'sebagai pengiriman.',
        ];
    }

    private function dailyQuery(Carbon $start, Carbon $end, ?string $vesselId, ?string $routeKey)
    {
        $query = DB::table('vessel_consumption_daily as d')
            ->select(['d.vessel_id', 'd.report_date', 'd.session_type', 'd.rob_mfo', 'd.rob_hsd',
                'd.me_mfo', 'd.me_hsd', 'd.ae_mfo', 'd.ae_hsd', 'd.boiler_mfo', 'd.boiler_hsd', 'd.genset_consum_hsd'])
            ->whereBetween('d.report_date', [$start->toDateString(), $end->toDateString()]);
        if ($vesselId) {
            $query->where('d.vessel_id', $vesselId);
        }
        if ($routeKey !== null && str_contains($routeKey, '|')) {
            [$origin, $destination] = explode('|', $routeKey, 2);
            $voyage = fn () => DB::table('voyages as rv')
                ->select('rv.id')
                ->whereColumn('rv.vessel_id', 'd.vessel_id')
                ->where('rv.departure_port', $origin)->where('rv.destination', $destination)
                ->whereNotNull('rv.departure_at')->whereNotNull('rv.arrival_at')
                ->whereNotNull('rv.departure_payload')->where('rv.distance_nm', '>', 0)
                ->whereRaw('d.report_date BETWEEN DATE(rv.departure_at) AND DATE(rv.arrival_at)');
            $query->whereExists($voyage);
            $query->selectSub($voyage()->orderBy('rv.departure_at')->limit(1), 'inventory_partition');
        }

        return $query;
    }

    /**
     * @param  array<int, object>  $rows
     * @return array<string, mixed>
     */
    private function walk(array $rows, string $vesselId): array
    {
        $days = [];
        foreach ($rows as $row) {
            $date = substr((string) $row->report_date, 0, 10);
            if (! isset($days[$date])) {
                $days[$date] = [
                    'date' => $date, 'hsd' => null, 'mfo' => null,
                    'consumed_hsd' => 0.0, 'consumed_mfo' => 0.0, 'sessions' => [],
                ];
            }
            $days[$date]['sessions'][] = $row->session_type;
            $days[$date]['hsd'] = $row->rob_hsd !== null ? (float) $row->rob_hsd : $days[$date]['hsd'];
            $days[$date]['mfo'] = $row->rob_mfo !== null ? (float) $row->rob_mfo : $days[$date]['mfo'];
            $days[$date]['consumed_hsd'] += (float) $row->me_hsd + (float) $row->ae_hsd
                + (float) $row->boiler_hsd + (float) $row->genset_consum_hsd;
            $days[$date]['consumed_mfo'] += (float) $row->me_mfo + (float) $row->ae_mfo
                + (float) $row->boiler_mfo;
        }
        ksort($days);
        $series = array_values($days);

        $definitions = [
            'MFO' => ['balance' => 'mfo', 'consumed' => 'consumed_mfo'],
            'HSD' => ['balance' => 'hsd', 'consumed' => 'consumed_hsd'],
        ];
        $byFuel = [];
        $breaks = [];
        $comparableDates = [];
        $gaps = 0;

        foreach ($definitions as $fuel => $definition) {
            $previous = null;
            $comparable = 0;
            $unexplained = 0.0;
            $fuelBreaks = [];
            $fuelGaps = 0;
            $consumedSincePrevious = 0.0;

            foreach ($series as $day) {
                if ($previous !== null) {
                    $consumedSincePrevious += (float) $day[$definition['consumed']];
                }
                $closing = $day[$definition['balance']];
                if ($closing === null) {
                    continue;
                }
                if ($previous !== null) {
                    $consumed = $consumedSincePrevious;
                    $expected = $previous['closing'] - $consumed;
                    $delta = $closing - $expected;
                    $comparable++;
                    $unexplained += $delta;
                    $comparableDates[$previous['date'].'|'.$day['date']] = true;

                    // Date-only calendar interval; UTC prevents DST from changing a day count.
                    $spanDays = (strtotime($day['date'].' UTC') - strtotime($previous['date'].' UTC')) / 86400;
                    if ($spanDays > 1) {
                        $fuelGaps++;
                        $gaps = max($gaps, $fuelGaps);
                    }
                    if (abs($delta) > self::NOISE_LITERS) {
                        $fuelBreaks[] = [
                            'fuel' => $fuel,
                            'date' => $day['date'],
                            'previous_date' => $previous['date'],
                            'span_days' => $spanDays,
                            'opening' => round($previous['closing'], 1),
                            'consumed' => round($consumed, 1),
                            'expected' => round($expected, 1),
                            'actual' => round($closing, 1),
                            'delta' => round($delta, 1),
                            'direction' => $delta < 0 ? 'berkurang_tanpa_keterangan' : 'bertambah_tanpa_keterangan',
                            'sessions' => $day['sessions'],
                        ];
                    }
                }
                $previous = ['date' => $day['date'], 'closing' => $closing];
                $consumedSincePrevious = 0.0;
            }

            $byFuel[$fuel] = [
                'fuel' => $fuel,
                'comparable_days' => $comparable,
                'gaps' => $fuelGaps,
                'unexplained_l' => round($unexplained, 1),
                'abs_unexplained_l' => round(abs($unexplained), 1),
                'unexplained_per_comparable_day' => $comparable > 0 ? round($unexplained / $comparable, 1) : null,
                'breaks' => $fuelBreaks,
            ];
            $breaks = array_merge($breaks, $fuelBreaks);
        }

        $comparable = count($comparableDates);
        $withComparisons = array_values(array_filter($byFuel, fn ($fuel) => $fuel['comparable_days'] > 0));
        $unexplained = count($withComparisons) === 1 ? $withComparisons[0]['unexplained_l'] : null;
        $absUnexplained = $unexplained === null ? null : abs($unexplained);

        return [
            'vessel_id' => $vesselId,
            'days_with_rob' => count(array_filter($series, fn ($d) => $d['hsd'] !== null || $d['mfo'] !== null)),
            'comparable_days' => $comparable,
            'gaps' => $gaps,
            'unexplained_l' => $unexplained,
            'abs_unexplained_l' => $absUnexplained,
            'unexplained_per_comparable_day' => $unexplained !== null && $comparable > 0
                ? round($unexplained / $comparable, 1) : null,
            'by_fuel' => $byFuel,
            'breaks' => $breaks,
        ];
    }
}
