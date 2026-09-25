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
 * - Asumsi waktu pengukuran: ROB pada laporan tanggal D dibaca sebagai saldo
 *   awal hari D, dan pemakaian D terjadi pada hari itu juga. Maka
 *   saldo akhir D yang diharapkan = saldo akhir D-1 - pemakaian D + pengiriman D.
 *   Bila sebenarnya ROB dibaca pada akhir hari, selisihnya bergeser satu hari.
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
        $rows = DB::table('vessel_consumption_daily')
            ->where('vessel_id', $vesselId)
            ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('report_date')
            ->orderByDesc('session_type')
            ->get();

        return $this->walk($rows->all(), $vesselId);
    }

    /**
     * @return array<string, mixed>
     */
    public function fleet(Carbon $start, Carbon $end): array
    {
        $rows = DB::table('vessel_consumption_daily')
            ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('vessel_id')->orderBy('report_date')->orderByDesc('session_type')
            ->get();

        $vessels = [];
        foreach ($rows->groupBy('vessel_id') as $vesselId => $vesselRows) {
            $result = $this->walk($vesselRows->all(), $vesselId);
            if ($result['comparable_days'] > 0) {
                $vessels[] = $result;
            }
        }

        usort($vessels, fn ($a, $b) => abs($b['unexplained_l']) <=> abs($a['unexplained_l']));

        return [
            'vessels' => $vessels,
            'vessels_with_data' => count($vessels),
            'largest_negative' => collect($vessels)->filter(fn ($v) => $v['unexplained_l'] < -self::NOISE_LITERS)
                ->sortBy('unexplained_l')->take(5)->values()->all(),
            'largest_positive' => collect($vessels)->filter(fn ($v) => $v['unexplained_l'] > self::NOISE_LITERS)
                ->sortByDesc('unexplained_l')->take(5)->values()->all(),
            'noise_threshold_l' => self::NOISE_LITERS,
            'distinct_dates' => DB::table('vessel_consumption_daily')
                ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()])
                ->distinct()->count('report_date'),
            'note' => 'Saldo akhir hari D yang diharapkan dihitung dari saldo akhir D-1 dikurangi pemakaian D, '
                .'dengan asumsi ROB dibaca pada awal hari. Selisih yang tersisa bisa berarti pengiriman yang '
                .'tidak tercatat, kehilangan, atau salah pengukuran. Data pengiriman tidak ada di keempat '
                .'dokumen ini, sehingga selisih positif belum bisa dipastikan sebagai pengiriman.',
        ];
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
                $days[$date] = ['date' => $date, 'hsd' => null, 'mfo' => null, 'consumed' => 0.0, 'sessions' => []];
            }
            $days[$date]['sessions'][] = $row->session_type;
            $days[$date]['hsd'] = $row->rob_hsd !== null ? (float) $row->rob_hsd : $days[$date]['hsd'];
            $days[$date]['mfo'] = $row->rob_mfo !== null ? (float) $row->rob_mfo : $days[$date]['mfo'];
            $days[$date]['consumed'] += (float) $row->me_hsd + (float) $row->ae_hsd
                + (float) $row->boiler_hsd + (float) $row->genset_consum_hsd
                + (float) $row->me_mfo + (float) $row->ae_mfo + (float) $row->boiler_mfo;
        }
        ksort($days);

        $series = array_values($days);
        $comparable = 0;
        $unexplained = 0.0;
        $breaks = [];
        $gaps = 0;

        $previous = null;
        foreach ($series as $day) {
            $closing = $day['hsd'] !== null ? $day['hsd'] : $day['mfo'];
            if ($previous !== null && $previous['closing'] !== null && $closing !== null) {
                $expected = $previous['closing'] - $day['consumed'];
                $delta = $closing - $expected;
                $comparable++;
                $unexplained += $delta;

                $dayFrom = Carbon::parse($previous['date']);
                $dayTo = Carbon::parse($day['date']);
                $spanDays = $dayFrom->diffInDays($dayTo);
                if ($spanDays > 1) {
                    $gaps++;
                }

                if (abs($delta) > self::NOISE_LITERS) {
                    $breaks[] = [
                        'date' => $day['date'],
                        'previous_date' => $previous['date'],
                        'span_days' => $spanDays,
                        'opening' => round($previous['closing'], 1),
                        'consumed' => round($day['consumed'], 1),
                        'expected' => round($expected, 1),
                        'actual' => round($closing, 1),
                        'delta' => round($delta, 1),
                        'direction' => $delta < 0 ? 'berkurang_tanpa_keterangan' : 'bertambah_tanpa_keterangan',
                        'sessions' => $day['sessions'],
                    ];
                }
            }
            $previous = ['date' => $day['date'], 'closing' => $closing];
        }

        return [
            'vessel_id' => $vesselId,
            'days_with_rob' => count(array_filter($series, fn ($d) => $d['hsd'] !== null || $d['mfo'] !== null)),
            'comparable_days' => $comparable,
            'gaps' => $gaps,
            'unexplained_l' => round($unexplained, 1),
            'abs_unexplained_l' => round(abs($unexplained), 1),
            'unexplained_per_comparable_day' => $comparable > 0 ? round($unexplained / $comparable, 1) : null,
            'breaks' => $breaks,
        ];
    }
}
