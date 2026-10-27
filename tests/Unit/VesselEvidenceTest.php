<?php

namespace Tests\Unit;

use App\Services\VesselEvidence;
use PHPUnit\Framework\TestCase;

class VesselEvidenceTest extends TestCase
{
    public function test_fixed_litres_per_hour_is_found_when_most_full_days_repeat_the_same_rate(): void
    {
        $rows = array_map(fn (int $i) => $this->row(['hours' => [22, 23, 24][$i % 3], 'fuel_me_mfo' => 330 * [22, 23, 24][$i % 3], 'nm' => 220 + $i * 5]), range(0, 23));

        $patterns = VesselEvidence::patterns($rows, 'mfo');

        $this->assertSame(['per_jam'], array_column($patterns, 'code'));
        $this->assertEqualsWithDelta(1.0, $patterns[0]['share'], 1e-9);
        $this->assertEqualsWithDelta(330.0, $patterns[0]['value'], 1e-9);
        $this->assertSame(24, $patterns[0]['days']);
    }

    public function test_fuel_written_in_proportion_to_distance_is_found_as_litres_per_nm(): void
    {
        $rows = array_map(fn (int $i) => $this->row(['nm' => 200 + $i * 7, 'fuel_me_mfo' => 72 * (200 + $i * 7)]), range(0, 23));

        $this->assertSame(['per_nm'], array_column(VesselEvidence::patterns($rows, 'mfo'), 'code'));
    }

    public function test_varied_fuel_or_too_few_full_days_give_no_pattern(): void
    {
        $varied = array_map(fn (int $i) => $this->row(['fuel_me_mfo' => 9000 + 37 * $i, 'nm' => 230 + ($i % 5) * 9]), range(0, 23));
        $few = array_map(fn () => $this->row(['fuel_me_mfo' => 7920]), range(1, 19));
        $short = array_map(fn () => $this->row(['fuel_me_mfo' => 7920, 'hours' => 12]), range(1, 30));

        $this->assertSame([], VesselEvidence::patterns($varied, 'mfo'));
        $this->assertSame([], VesselEvidence::patterns($few, 'mfo'));
        $this->assertSame([], VesselEvidence::patterns($short, 'mfo'));
    }

    public function test_vessel_evidence_counts_the_full_days_that_were_checked(): void
    {
        $rows = [...array_map(fn () => $this->row(['vessel_id' => 'FIX']), range(1, 12)), $this->row(['vessel_id' => 'FIX', 'hours' => 6])];
        $vessel = ['sea_rows' => $rows, 'routes' => [], 'months' => [],
            'headline' => ['rates' => \App\Services\FuelRates::of($rows)]];

        $evidence = VesselEvidence::of($vessel);

        $this->assertSame([12, 'mfo', []], [$evidence['full_days'], $evidence['me_fuel'], $evidence['patterns']]);
    }

    public function test_xmr_flags_a_month_outside_the_natural_process_limits(): void
    {
        $result = VesselEvidence::xmr(['2026-01' => 10, '2026-02' => 12, '2026-03' => 11, '2026-04' => 13, '2026-05' => 12, '2026-06' => 30]);

        $center = 88 / 6;
        $this->assertEqualsWithDelta($center, $result['center'], 1e-9);
        $this->assertEqualsWithDelta($center + 2.66 * 4.8, $result['upper'], 1e-9);
        $this->assertEqualsWithDelta($center - 2.66 * 4.8, $result['lower'], 1e-9);
        $this->assertSame(['2026-06' => 'atas'], $result['signals']);
        $this->assertSame(['2026-06' => 'atas'], $result['outside']);
        // Garis tengah yang diberikan (laju periode, sama dengan angka kartu) dipakai apa adanya; lebar kisaran tetap dari selisih antarbulan.
        $given = VesselEvidence::xmr(['2026-01' => 10, '2026-02' => 12, '2026-03' => 11, '2026-04' => 13, '2026-05' => 12, '2026-06' => 30], 15.0);
        $this->assertEqualsWithDelta([15.0, 15 + 2.66 * 4.8, 15 - 2.66 * 4.8], [$given['center'], $given['upper'], $given['lower']], 1e-9);
    }

    public function test_xmr_flags_eight_months_in_a_row_on_one_side_and_needs_six_months(): void
    {
        $values = [10, 11, 10, 11, 10, 11, 10, 11, 12, 13, 12, 13, 12, 13, 12, 13];
        $months = array_map(fn (int $i) => sprintf('2025-%02d', $i + 1), range(0, 11));
        $months = [...$months, '2026-01', '2026-02', '2026-03', '2026-04'];

        $result = VesselEvidence::xmr(array_combine($months, $values));

        $this->assertSame(array_fill_keys(array_slice($months, 0, 8), 'bawah') + array_fill_keys(array_slice($months, 8), 'atas'), $result['signals']);
        // Sinyal deret 8 bulan, bukan di luar batas: halaman tidak boleh menyebutnya "di luar kisaran".
        $this->assertSame([], $result['outside']);
        $this->assertNull(VesselEvidence::xmr(['2026-01' => 1, '2026-02' => 2, '2026-03' => 3, '2026-04' => 4, '2026-05' => 5]));
    }

