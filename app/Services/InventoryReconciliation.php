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
 * - Pemakaian pada tanggal tanpa laporan tidak tercatat, jadi perbandingan yang
 *   melewati tanggal seperti itu tidak dijumlahkan; jumlahnya ditampilkan.
 * - Selisih yang kembali pada perbandingan berikutnya (salah ketik ROB, ROB
 *   belum diperbarui, atau pemakaian tercatat di hari lain) tidak dijumlahkan.
 * - Kenaikan dan penurunan dijumlah terpisah supaya pengisian tidak menutupi
 *   penurunan yang tidak terjelaskan.
 */
class InventoryReconciliation
{
    /** Selisih di bawah ini dianggap pembulatan pengukuran, bukan selisih berarti. */
    private const NOISE_LITERS = 50;

    /** Lonjakan dianggap kembali bila besar kembalinya berbeda paling banyak sekian dari besar lonjakannya. */
    private const TYPO_RETURN_SHARE = .1;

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

        // Dikumpulkan dengan loop biasa: menggabungkan larik berkunci MFO/HSD membuat kapal saling menimpa.
        $lists = ['decrease' => [], 'increase' => []];
        $typos = [];
        $totals = ['comparisons' => 0, 'exact' => 0, 'skipped' => 0];
        foreach ($vessels as $vessel) {
            foreach ($vessel['by_fuel'] as $fuel) {
                $totals['comparisons'] += $fuel['comparable_days'];
                $totals['exact'] += $fuel['exact'];
                $totals['skipped'] += $fuel['skipped'];
                foreach ($lists as $kind => $entries) {
                    $own = array_filter($fuel['breaks'], fn ($break) => ($kind === 'decrease') === ($break['delta'] < 0));
                    if ($own === []) {
                        continue;
                    }
                    usort($own, fn ($a, $b) => abs($b['delta']) <=> abs($a['delta']));
                    $lists[$kind][] = ['vessel_id' => $vessel['vessel_id'], 'fuel' => $fuel['fuel'], 'total_l' => $fuel[$kind.'_l'],
                        'count' => $fuel[$kind.'_n'], 'largest_date' => $own[0]['date'], 'largest_l' => $own[0]['delta'],
                        'sessions' => $own[0]['sessions']];
                }
                foreach ($fuel['typos'] as $typo) {
                    $typos[] = ['vessel_id' => $vessel['vessel_id']] + $typo;
                }
            }
        }
        usort($lists['decrease'], fn ($a, $b) => $a['total_l'] <=> $b['total_l']);
        usort($lists['increase'], fn ($a, $b) => $b['total_l'] <=> $a['total_l']);
        usort($typos, fn ($a, $b) => abs($b['value'] - $b['before']) <=> abs($a['value'] - $a['before']));