    public function test_months_use_every_month_with_a_valid_report_and_center_on_the_period_rate(): void
    {
        $month = fn (string $m, float $nm, int $reports, ?int $meReports = null) => ['month' => $m, 'rates' => [
            'per_nm' => ['reports' => $reports, 'me_reports' => $meReports ?? $reports, 'me' => $nm],
            'per_24h' => ['reports' => $reports, 'mfo' => $nm * 300],
            'per_day' => ['reports' => $reports, 'hsd' => 200.0]]];
        // Desember: 20 laporan sah, tetapi tidak satu pun mencatat BBM mesin utama, jadi titik BBM M/E per NM-nya kosong.
        // Februari hanya 1 laporan: tetap dihitung.
        $months = [$month('2025-12', 80, 20, 0), $month('2026-01', 80, 20), $month('2026-02', 82, 1), $month('2026-03', 81, 20), $month('2026-04', 79, 20),
            $month('2026-05', 80, 20), $month('2026-06', 82, 20), $month('2026-07', 120, 20)];
        $rates = ['per_nm' => ['me' => 85.0], 'per_24h' => ['mfo' => 25500.0], 'per_day' => ['hsd' => 200.0]];

        $result = VesselEvidence::months($months, $rates);

        $this->assertSame([null, 82.0], [$result['me_nm']['points'][0]['value'], $result['me_nm']['points'][2]['value']]);
        $this->assertSame([85.0, 25500.0, 200.0], [$result['me_nm']['center'], $result['mfo_24h']['center'], $result['hsd_day']['center']]);
        $this->assertSame(24000.0, $result['mfo_24h']['points'][0]['value']);
        $this->assertSame(['2026-07' => 'atas'], $result['me_nm']['signals']);
        $this->assertSame(['2026-07' => 'atas'], $result['mfo_24h']['signals']);
        $this->assertSame([], $result['hsd_day']['signals']);
    }

    public function test_recent_signals_are_signals_in_the_last_two_counted_months(): void
    {
        $months = ['me_nm' => ['points' => [['month' => '2026-05', 'value' => 1.0], ['month' => '2026-06', 'value' => 2.0], ['month' => '2026-07', 'value' => null]],
            'signals' => ['2026-01' => 'bawah', '2026-06' => 'atas']], 'mfo_24h' => null,
            'hsd_day' => ['points' => [['month' => '2026-06', 'value' => 1.0], ['month' => '2026-07', 'value' => 1.0]], 'signals' => []]];

        $this->assertSame([['metric' => 'me_nm', 'month' => '2026-06', 'direction' => 'atas', 'meaning' => null]], VesselEvidence::recentSignals($months));
    }

    public function test_routes_differ_only_when_passages_of_one_route_differ_from_the_others(): void
    {
        $passage = fn (float $perNm) => ['rows' => [$this->row(['nm' => 240, 'fuel_me_mfo' => 240 * $perNm])]];
        $route = fn (string $to, array $perNm) => ['origin' => 'A', 'destination' => $to, 'items' => array_map($passage, $perNm)];
        $apart = [$route('B', [100, 101, 99, 100, 102]), $route('C', [80, 81, 79, 80, 78])];
        $mixed = [$route('B', [90, 95, 85, 92, 88]), $route('C', [91, 86, 94, 89, 93])];

        $different = VesselEvidence::routes($apart, 7);
        $same = VesselEvidence::routes($mixed, 7);

        $this->assertLessThan(0.05, $different['p']);
        $this->assertSame(['A → B', 'A → C'], array_column($different['routes'], 'route'));
        $this->assertEqualsWithDelta(100.4 / 79.6 - 1, $different['spread_pct'] / 100, 1e-9);
        // L/NM tiap pelayaran yang ikut diuji, untuk titik grafik rute.
        $this->assertEqualsWithDelta([100, 101, 99, 100, 102], $different['routes'][0]['rates'], 1e-9);
        $this->assertEqualsWithDelta([80, 81, 79, 80, 78], $different['routes'][1]['rates'], 1e-9);
        $this->assertGreaterThan(0.2, $same['p']);
        $this->assertNull(VesselEvidence::routes([$route('B', [100, 90, 95])], 7));
    }

    public function test_route_rates_add_main_engine_mfo_and_hsd(): void
    {
        // Sehari mesin utama memakai HSD 18.000 L: ikut dijumlah. (240 × 100 + 18.000) ÷ 480 = 87,5 L/NM.
        $passage = fn (float $perNm) => ['rows' => [$this->row(['nm' => 240, 'fuel_me_mfo' => 240 * $perNm]),
            $this->row(['nm' => 240, 'fuel_me_mfo' => 0, 'fuel_me_hsd' => 18000])]];
        $routes = [['origin' => 'A', 'destination' => 'B', 'items' => array_map($passage, [100, 101])],
            ['origin' => 'A', 'destination' => 'C', 'items' => array_map($passage, [80, 81])]];

        $this->assertEqualsWithDelta([87.5, 88.0], VesselEvidence::routes($routes, 7)['routes'][0]['rates'], 1e-9);
    }

    public function test_patterns_check_only_days_on_the_usual_fuel_while_speed_uses_all_main_engine_fuel(): void
    {
        $flat = array_map(fn (int $i) => $this->row(['speed_used' => 10 + $i / 4, 'fuel_me_mfo' => 24 * 500]), range(0, 23));
        $switched = [...$flat, $this->row(['speed_used' => 12.0, 'fuel_me_mfo' => 300, 'fuel_me_hsd' => 11000])];
        $vessel = ['sea_rows' => $switched, 'routes' => [], 'months' => [], 'headline' => ['rates' => \App\Services\FuelRates::of($switched)]];

        $this->assertSame(25, VesselEvidence::speed($switched)['days']);
        $this->assertSame(24, VesselEvidence::of($vessel)['full_days']);
        $this->assertSame(24, VesselEvidence::patterns($switched, 'mfo')[0]['days']);
    }

    public function test_a_month_on_the_other_fuel_at_the_same_main_engine_fuel_per_mile_is_normal(): void
    {
        // September mesin utama memakai HSD dengan jumlah per NM yang sama (25 L/NM): bukan hemat, karena MFO dan HSD dijumlah.
        $rows = array_merge($this->months(25.0), $this->month('2026-09', 25.0));
        foreach ($rows as &$row) {
            if (str_starts_with($row['date'], '2026-09')) {
                $row = ['fuel_me_hsd' => $row['fuel_me_mfo'], 'fuel_me_mfo' => 0.0, 'me_switched' => true] + $row;
            }
        }
        unset($row);

        $meaning = VesselEvidence::meanings($rows, $this->chart('me_nm', '2026-09', 'bawah'))['me_nm']['2026-09'];

        $this->assertSame('kecepatan', $meaning['kind']);
    }

    public function test_reefer_slope_is_reported_with_a_permutation_p_value(): void
    {
        $linked = array_map(fn (int $i) => $this->row(['reefers' => $i % 21, 'fuel_ae_hsd' => 200 + 40 * ($i % 21) + 15 * sin($i)]), range(0, 39));
        $unlinked = array_map(fn (int $i) => $this->row(['reefers' => $i % 21, 'fuel_ae_hsd' => 600 + 40 * sin(7 * $i)]), range(0, 39));
        $few = array_map(fn (int $i) => $this->row(['reefers' => $i < 10 ? $i : 0, 'fuel_ae_hsd' => 300]), range(0, 39));

        $linkedResult = VesselEvidence::reefer($linked, 7);

        $this->assertEqualsWithDelta(40, $linkedResult['slope'], 1.5);
        $this->assertLessThan(0.05, $linkedResult['p']);
        $this->assertSame(38, $linkedResult['reefer_days']);
        $this->assertGreaterThan(0.05, VesselEvidence::reefer($unlinked, 7)['p']);
        // Hari ber-reefer kurang dari 20: titik dan kelompoknya tetap ada, kemiringannya tidak dihitung.
        $fewResult = VesselEvidence::reefer($few, 7);
        $this->assertSame([null, null, 40], [$fewResult['slope'], $fewResult['p'], count($fewResult['points'])]);
    }

    public function test_reefer_groups_reports_per_five_reefers_with_their_mean_auxiliary_hsd(): void
    {
        // HSD A/E saja (bukan boiler atau genset), L per hari.
        $rows = array_map(fn (int $i) => $this->row(['reefers' => $i % 21, 'fuel_ae_hsd' => 200 + 40 * ($i % 21), 'fuel_hsd' => 9999]), range(0, 41));

        $result = VesselEvidence::reefer($rows, 7);

        $this->assertSame(['0', '1–5', '6–10', '11–15', '16–20'], array_column($result['bins'], 'label'));
        $this->assertSame([200.0, 320.0, 520.0, 720.0, 920.0], array_column($result['bins'], 'mean'));
        $this->assertSame([2, 10, 10, 10, 10], array_column($result['bins'], 'days'));
        $this->assertEqualsWithDelta(600.0, $result['mean'], 1e-9);
    }

    public function test_reefer_line_leaves_out_far_out_days_but_the_mean_and_dots_keep_every_report(): void
    {
        // Satu isian 50.000 L tidak ikut garis lurus; rata-rata dan titik tetap memakai semua laporan, sama dengan rincian A/E di kartu HSD.
        $rows = array_map(fn (int $i) => $this->row(['reefers' => $i % 21, 'fuel_ae_hsd' => 200 + 40 * ($i % 21)]), range(0, 41));
        $rows[] = $this->row(['reefers' => 3, 'fuel_ae_hsd' => 50000]);

        $result = VesselEvidence::reefer($rows, 7);

        $this->assertSame([1, 42, 43, 43], [$result['excluded'], $result['line_days'], $result['days'], count($result['points'])]);
        $this->assertEqualsWithDelta(40, $result['slope'], 1e-9);
        $this->assertEqualsWithDelta((25200 + 50000) / 43, $result['mean'], 1e-9);
    }

    public function test_reefer_keeps_days_the_engine_ran_on_hsd_and_leaves_out_reports_whose_hsd_is_not_valid(): void
    {
        $rows = array_map(fn (int $i) => $this->row(['reefers' => $i % 21, 'fuel_ae_hsd' => 200 + 40 * ($i % 21)]), range(0, 41));
        // Hari mesin utama memakai HSD: HSD A/E-nya tetap HSD A/E, jadi ikut. HSD yang salah ketik (hsd_ok false) tidak ikut.
        $rows[] = $this->row(['reefers' => 3, 'fuel_ae_hsd' => 320, 'fuel_hsd' => 9000, 'fuel_me_hsd' => 8600, 'me_switched' => true]);
        $rows[] = $this->row(['reefers' => 3, 'fuel_ae_hsd' => 1500, 'hsd_ok' => false]);

        $this->assertSame([43, 0], [VesselEvidence::reefer($rows, 7)['days'], VesselEvidence::reefer($rows, 7)['excluded']]);
    }

    public function test_reefer_uses_only_reports_of_20_to_25_sailing_hours(): void
    {
        $rows = array_map(fn (int $i) => $this->row(['reefers' => $i % 21, 'fuel_ae_hsd' => 200 + 40 * ($i % 21)]), range(0, 41));
        // Laporan pendek hanya memuat sebagian hari (pola HSJ 18 Feb 2026: 3,6 jam, 8 reefer): tidak ikut titik, kelompok, dan rata-rata.
        $rows[] = $this->row(['reefers' => 8, 'fuel_ae_hsd' => 390, 'hours' => 3.6]);
        $rows[] = $this->row(['reefers' => 8, 'fuel_ae_hsd' => 2000, 'hours' => 17.0]);

        $result = VesselEvidence::reefer($rows, 7);

        $this->assertSame([42, 42], [count($result['points']), $result['days']]);
        $this->assertEqualsWithDelta(600.0, $result['mean'], 1e-9);
    }