        return [
            'vessels' => $vessels,
            'vessels_with_data' => collect($vessels)->pluck('vessel_id')->unique()->count(),
            ...$totals,
            'decreases' => array_slice($lists['decrease'], 0, 5),
            'increases' => array_slice($lists['increase'], 0, 5),
            'typos' => array_slice($typos, 0, 5),
            'typo_count' => count($typos),
            'noise_threshold_l' => self::NOISE_LITERS,
            'distinct_dates' => (clone $query)->distinct()->count('d.report_date'),
            'note' => 'MFO dan HSD dihitung terpisah. Sisa stok yang diharapkan = sisa stok sebelumnya dikurangi semua pemakaian '
                .'yang tercatat sesudahnya, dengan anggapan ROB adalah sisa di akhir periode laporan. Perbandingan hanya dijumlahkan kalau setiap '
                .'tanggal di antaranya punya laporan, karena pemakaian di hari tanpa laporan tidak tercatat. Selisih yang kembali di laporan berikutnya '
                .'(arahnya berlawanan, besarnya berbeda paling banyak 10%) tidak dijumlahkan. Biasanya penyebabnya ROB salah ketik, ROB belum diperbarui, '
                .'atau pemakaian tercatat di hari lain, bukan pengisian atau kehilangan. Kenaikan dan penurunan '
                .'dijumlah terpisah. Data pengisian BBM tidak ada di keempat jenis laporan ini, jadi kenaikan belum bisa dipastikan sebagai pengisian.',
        ];
    }

    private function dailyQuery(Carbon $start, Carbon $end, ?string $vesselId, ?string $routeKey)
    {
        $query = DB::table('vessel_consumption_daily as d')
            ->select(['d.vessel_id', 'd.report_date', 'd.session_type', 'd.rob_mfo', 'd.rob_hsd',
                'd.me_mfo', 'd.me_hsd', 'd.ae_mfo', 'd.ae_hsd', 'd.boiler_mfo', 'd.boiler_hsd', 'd.genset_consum_hsd'])
            ->whereNotIn('d.vessel_id', MaritimeNames::EXCLUDED_VESSELS)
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

        $byFuel = [];
        $breaks = [];
        $comparableDates = [];
        foreach (['MFO' => ['mfo', 'consumed_mfo'], 'HSD' => ['hsd', 'consumed_hsd']] as $fuel => [$balance, $consumedKey]) {
            $comparisons = $this->comparisons($series, $fuel, $balance, $consumedKey);
            [$typos, $typoIndexes] = $this->typos($comparisons, $fuel);
            $result = ['fuel' => $fuel, 'comparable_days' => 0, 'skipped' => 0, 'exact' => 0, 'increase_l' => 0.0, 'increase_n' => 0,
                'decrease_l' => 0.0, 'decrease_n' => 0, 'typos' => $typos, 'breaks' => []];
            foreach ($comparisons as $index => $comparison) {
                if (! $comparison['complete']) {
                    $result['skipped']++;

                    continue;
                }
                $result['comparable_days']++;
                $comparableDates[$comparison['previous_date'].'|'.$comparison['date']] = true;
                if (isset($typoIndexes[$index])) {
                    continue;
                }
                if (abs($comparison['delta']) <= self::NOISE_LITERS) {
                    $result['exact']++;

                    continue;
                }
                $kind = $comparison['delta'] < 0 ? 'decrease' : 'increase';
                $result[$kind.'_l'] = round($result[$kind.'_l'] + $comparison['delta'], 1);
                $result[$kind.'_n']++;
                unset($comparison['complete']);
                $result['breaks'][] = $comparison + ['direction' => $kind === 'decrease' ? 'berkurang_tanpa_keterangan' : 'bertambah_tanpa_keterangan'];
            }
            $byFuel[$fuel] = $result;
            $breaks = array_merge($breaks, $result['breaks']);
        }

        return [
            'vessel_id' => $vesselId,
            'days_with_rob' => count(array_filter($series, fn ($d) => $d['hsd'] !== null || $d['mfo'] !== null)),
            'comparable_days' => count($comparableDates),
            'by_fuel' => $byFuel,
            'breaks' => $breaks,
        ];
    }

    /**
     * Setiap pasangan dua sisa stok yang diketahui. Lengkap bila setiap tanggal sesudah sisa sebelumnya punya laporan,
     * karena pemakaian tanggal tanpa laporan tidak tercatat.
     *
     * @return array<int, array<string, mixed>>
     */
    private function comparisons(array $series, string $fuel, string $balance, string $consumedKey): array
    {
        $comparisons = [];
        $previous = null;
        $consumed = 0.0;
        $reportedDays = 0;
        foreach ($series as $day) {
            if ($previous !== null) {
                $consumed += (float) $day[$consumedKey];
                $reportedDays++;
            }
            if ($day[$balance] === null) {
                continue;
            }
            if ($previous !== null) {
                // Date-only calendar interval; UTC prevents DST from changing a day count.
                $span = (int) round((strtotime($day['date'].' UTC') - strtotime($previous['date'].' UTC')) / 86400);
                $expected = $previous['closing'] - $consumed;
                $comparisons[] = ['fuel' => $fuel, 'date' => $day['date'], 'previous_date' => $previous['date'], 'span_days' => $span,
                    'complete' => $reportedDays === $span, 'opening' => round($previous['closing'], 1), 'consumed' => round($consumed, 1),
                    'expected' => round($expected, 1), 'actual' => round($day[$balance], 1), 'delta' => round($day[$balance] - $expected, 1),
                    'sessions' => $day['sessions']];
            }
            $previous = ['date' => $day['date'], 'closing' => $day[$balance]];
            $consumed = 0.0;
            $reportedDays = 0;
        }

        return $comparisons;
    }

    /**
     * Selisih yang kembali pada perbandingan berikutnya (arah berlawanan, besar hampir sama): salah ketik ROB,
     * ROB belum diperbarui, atau pemakaian tercatat di hari lain. Bukan pengisian atau kehilangan.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, true>}
     */
    private function typos(array $comparisons, string $fuel): array
    {
        $typos = [];
        $indexes = [];
        foreach ($comparisons as $index => $comparison) {
            $next = $comparisons[$index + 1] ?? null;
            if (isset($indexes[$index]) || $next === null || abs($comparison['delta']) <= self::NOISE_LITERS
                || $comparison['delta'] * $next['delta'] >= 0
                || abs(abs($next['delta']) - abs($comparison['delta'])) > self::TYPO_RETURN_SHARE * abs($comparison['delta'])) {
                continue;
            }
            $indexes[$index] = $indexes[$index + 1] = true;
            $typos[] = ['fuel' => $fuel, 'date' => $comparison['date'], 'previous_date' => $comparison['previous_date'],
                'before' => $comparison['opening'], 'value' => $comparison['actual'], 'after' => $next['actual'], 'sessions' => $comparison['sessions']];
        }

        return [$typos, $indexes];
    }
}