    public function test_reefer_counts_the_auxiliary_engines_running_and_their_parallel_hours(): void
    {
        $rows = [
            ...array_map(fn () => $this->row(['fuel_ae_hsd' => 2000, 'ae_running' => 2, 'ae_parallel_hours' => 20.0]), range(1, 3)),
            $this->row(['fuel_ae_hsd' => 2000, 'ae_running' => 2, 'ae_parallel_hours' => 24.0]),
            $this->row(['fuel_ae_hsd' => 1000, 'ae_running' => 1, 'ae_parallel_hours' => 0.0]),
            $this->row(['fuel_ae_hsd' => 1000, 'ae_running' => null, 'ae_parallel_hours' => null]),
            // Laporan pendek ikut hitungan A/E (tidak ikut grafik HSD).
            $this->row(['fuel_ae_hsd' => 300, 'hours' => 10.0, 'ae_running' => 1, 'ae_parallel_hours' => 0.0]),
        ];

        $this->assertSame([['running' => 2, 'reports' => 4, 'parallel_hours' => 21.0], ['running' => 1, 'reports' => 2, 'parallel_hours' => null],
            ['running' => null, 'reports' => 1, 'parallel_hours' => null]], VesselEvidence::reefer($rows, 7)['ae']);
    }

    public function test_ae_by_reefer_gives_the_most_reefers_without_parallel(): void
    {
        // Pola HAP: sampai 10 reefer 1 A/E, 11–15 separuh, mulai 16 paralel; satu hari 1 A/E dengan 45 reefer.
        $day = fn (string $date, int $reefers, ?int $ae, float $parallel = 0.0) => $this->row(['date' => $date, 'reefers' => $reefers,
            'ae_running' => $ae, 'ae_parallel_hours' => $ae === null ? null : $parallel]);
        $rows = [$day('2026-01-01', 0, 1), $day('2026-01-02', 4, 1), $day('2026-01-03', 8, 1), $day('2026-01-04', 12, 1), $day('2026-01-05', 13, 2, 10.0),
            $day('2026-01-06', 18, 2, 24.0), $day('2026-01-07', 19, 2, 22.0), $day('2026-01-08', 45, 1), $day('2026-01-09', 44, 2, 20.0), $day('2026-01-10', 43, 2, 20.0), $day('2026-01-12', 46, 2, 20.0),
            // Tanpa isian ae dan di luar periode: tidak ikut.
            $day('2026-01-11', 60, null), $this->row(['date' => '2025-12-01', 'reefers' => 70, 'ae_running' => 1, 'ae_parallel_hours' => 0.0, 'in_period' => false])];

        $ae = VesselEvidence::aeByReefer($rows);

        $this->assertSame(['max' => 45, 'max_date' => '2026-01-08', 'reports' => 5], $ae['single']);
        $this->assertSame(['0', '1–5', '6–10', '11–15', '16–20', '41–45', '46–50'], array_column($ae['groups'], 'label'));
        $this->assertSame(['label' => '11–15', 'reports' => 2, 'single' => 1, 'double' => 1, 'parallel_hours' => 10.0], $ae['groups'][3]);
        $this->assertSame(['label' => '0', 'reports' => 1, 'single' => 1, 'double' => 0, 'parallel_hours' => null], $ae['groups'][0]);
        // Satu titik per laporan untuk grafik dua jalur.
        $this->assertCount(11, $ae['points']);
        $this->assertSame(['date' => '2026-01-05', 'x' => 13, 'ae' => 2, 'parallel' => 10.0], $ae['points'][4]);
        $this->assertNull(VesselEvidence::aeByReefer([$this->row(['ae_running' => null])]));
    }

    public function test_ae_by_reefer_gives_the_most_reefers_with_two_ae_running(): void
    {
        $day = fn (string $date, int $reefers, int $ae) => $this->row(['date' => $date, 'reefers' => $reefers, 'ae_running' => $ae, 'ae_parallel_hours' => $ae === 2 ? 20.0 : 0.0]);
        // Dua hari sama-sama 46 reefer: tanggal yang ditulis yang terakhir. Di luar periode (70 reefer) tidak ikut.
        $rows = [$day('2026-01-01', 12, 1), $day('2026-01-02', 46, 2), $day('2026-01-03', 18, 2), $day('2026-01-04', 46, 2),
            $this->row(['date' => '2025-12-01', 'reefers' => 70, 'ae_running' => 2, 'ae_parallel_hours' => 24.0, 'in_period' => false])];

        $ae = VesselEvidence::aeByReefer($rows);

        $this->assertSame(['max' => 46, 'max_date' => '2026-01-04', 'reports' => 3], $ae['double']);
        $this->assertSame(['max' => null, 'max_date' => null, 'reports' => 0],
            VesselEvidence::aeByReefer([$day('2026-01-01', 5, 1)])['double']);
    }

    public function test_ae_fuel_compares_one_ae_with_two_ae_running_parallel_all_day(): void
    {
        // 1 A/E: 0–5 reefer, BBM A/E 500 + 20 per reefer. 2 A/E paralel 24 jam: 0–10 reefer (genap), 900 + 10 per reefer. Hanya laporan berlayar 20–25 jam.
        $rows = [...array_map(fn (int $i) => $this->row(['reefers' => $i % 6, 'fuel_ae_hsd' => 500.0 + 20 * ($i % 6), 'ae_running' => 1, 'ae_parallel_hours' => 0.0]), range(0, 29)),
            ...array_map(fn (int $i) => $this->row(['reefers' => 2 * ($i % 6), 'fuel_ae_hsd' => 900.0 + 20 * ($i % 6), 'ae_running' => 2, 'ae_parallel_hours' => 24.0]), range(0, 29)),
            // Paralel hanya 2 jam: BBM-nya hampir sama dengan 1 A/E, jadi bukan pembanding 2 A/E; dihitung terpisah.
            $this->row(['reefers' => 0, 'fuel_ae_hsd' => 520.0, 'ae_running' => 2, 'ae_parallel_hours' => 2.0]),
            // Laporan pendek, HSD tidak sah, dan tanpa isian A/E tidak ikut; BBM A/E 0 L = tidak tercatat, dihitung terpisah.
            $this->row(['reefers' => 3, 'fuel_ae_hsd' => 200.0, 'hours' => 10.0, 'ae_running' => 1]),
            $this->row(['reefers' => 3, 'fuel_ae_hsd' => 9000.0, 'hsd_ok' => false, 'ae_running' => 2, 'ae_parallel_hours' => 24.0]),
            $this->row(['reefers' => 3, 'fuel_ae_hsd' => 700.0, 'ae_running' => null]),
            $this->row(['reefers' => 3, 'fuel_ae_hsd' => 0.0, 'fuel_ae_mfo' => 0.0, 'ae_running' => 1]),
            // Genset menyala (pola APE): sebagian listrik dari genset, jadi tidak ikut pembanding A/E.
            $this->row(['reefers' => 35, 'fuel_ae_hsd' => 195.0, 'fuel_genset_hsd' => 3984.0, 'ae_running' => 1, 'ae_parallel_hours' => 0.0])];

        $fuel = VesselEvidence::aeByReefer($rows)['fuel'];

        $this->assertSame([30, 30, 1, 1, 1], [$fuel['by'][1]['reports'], $fuel['by'][2]['reports'], $fuel['partial'], $fuel['genset'], $fuel['zero']]);
        // 1 A/E: rata-rata 550 L; tanpa reefer 500 L (5 laporan), bawa reefer 560 L (25 laporan, rata-rata 3 reefer) → (560 − 500) ÷ 3 = +20 L.
        $this->assertEqualsWithDelta(550.0, $fuel['by'][1]['mean'], 1e-9);
        $this->assertEqualsWithDelta(['without' => 500.0, 'without_reports' => 5, 'with' => 560.0, 'with_reports' => 25, 'reefers' => 3.0, 'per_reefer' => 20.0],
            array_diff_key($fuel['by'][1]['by_reefer'], ['groups' => 0, 'fixed' => 0]), 1e-9);
        // BBM A/E per hari berbeda-beda: bukan angka tetap.
        $this->assertNull($fuel['by'][1]['by_reefer']['fixed']);
        // 2 A/E: tanpa reefer 900 L, bawa reefer 960 L dengan rata-rata 6 reefer → +10 L. Grafik: 0 → 900 L; 2 dan 4 reefer → 930 L; 6, 8, 10 → 980 L.
        $this->assertEqualsWithDelta([950.0, 10.0], [$fuel['by'][2]['mean'], $fuel['by'][2]['by_reefer']['per_reefer']], 1e-9);
        $this->assertSame([['0', 5, 900.0], ['1–5', 10, 930.0], ['6–10', 15, 980.0]],
            array_map(fn ($group) => [$group['label'], $group['reports'], $group['mean']], $fuel['by'][2]['by_reefer']['groups']));
    }

    public function test_ae_fuel_adds_mfo_and_hsd_of_the_same_auxiliary_engines(): void
    {
        // Pola APE: A/E kadang memakai MFO, kadang HSD. Yang dibandingkan BBM A/E seluruhnya, bukan satu jenis.
        $rows = array_map(fn (int $i) => $this->row(['reefers' => 0, 'fuel_ae_mfo' => $i % 2 ? 1000.0 : 0.0, 'fuel_ae_hsd' => $i % 2 ? 0.0 : 1100.0,
            'ae_running' => 1, 'ae_parallel_hours' => 0.0]), range(0, 9));

        $fuel = VesselEvidence::aeByReefer($rows)['fuel'];

        $this->assertEqualsWithDelta([1050.0, 5000.0, 5500.0], [$fuel['by'][1]['mean'], $fuel['mfo_l'], $fuel['hsd_l']], 1e-9);
        $this->assertSame(['reports' => 0, 'mean' => null, 'by_reefer' => null], $fuel['by'][2]);
    }

    public function test_ae_fuel_spots_auxiliary_fuel_written_as_the_same_number_every_day(): void
    {
        // Pola OSA: 702 L (29,25 L per jam × 24) di 8 dari 12 laporan 24 jam, dengan atau tanpa reefer.
        $rows = array_map(fn (int $i) => $this->row(['reefers' => $i % 3, 'fuel_ae_hsd' => $i < 8 ? 702.0 : 650.0 + 9 * $i, 'ae_running' => 1, 'ae_parallel_hours' => 0.0]), range(0, 11));
        // Laporan 23 jam (672 L) tidak dihitung sebagai laporan 24 jam; jam hasil selisih kumulatif (24,000000000000004) tetap 24 jam.
        $rows[] = $this->row(['reefers' => 2, 'hours' => 23.0, 'fuel_ae_hsd' => 672.0, 'ae_running' => 1, 'ae_parallel_hours' => 0.0]);
        $rows[0]['hours'] = 0.1 + 23.9 + 4e-15;

        $line = VesselEvidence::aeByReefer($rows)['fuel']['by'][1]['by_reefer'];

        $this->assertSame(['per_day' => 702.0, 'reports' => 8, 'of' => 12], $line['fixed']);
        // Kurang dari 10 laporan 24 jam: tidak diperiksa.
        $this->assertNull(VesselEvidence::aeByReefer(array_slice($rows, 0, 9))['fuel']['by'][1]['by_reefer']['fixed']);
    }

    public function test_ae_fuel_needs_five_reports_each_with_and_without_reefers_for_the_per_reefer_number(): void
    {
        // Hanya 4 laporan tanpa reefer: titik tetap ada, tambahan tiap reefer belum dihitung.
        $few = array_map(fn (int $i) => $this->row(['reefers' => $i < 4 ? 0 : 5, 'fuel_ae_hsd' => $i < 4 ? 700.0 : 1200.0, 'ae_running' => 2, 'ae_parallel_hours' => 24.0]), range(0, 19));

        $line = VesselEvidence::aeByReefer($few)['fuel']['by'][2]['by_reefer'];

        $this->assertSame([4, 16, null], [$line['without_reports'], $line['with_reports'], $line['per_reefer']]);
    }

    public function test_reefer_counts_flagged_as_typos_leave_the_ae_and_reefer_charts(): void
    {
        // Pola PAH 16 Jun 2026: 166 reefer (reefer_ok false) tidak menjadi "paling banyak" dan tidak ikut titik maupun grafik reefer.
        $rows = array_map(fn (int $i) => $this->row(['date' => sprintf('2026-06-%02d', $i + 1), 'reefers' => $i % 5, 'fuel_ae_hsd' => 500.0 + 10 * ($i % 5),
            'ae_running' => 1, 'ae_parallel_hours' => 0.0]), range(0, 20));
        $rows[] = $this->row(['date' => '2026-06-16', 'reefers' => 166, 'reefer_ok' => false, 'fuel_ae_hsd' => 540.0, 'ae_running' => 1, 'ae_parallel_hours' => 0.0]);

        $ae = VesselEvidence::aeByReefer($rows);

        $this->assertSame([4, [['date' => '2026-06-16', 'reefers' => 166]], 21], [$ae['single']['max'], $ae['typos'], count($ae['points'])]);
        $this->assertSame(21, VesselEvidence::reefer($rows, 7)['days']);
    }

    public function test_reefer_is_empty_when_auxiliary_engines_burn_no_hsd(): void
    {
        // Pola kapal yang A/E-nya memakai MFO: HSD hanya boiler, HSD A/E 0.
        $this->assertNull(VesselEvidence::reefer(array_map(fn (int $i) => $this->row(['reefers' => $i % 21, 'fuel_ae_hsd' => 0.0]), range(0, 41)), 7));
    }

    public function test_speed_share_is_the_share_of_sailing_hours_per_one_knot_range(): void
    {
        $rows = [
            $this->row(['speed_used' => 9.5]), $this->row(['speed_used' => 10.2]), $this->row(['speed_used' => 10.8, 'hours' => 12.0]),
            $this->row(['speed_used' => 12.4, 'hours' => 12.0]),
            // Speed tidak lolos pemeriksaan, jam tidak sah, atau di luar periode: tidak ikut.
            $this->row(['speed_used' => null]), $this->row(['speed_used' => 10.0, 'hours_ok' => false]), $this->row(['speed_used' => 10.0, 'in_period' => false]),
        ];

        $share = VesselEvidence::speedShare($rows);

        // Dibulatkan ke knot terdekat (9,5 → 10, 10,2 → 10, 10,8 → 11, 12,4 → 12): 10 knot 48 jam, 11 knot 12 jam, 12 knot 12 jam; dari 72 jam.
        $this->assertSame(['10', '11', '12'], array_column($share, 'label'));
        // Batas tiap knot: 10 knot = 9,5 sampai di bawah 10,5.
        $this->assertSame([[9.5, 10.5], [10.5, 11.5], [11.5, 12.5]], array_map(fn ($bin) => [$bin['low'], $bin['high']], $share));
        $this->assertSame([48.0, 12.0, 12.0], array_column($share, 'hours'));
        $this->assertEqualsWithDelta([200 / 3, 100 / 6, 100 / 6], array_column($share, 'share'), 1e-9);
        // 9,9 knot termasuk 10 knot, bukan 9.
        $this->assertSame(['10'], array_column(VesselEvidence::speedShare([$this->row(['speed_used' => 9.9])]), 'label'));
        // Rentang kosong di tengah tetap tampil 0%.
        $this->assertSame(['9', '10', '11'], array_column(VesselEvidence::speedShare([$this->row(['speed_used' => 9.0]), $this->row(['speed_used' => 11.0])]), 'label'));
        $this->assertSame([], VesselEvidence::speedShare([$this->row(['speed_used' => null])]));
    }

    public function test_speed_share_folds_thin_ends_below_one_percent_into_one_range(): void
    {
        // Satu laporan 2 knot dan satu 5 knot tidak membuat deretan rentang 0%: ujung yang masing-masing di bawah 1% digabung.
        $rows = [$this->row(['speed_used' => 2.5, 'hours' => 1.0]), $this->row(['speed_used' => 5.5, 'hours' => 1.0]), $this->row(['speed_used' => 9.5, 'hours' => 100.0]),
            $this->row(['speed_used' => 10.5, 'hours' => 100.0]), $this->row(['speed_used' => 13.2, 'hours' => 1.0])];

        $share = VesselEvidence::speedShare($rows);

        // 3 dan 6 knot di bawah, 13 knot di atas: digabung menjadi "≤ 9" dan "≥ 12".
        $this->assertSame(['≤ 9', '10', '11', '≥ 12'], array_column($share, 'label'));
        // Ujung yang digabung: di bawah 9,5 dan mulai 11,5.
        $this->assertSame([[null, 9.5], [9.5, 10.5], [10.5, 11.5], [11.5, null]], array_map(fn ($bin) => [$bin['low'], $bin['high']], $share));
        $this->assertSame([2.0, 100.0, 100.0, 1.0], array_column($share, 'hours'));
    }

    public function test_speed_exponent_is_the_slope_of_log_fuel_per_hour_on_log_speed(): void
    {
        $cube = array_map(fn (int $i) => $this->row(['speed_used' => 10 + $i / 4, 'fuel_me_mfo' => 24 * 500 * ((10 + $i / 4) / 12) ** 3]), range(0, 23));
        $flat = array_map(fn (int $i) => $this->row(['speed_used' => 10 + $i / 4, 'fuel_me_mfo' => 24 * 500]), range(0, 23));

        $this->assertEqualsWithDelta(3.0, VesselEvidence::speed($cube)['exponent'], 1e-9);
        $this->assertEqualsWithDelta(0.0, VesselEvidence::speed($flat)['exponent'], 1e-9);
        $this->assertSame(24, VesselEvidence::speed($flat)['days']);
        $this->assertNull(VesselEvidence::speed(array_slice($flat, 0, 19)));
    }

    public function test_a_month_above_its_range_at_the_same_speed_reads_as_more_fuel_per_mile(): void
    {
        // Pola KLE Agt 2026: 25 L/NM sebelumnya, 34 L/NM pada kecepatan yang sama.
        $rows = array_merge($this->months(25.0), $this->month('2026-08', 34.0));

        $meaning = VesselEvidence::meanings($rows, $this->chart('me_nm', '2026-08', 'atas'))['me_nm']['2026-08'];

        $this->assertSame(['boros', 36.0, '36% lebih boros dari biasanya, pada kecepatan yang sama'], [$meaning['kind'], round($meaning['pct']), $meaning['text']]);
    }

    public function test_a_month_above_its_range_only_because_the_ship_was_slower_is_normal_for_its_speed(): void
    {
        // Pola PFA Sep 2026: BBM per jam tetap, kapal lebih lambat, sama dengan hari lain yang juga 8 knot.
        $day = fn (string $date, float $knots) => $this->row(['date' => $date, 'nm' => $knots * 24, 'fuel_me_mfo' => 6000.0, 'fuel_mfo' => 6000.0]);
        $rows = [];
        foreach (range(1, 7) as $month) {
            foreach ([8, 9, 10, 9, 10] as $index => $knots) {
                $rows[] = $day(sprintf('2026-%02d-%02d', $month, $index + 1), $knots);
            }
        }
        foreach (range(1, 4) as $index) {
            $rows[] = $day(sprintf('2026-09-%02d', $index), 8);
        }

        $meaning = VesselEvidence::meanings($rows, $this->chart('me_nm', '2026-09', 'atas'))['me_nm']['2026-09'];

        $this->assertSame(['kecepatan', 'wajar: kapal lebih lambat (8,0 knot, biasanya 9,2)'], [$meaning['kind'], $meaning['text']]);
    }

    public function test_a_few_odd_days_do_not_make_a_month_read_as_more_fuel_at_the_same_speed(): void
    {
        // Pola SLA Sep 2026: kebanyakan hari sama dengan hari lain pada kecepatannya, 3 dari 7 hari jauh di atas.
        $rows = $this->months(25.0);
        foreach ([[9, 25], [10, 25], [11, 25], [9, 25], [10, 40], [11, 40], [9, 40]] as $index => [$knots, $perNm]) {
            $rows[] = $this->row(['date' => sprintf('2026-09-%02d', $index + 1), 'nm' => $knots * 24.0, 'fuel_me_mfo' => $perNm * $knots * 24, 'fuel_mfo' => $perNm * $knots * 24]);
        }

        $meaning = VesselEvidence::meanings($rows, $this->chart('me_nm', '2026-09', 'atas'))['me_nm']['2026-09'];

        $this->assertSame('kecepatan', $meaning['kind']);
    }

    public function test_mfo_month_meaning_does_not_divide_by_zero_when_other_days_burn_no_mfo(): void
    {
        // Kapal yang M/E-nya pakai HSD: MFO hari lain 0, lalu satu bulan ada MFO.
        $rows = array_merge($this->months(25.0, ['fuel_me_mfo' => 0.0, 'fuel_mfo' => 0.0, 'fuel_me_hsd' => 6000.0]),
            $this->month('2026-08', 25.0, ['fuel_me_mfo' => 0.0, 'fuel_mfo' => 500.0, 'fuel_me_hsd' => 6000.0]));

        $meaning = VesselEvidence::meanings($rows, $this->chart('mfo_24h', '2026-08', 'atas'))['mfo_24h']['2026-08'];

        $this->assertSame('sedikit', $meaning['kind']);
    }

    public function test_hsd_per_day_meaning_compares_auxiliary_hsd_on_every_day_including_fuel_switch_days(): void
    {
        // HSD per hari hanya mesin bantu, jadi hari mesin utama ganti ke HSD tetap ikut. Agustus mesin bantu 1.950 − 600 = 1.350 L, biasanya 900 L.
        $rows = array_merge($this->months(25.0, ['fuel_hsd' => 900.0]),
            $this->month('2026-08', 25.0, ['fuel_hsd' => 1950.0, 'fuel_me_hsd' => 600.0, 'me_switched' => true]));

        $meaning = VesselEvidence::meanings($rows, $this->chart('hsd_day', '2026-08', 'atas'))['hsd_day']['2026-08'];

        $this->assertSame(['boros', 'HSD mesin bantu 50% lebih boros dari biasanya, pada jumlah reefer yang sama'], [$meaning['kind'], $meaning['text']]);
    }

    public function test_hsd_per_day_rising_with_more_reefers_than_ever_before_says_so(): void
    {
        // Pola DER Sep 2026: 7 reefer, sebelumnya paling banyak 4.
        $rows = [];
        foreach (range(1, 7) as $month) {
            foreach (range(0, 4) as $reefers) {
                $rows[] = $this->row(['date' => sprintf('2026-%02d-%02d', $month, $reefers + 1), 'reefers' => $reefers, 'fuel_hsd' => 500.0 + 50 * $reefers]);
            }
        }
        $rows = array_merge($rows, $this->month('2026-09', 25.0, ['reefers' => 7, 'fuel_hsd' => 850.0]));

        $meaning = VesselEvidence::meanings($rows, $this->chart('hsd_day', '2026-09', 'atas'))['hsd_day']['2026-09'];

        $this->assertSame(['reefer', 'naik karena reefer lebih banyak (sampai 7, biasanya paling banyak 4)'], [$meaning['kind'], $meaning['text']]);
    }

    public function test_a_few_odd_days_do_not_make_auxiliary_hsd_read_as_more_fuel_at_the_same_reefer_count(): void
    {
        // HSD mesin bantu sama dengan hari ber-reefer sama pada 4 dari 7 hari; 3 hari jauh di atas.
        $rows = [];
        foreach (range(1, 7) as $month) {
            foreach (range(0, 4) as $reefers) {
                $rows[] = $this->row(['date' => sprintf('2026-%02d-%02d', $month, $reefers + 1), 'reefers' => $reefers, 'fuel_hsd' => 500.0 + 50 * $reefers]);
            }
        }
        foreach ([[1, 1.0], [2, 1.0], [3, 1.0], [1, 1.0], [2, 1.6], [3, 1.6], [2, 1.6]] as $index => [$reefers, $times]) {
            $rows[] = $this->row(['date' => sprintf('2026-09-%02d', $index + 1), 'reefers' => $reefers, 'fuel_hsd' => (500.0 + 50 * $reefers) * $times]);
        }

        $meaning = VesselEvidence::meanings($rows, $this->chart('hsd_day', '2026-09', 'atas'))['hsd_day']['2026-09'];

        $this->assertSame(['reefer', 'wajar untuk jumlah reefernya'], [$meaning['kind'], $meaning['text']]);
    }

    public function test_eight_months_on_one_side_reads_as_a_shift_and_thin_months_keep_the_range_words(): void
    {
        // Pola KLE MFO per 24 jam: Okt 2025–Mei 2026 di bawah rata-rata, lalu naik; Agt tanpa hari pembanding.
        $months = ['2025-10', '2025-11', '2025-12', '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08'];
        $run = array_fill_keys(array_slice($months, 0, 8), 'bawah');
        $chart = ['mfo_24h' => ['points' => array_map(fn ($month) => ['month' => $month, 'value' => 1.0], $months),
            'signals' => $run + ['2026-08' => 'atas'], 'outside' => ['2026-08' => 'atas']]];

        $meanings = VesselEvidence::meanings([], $chart)['mfo_24h'];

        $this->assertSame(['geser', null, 'naik sejak Jun 2026'], array_values($meanings['2025-10']));
        $this->assertSame($meanings['2025-10'], $meanings['2026-05']);
        $this->assertSame(['sedikit', null, 'di atas biasanya'], array_values($meanings['2026-08']));
        $recent = VesselEvidence::recentSignals($chart, ['mfo_24h' => $meanings]);
        $this->assertSame('sedikit', end($recent)['meaning']['kind']);
    }

    public function test_route_comparison_leaves_out_passages_shorter_than_six_sailing_hours(): void
    {
        // Pola KLE 27 Sep 2026: 0,4 jam, 4,1 NM, BBM M/E 4.710 L (sebagian besar manuver) = 1.138 L/NM.
        $passage = fn (float $hours, float $nm, float $fuel) => ['rows' => [$this->row(['hours' => $hours, 'nm' => $nm, 'fuel_me_mfo' => $fuel])]];
        $routes = [
            ['origin' => 'A', 'destination' => 'B', 'items' => [$passage(24, 240, 6000), $passage(24, 240, 6100), $passage(0.4, 4.1, 4710)]],
            ['origin' => 'B', 'destination' => 'A', 'items' => [$passage(24, 240, 7000), $passage(24, 240, 7100)]],
        ];

        $result = VesselEvidence::routes($routes, 7);

        $this->assertSame([2, 2], array_column($result['routes'], 'passages'));
        $this->assertLessThan(30, max(array_merge(...array_column($result['routes'], 'rates'))));
    }

    /** Tujuh bulan (Jan–Jul 2026), lima hari penuh per bulan pada 9–11 knot, BBM M/E = L/NM × jarak. */
    private function months(float $perNm, array $changes = []): array
    {
        return array_merge(...array_map(fn (int $month) => $this->month(sprintf('2026-%02d', $month), $perNm, $changes), range(1, 7)));
    }

    private function month(string $month, float $perNm, array $changes = []): array
    {
        return array_map(fn (int $index) => $this->row(array_replace(['date' => sprintf('%s-%02d', $month, $index + 1), 'nm' => [9, 10, 11][$index % 3] * 24.0,
            'fuel_me_mfo' => $perNm * [9, 10, 11][$index % 3] * 24, 'fuel_mfo' => $perNm * [9, 10, 11][$index % 3] * 24], $changes)), range(0, 4));
    }

    private function chart(string $metric, string $month, string $side): array
    {
        return [$metric => ['points' => [['month' => $month, 'value' => 1.0]], 'signals' => [$month => $side], 'outside' => [$month => $side]]];
    }

    private function row(array $changes): array
    {
        return array_replace(['date' => '2026-06-01', 'in_period' => true, 'fuel_ok' => true, 'hours_ok' => true, 'distance_ok' => true, 'hours' => 24.0, 'nm' => 240.0,
            'speed_used' => 10.0, 'fuel_me_mfo' => 7920.0, 'fuel_me_hsd' => 0.0, 'fuel_hsd' => 300.0, 'reefers' => 0], $changes);
    }
}
