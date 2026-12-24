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

    public function test_hourly_constant_is_found_to_a_tenth_of_a_litre(): void
    {
        // Pola OSA: 8.100 L untuk 24 jam (337,5 L/jam), 7.762 L untuk 23 jam (337,48), dan dua hari 7.052 L untuk 21 jam (335,81, tidak cocok).
        $rows = [...array_fill(0, 15, $this->row(['fuel_me_mfo' => 8100.0])), ...array_fill(0, 3, $this->row(['hours' => 23.0, 'fuel_me_mfo' => 7762.0])),
            ...array_fill(0, 2, $this->row(['hours' => 21.0, 'fuel_me_mfo' => 7052.0]))];

        $pattern = VesselEvidence::patterns($rows, 'mfo')[0];

        $this->assertSame(['per_jam', 337.5, 18, 20], [$pattern['code'], $pattern['value'], $pattern['matched'], $pattern['days']]);
        $this->assertEqualsWithDelta(0.9, $pattern['share'], 1e-9);
        $this->assertTrue(VesselEvidence::patternMatches($rows[15], $pattern, 'mfo'));
        $this->assertFalse(VesselEvidence::patternMatches($rows[18], $pattern, 'mfo'));
    }

    public function test_constant_reports_its_spread_and_the_speeds_it_held_at(): void
    {
        // 337,5 L/jam di 18 laporan pada 8–11 knot (satu tanpa speed sah). Dua laporan 335,81 L/jam pada 14 knot tidak cocok, jadi tidak ikut.
        $rows = [...array_map(fn (int $i) => $this->row(['fuel_me_mfo' => 8100.0, 'speed_used' => [8.0, 9.5, 11.0][$i % 3]]), range(0, 14)),
            ...array_fill(0, 2, $this->row(['hours' => 23.0, 'fuel_me_mfo' => 7762.0])),
            $this->row(['hours' => 23.0, 'fuel_me_mfo' => 7762.0, 'speed_used' => null]),
            ...array_fill(0, 2, $this->row(['hours' => 21.0, 'fuel_me_mfo' => 7052.0, 'speed_used' => 14.0]))];

        $pattern = VesselEvidence::patterns($rows, 'mfo')[0];

        $this->assertEqualsWithDelta(7762 / 23, $pattern['low'], 1e-9);
        $this->assertEqualsWithDelta(337.5, $pattern['high'], 1e-9);
        $this->assertSame(['low' => 8.0, 'high' => 11.0, 'reports' => 17], $pattern['speed']);
        $this->assertNull(VesselEvidence::patterns(array_map(fn ($row) => ['speed_used' => null] + $row, $rows), 'mfo')[0]['speed']);
    }

    public function test_hourly_constant_tolerates_crew_rounding_within_half_a_litre(): void
    {
        // 306 L/jam: 7.344 L untuk 24 jam, dan 7.190 L untuk 23,5 jam (kru membulatkan ke puluhan, 305,96 L/jam).
        $rows = [...array_fill(0, 12, $this->row(['fuel_me_mfo' => 7344.0])), ...array_fill(0, 10, $this->row(['hours' => 23.5, 'fuel_me_mfo' => 7190.0]))];

        $pattern = VesselEvidence::patterns($rows, 'mfo')[0];

        $this->assertSame(['per_jam', 306.0, 22], [$pattern['code'], $pattern['value'], $pattern['matched']]);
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

    public function test_range_side_includes_both_limits_at_the_shown_precision(): void
    {
        // Kisaran MFO per 24 jam ORU: 37.407,777–39.562,270 L, tampil tanpa desimal (37.408–39.562).
        $cases = [[37406.9, 'bawah'], [37407.5, null], [37407.777, null], [38485.0, null], [39562.270, null], [39562.4, null], [39562.5, 'atas'], [39600.0, 'atas']];
        foreach ($cases as [$value, $want]) {
            $this->assertSame($want, VesselEvidence::side($value, 37407.777, 39562.270, 0), (string) $value);
        }
        // BBM M/E per NM ORU: 106,184–120,376 L/NM, tampil satu desimal (106,2–120,4).
        foreach ([[106.14, 'bawah'], [106.15, null], [120.44, null], [120.45, 'atas']] as [$value, $want]) {
            $this->assertSame($want, VesselEvidence::side($value, 106.184, 120.376, 1), (string) $value);
        }
        // Tanpa ketelitian tampil: angka apa adanya, batasnya tetap masuk kisaran.
        $this->assertSame(['atas', null, null], [VesselEvidence::side(39562.4, 37407.777, 39562.270),
            VesselEvidence::side(39562.270, 37407.777, 39562.270), VesselEvidence::side(37407.777, 37407.777, 39562.270)]);
    }

    public function test_months_compare_each_metric_at_its_shown_precision(): void
    {
        // Juni 0,06 di atas batas atas 145,5392 (= 100 + 2,66 × 85,6 ÷ 5): sama dengan batas bila tampil tanpa desimal, di atasnya bila satu desimal.
        $values = ['2026-01' => 100.0, '2026-02' => 110.0, '2026-03' => 100.0, '2026-04' => 110.0, '2026-05' => 100.0, '2026-06' => 145.6];
        $months = array_map(fn (string $month, float $value) => ['month' => $month, 'rates' => [
            'per_nm' => ['reports' => 5, 'me_reports' => 5, 'me' => $value],
            'per_24h' => ['reports' => 5, 'mfo' => $value],
            'per_day' => ['reports' => 5, 'hsd' => $value]]], array_keys($values), $values);
        $rates = ['per_nm' => ['me' => 100.0], 'per_24h' => ['mfo' => 100.0], 'per_day' => ['hsd' => 100.0]];

        $result = VesselEvidence::months($months, $rates);

        $this->assertSame(['2026-06' => 'atas'], $result['me_nm']['outside']);
        $this->assertSame([], $result['mfo_24h']['outside']);
        $this->assertSame([], $result['hsd_day']['outside']);
    }

    public function test_months_draw_hsd_from_the_selected_sources(): void
    {
        // Juni A/E naik tajam (900 L per hari), boiler tetap 50 L, genset 0.
        $month = fn (string $m, float $ae) => ['month' => $m, 'rates' => [
            'per_nm' => ['reports' => 5, 'me_reports' => 5, 'me' => 80.0], 'per_24h' => ['reports' => 5, 'mfo' => 24000.0],
            'per_day' => ['reports' => 5, 'hsd' => $ae + 50, 'hsd_l' => 5 * ($ae + 50), 'parts_l' => ['ae' => 5 * $ae, 'boiler' => 250.0, 'genset' => 0.0]]]];
        $months = [$month('2026-01', 500), $month('2026-02', 510), $month('2026-03', 490), $month('2026-04', 505), $month('2026-05', 495), $month('2026-06', 900)];
        $rates = ['per_nm' => ['me' => 80.0], 'per_24h' => ['mfo' => 24000.0],
            'per_day' => ['reports' => 30, 'hsd' => 3700 / 6, 'hsd_l' => 18500.0, 'parts_l' => ['ae' => 17000.0, 'boiler' => 1500.0, 'genset' => 0.0]]];

        $this->assertSame(['2026-06' => 'atas'], VesselEvidence::months($months, $rates)['hsd_day']['outside']);
        $boiler = VesselEvidence::months($months, $rates, ['boiler'])['hsd_day'];
        $this->assertSame([50.0, 50.0, []], [$boiler['center'], $boiler['points'][5]['value'], $boiler['outside']]);
        // Sumber yang selalu 0: pita 0–0 tanpa galat. Tanpa sumber: tidak ada grafik HSD.
        $genset = VesselEvidence::months($months, $rates, ['genset'])['hsd_day'];
        $this->assertSame([0.0, 0.0, []], [$genset['lower'], $genset['upper'], $genset['outside']]);
        $this->assertNull(VesselEvidence::months($months, $rates, [])['hsd_day']);
        // Grafik lain tidak ikut berubah.
        $this->assertSame(VesselEvidence::months($months, $rates)['me_nm'], VesselEvidence::months($months, $rates, ['boiler'])['me_nm']);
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

    public function test_ae_fuel_gives_the_average_hsd_per_day_for_one_and_two_ae_and_per_reefer(): void
    {
        // 1 A/E: 10 hari 500 L tanpa reefer, 10 hari 600 L dengan 4 reefer. 2 A/E: 10 hari 1.000 L dengan 8 reefer, paralel 24 jam (5 hari) dan 2 jam (5 hari).
        $rows = [...array_map(fn (int $i) => $this->row(['reefers' => $i < 10 ? 0 : 4, 'fuel_ae_hsd' => $i < 10 ? 500.0 : 600.0, 'ae_running' => 1, 'ae_parallel_hours' => 0.0]), range(0, 19)),
            ...array_map(fn (int $i) => $this->row(['reefers' => 8, 'fuel_ae_hsd' => 1000.0, 'ae_running' => 2, 'ae_parallel_hours' => $i < 5 ? 24.0 : 2.0]), range(0, 9)),
            // Laporan pendek, HSD tidak sah, HSD A/E 0 L, dan tanpa isian A/E tidak ikut rata-rata.
            $this->row(['reefers' => 3, 'fuel_ae_hsd' => 200.0, 'hours' => 10.0, 'ae_running' => 1]),
            $this->row(['reefers' => 3, 'fuel_ae_hsd' => 9000.0, 'hsd_ok' => false, 'ae_running' => 2, 'ae_parallel_hours' => 24.0]),
            $this->row(['reefers' => 3, 'fuel_ae_hsd' => 0.0, 'ae_running' => 1]),
            $this->row(['reefers' => 3, 'fuel_ae_hsd' => 700.0, 'ae_running' => null])];

        $fuel = VesselEvidence::aeByReefer($rows)['fuel'];

        // 1 A/E: (10 × 500 + 10 × 600) ÷ 20 = 550 L; per reefer = 6.000 L ÷ 40 reefer = 150 L. 2 A/E: 1.000 L, 125 L per reefer, paralel rata-rata 13 jam.
        $this->assertEqualsWithDelta([20, 550.0, null, 10, 4.0, 150.0], array_values($fuel[1]), 1e-9);
        $this->assertEqualsWithDelta(1.0, $fuel['hsd_share'], 1e-9);
        // A/E yang terutama memakai MFO: bagian HSD-nya kecil.
        $mfo = VesselEvidence::aeByReefer([$this->row(['fuel_ae_mfo' => 1900.0, 'fuel_ae_hsd' => 100.0, 'ae_running' => 1, 'ae_parallel_hours' => 0.0])])['fuel'];
        $this->assertEqualsWithDelta(0.05, $mfo['hsd_share'], 1e-9);
        $this->assertEqualsWithDelta([10, 1000.0, 13.0, 10, 8.0, 125.0], array_values($fuel[2]), 1e-9);
    }

    public function test_ae_fuel_compares_full_day_parallel_with_one_ae_days_carrying_as_many_reefers(): void
    {
        // 1 A/E pernah membawa 4 reefer: 10 hari tanpa reefer 500 L, 10 hari 4 reefer 600 L.
        // 2 A/E paralel 24 jam dengan 2 dan 4 reefer (kelompok 1–5): dibanding hari 1 A/E kelompok 1–5 (600 L), bukan rata-rata semua hari 1 A/E (550 L).
        // Paralel 2 jam (pola manuver) tidak dihitung; 8 reefer melebihi yang pernah ditangani 1 A/E, jadi tidak ikut.
        $rows = [...array_map(fn (int $i) => $this->row(['reefers' => $i < 10 ? 0 : 4, 'fuel_ae_hsd' => $i < 10 ? 500.0 : 600.0, 'ae_running' => 1, 'ae_parallel_hours' => 0.0]), range(0, 19)),
            $this->row(['reefers' => 2, 'fuel_ae_hsd' => 900.0, 'ae_running' => 2, 'ae_parallel_hours' => 24.0]),
            $this->row(['reefers' => 4, 'fuel_ae_hsd' => 1100.0, 'ae_running' => 2, 'ae_parallel_hours' => 22.0]),
            $this->row(['reefers' => 0, 'fuel_ae_hsd' => 520.0, 'ae_running' => 2, 'ae_parallel_hours' => 2.0]),
            $this->row(['reefers' => 0, 'fuel_ae_hsd' => 510.0, 'ae_running' => 2, 'ae_parallel_hours' => null]),
            $this->row(['reefers' => 8, 'fuel_ae_hsd' => 1500.0, 'ae_running' => 2, 'ae_parallel_hours' => 24.0])];

        $extra = VesselEvidence::aeByReefer($rows)['fuel']['extra'];

        // (900 − 600) + (1.100 − 600) = 800 L dalam 2 hari: +400 L per hari; HSD A/E rata-rata 1.000 L terhadap pembanding 600 L.
        $this->assertEqualsWithDelta(['limit' => 4, 'long' => 2, 'short' => 2, 'reports' => 2, 'fuel' => 1000.0, 'base' => 600.0,
            'per_day' => 400.0, 'total' => 800.0, 'pct' => 400 / 6, 'parallel_hours' => 23.0, 'reefers_min' => 2, 'reefers_max' => 4, 'date' => null], $extra, 1e-9);
    }

    public function test_ae_fuel_leaves_a_parallel_day_uncompared_without_three_one_ae_days_of_the_same_reefer_group(): void
    {
        // Hari 1 A/E dengan 1–5 reefer hanya 2: hari paralel 4 reefer tidak punya pembanding, jadi tidak ada angka selisih.
        $rows = [...array_map(fn (int $i) => $this->row(['reefers' => $i < 10 ? 0 : 4, 'fuel_ae_hsd' => 500.0, 'ae_running' => 1, 'ae_parallel_hours' => 0.0]), range(0, 11)),
            $this->row(['reefers' => 4, 'fuel_ae_hsd' => 1100.0, 'ae_running' => 2, 'ae_parallel_hours' => 24.0])];

        $extra = VesselEvidence::aeByReefer($rows)['fuel']['extra'];

        $this->assertSame([1, 0, 0], [$extra['long'], $extra['short'], $extra['reports']]);
        $this->assertNull($extra['per_day']);
        // Tidak ada hari 2 A/E dengan reefer yang pernah ditangani 1 A/E: tidak ada catatan sama sekali.
        $this->assertNull(VesselEvidence::aeByReefer(array_slice($rows, 0, 12))['fuel']['extra']);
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

        $this->assertSame(['boros', 36.0, 'kapal 36% lebih boros dari hari lain dengan kecepatan sama'], [$meaning['kind'], round($meaning['pct']), $meaning['text']]);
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

        $this->assertSame(['kecepatan', 'di atas kisaran normal, padahal kapal berlayar lebih lambat (rata-rata 8,0 knot, sedangkan bulan lain 9,2 knot)'], [$meaning['kind'], $meaning['text']]);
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

        $this->assertSame(['boros', 'HSD mesin bantu 50% lebih boros dari hari lain dengan jumlah reefer sama'], [$meaning['kind'], $meaning['text']]);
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

        $this->assertSame(['reefer', 'HSD naik karena reefer lebih banyak (sampai 7, sedangkan bulan lain paling banyak 4)'], [$meaning['kind'], $meaning['text']]);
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

        $this->assertSame(['reefer', 'HSD lebih tinggi, sesuai jumlah reefer yang dibawa'], [$meaning['kind'], $meaning['text']]);
    }

    public function test_eight_months_on_one_side_reads_as_a_shift_and_thin_months_keep_the_range_words(): void
    {
        // Pola KLE MFO per 24 jam: Okt 2025–Mei 2026 di bawah rata-rata, lalu naik; Agt tanpa hari pembanding.
        $months = ['2025-10', '2025-11', '2025-12', '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08'];
        $run = array_fill_keys(array_slice($months, 0, 8), 'bawah');
        $chart = ['mfo_24h' => ['points' => array_map(fn ($month) => ['month' => $month, 'value' => 1.0], $months),
            'signals' => $run + ['2026-08' => 'atas'], 'outside' => ['2026-08' => 'atas']]];

        $meanings = VesselEvidence::meanings([], $chart)['mfo_24h'];

        $this->assertSame(['geser', null, 'Sejak Jun 2026, angkanya naik'], array_values($meanings['2025-10']));
        $this->assertSame($meanings['2025-10'], $meanings['2026-05']);
        $this->assertSame(['sedikit', null, 'angkanya di atas kisaran normal, tetapi hari pembandingnya terlalu sedikit untuk mencari sebabnya'], array_values($meanings['2026-08']));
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

    public function test_propeller_slip_computes_monthly_medians_and_filters_invalid_rows(): void
    {
        $rows = [];
        // 6 bulan: Jan–Mei stabil di sekitar 8–10% (termasuk satu hari slip negatif valid), Juni 28%.
        foreach ([1 => [8.0, 9.0, 10.0], 2 => [8.5, 9.5, 10.5], 3 => [7.5, 8.5, 9.5], 4 => [8.0, 9.0, 10.0], 5 => [-2.0, 9.0, 10.0], 6 => [27.0, 28.0, 29.0]] as $month => $slips) {
            foreach ($slips as $i => $slip) {
                $rows[] = $this->row(['date' => sprintf('2026-%02d-%02d', $month, $i + 1), 'prop_slip' => $slip]);
            }
        }
        // Baris tidak sah yang harus diabaikan: speed tidak sah (berhenti/slip 100%), jam tidak sah, slip kosong, dan salah ketik ekstrem <= -100%.
        $rows[] = $this->row(['date' => '2026-06-10', 'speed_used' => null, 'prop_slip' => 100.0]);
        $rows[] = $this->row(['date' => '2026-06-11', 'hours_ok' => false, 'prop_slip' => 50.0]);
        $rows[] = $this->row(['date' => '2026-06-12', 'prop_slip' => null]);
        $rows[] = $this->row(['date' => '2026-06-13', 'prop_slip' => -298.88]);
        $rows[] = $this->row(['date' => '2026-06-14', 'prop_slip' => 100.0]);

        $result = VesselEvidence::propSlip($rows);

        $this->assertNotNull($result);
        $this->assertSame(18, $result['reports']);
        $this->assertEqualsWithDelta(9.25, $result['median'], 1e-9);
        $this->assertEqualsWithDelta(-2.0, $result['min'], 1e-9);
        $this->assertEqualsWithDelta(29.0, $result['max'], 1e-9);
        $this->assertSame(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'], array_column($result['points'], 'month'));
        $this->assertEqualsWithDelta([9.0, 9.5, 8.5, 9.0, 9.0, 28.0], array_column($result['points'], 'value'), 1e-9);
        $this->assertArrayNotHasKey('chart', $result);
        // Tanpa data prop_slip sama sekali -> null.
        $this->assertNull(VesselEvidence::propSlip([$this->row(['prop_slip' => null])]));
    }

    public function test_is_comparable_peer_enforces_ten_percent_tolerance_for_both_kw_and_dwt(): void
    {
        $base = ['power_kw' => 2000.0, 'dwt' => 8000.0];

        // Tepat pada batas +10% dan -10% untuk kW dan DWT tetap spesifikasi serupa.
        $this->assertTrue(VesselEvidence::isComparablePeer($base, ['power_kw' => 2200.0, 'dwt' => 8800.0]));
        $this->assertTrue(VesselEvidence::isComparablePeer($base, ['power_kw' => 1800.0, 'dwt' => 7200.0]));

        // Salah satu melewati 10% -> bukan kapal serupa.
        $this->assertFalse(VesselEvidence::isComparablePeer($base, ['power_kw' => 2201.0, 'dwt' => 8000.0]));
        $this->assertFalse(VesselEvidence::isComparablePeer($base, ['power_kw' => 2000.0, 'dwt' => 8801.0]));

        // Nilai null atau 0 -> bukan kapal serupa.
        $this->assertFalse(VesselEvidence::isComparablePeer($base, ['power_kw' => 2000.0, 'dwt' => null]));
        $this->assertFalse(VesselEvidence::isComparablePeer(['power_kw' => null, 'dwt' => 8000.0], $base));
        $this->assertFalse(VesselEvidence::isComparablePeer($base, ['power_kw' => 0.0, 'dwt' => 8000.0]));
    }

    public function test_fleet_benchmarks_compare_same_class_vessels_across_fleets_by_kw_and_dwt_and_flag_fuel_and_slip(): void
    {
        $vessel = fn (string $id, string $fleet, float $meNm, float $slip) => [
            'id' => $id,
            'fleet' => $fleet,
            'rates' => [
                'per_nm' => ['me' => $meNm, 'me_mfo_l' => $meNm * 2400, 'me_hsd_l' => 0.0, 'me_reports' => 10],
            ],
            'prop_slip' => ['median' => $slip, 'reports' => 10],
        ];
        // Enam kapal spesifikasi serupa lintas fleet (kW & DWT dalam ±10%): median L/NM = 20,0, median Slip = 10,0%.
        // BAU & BGI normal; BSA L/NM +25% + Slip 21% (+11 pt) -> fuel_slip;
        // PAH L/NM +25% + Slip 9% (normal) -> fuel;
        // PST L/NM normal + Slip 18% (+8 pt, >15%) -> slip.
        $fleet = [
            $vessel('BAU', 'D', 20.0, 9.0),
            $vessel('BGI', 'K', 20.0, 10.0),
            $vessel('BKU', 'K', 20.0, 10.0),
            $vessel('BSA', 'K', 25.0, 21.0),
            $vessel('PAH', 'D', 25.0, 9.0),
            $vessel('PST', 'G', 20.0, 18.0),
        ];
        $specs = [
            'BAU' => ['power_kw' => 1765.0, 'dwt' => 6000.0],
            'BGI' => ['power_kw' => 1765.0, 'dwt' => 6200.0],
            'BKU' => ['power_kw' => 1850.0, 'dwt' => 6100.0],
            'BSA' => ['power_kw' => 1765.0, 'dwt' => 6000.0],
            'PAH' => ['power_kw' => 1765.0, 'dwt' => 6000.0],
            'PST' => ['power_kw' => 1900.0, 'dwt' => 6000.0],
        ];

        $benchmarks = VesselEvidence::fleetBenchmarks($fleet, $specs);

        $this->assertNull($benchmarks['BAU']['diagnosis']);
        $this->assertSame('l_nm', $benchmarks['BSA']['basis']);
        $this->assertSame(6, $benchmarks['BSA']['fuel_peer_count']);
        $this->assertSame(6, $benchmarks['BSA']['slip_peer_count']);
        $this->assertSame(['BAU', 'BGI', 'BKU', 'PAH', 'PST'], $benchmarks['BSA']['fuel_peer_ids']);
        $this->assertSame(['BAU', 'BGI', 'BKU', 'PAH', 'PST'], $benchmarks['BSA']['slip_peer_ids']);
        $this->assertCount(6, $benchmarks['BSA']['peers']);
        $this->assertTrue($benchmarks['BSA']['peers'][0]['is_self']);
        $this->assertSame('BSA', $benchmarks['BSA']['peers'][0]['id']);
        $this->assertEqualsWithDelta(25.0, $benchmarks['BSA']['fuel_pct'], 1e-9);
        $this->assertEqualsWithDelta(11.0, $benchmarks['BSA']['slip_diff_pt'], 1e-9);
        $this->assertSame('fuel_slip', $benchmarks['BSA']['diagnosis']['kind']);

        $this->assertSame('fuel', $benchmarks['PAH']['diagnosis']['kind']);
        $this->assertStringContainsString('kW & DWT ±10%', $benchmarks['PAH']['diagnosis']['text']);

        $this->assertSame('slip', $benchmarks['PST']['diagnosis']['kind']);
        $this->assertStringContainsString('median kapal serupa kW & DWT ±10%', $benchmarks['PST']['diagnosis']['text']);
    }

    public function test_fleet_benchmarks_skip_fuel_and_slip_when_kw_or_dwt_differs_above_ten_percent_or_missing(): void
    {
        $vessel = fn (string $id, float $meNm, float $slip, bool $hsdOnly = false) => [
            'id' => $id,
            'fleet' => 'A',
            'rates' => [
                'per_nm' => [
                    'me' => $meNm,
                    'me_mfo_l' => $hsdOnly ? 0.0 : $meNm * 2400,
                    'me_hsd_l' => $hsdOnly ? $meNm * 2400 : 0.0,
                    'me_reports' => 10,
                ],
            ],
            'prop_slip' => ['median' => $slip, 'reports' => 10],
        ];
        // Fleet A sama, tetapi kW atau DWT berbeda >10% (atau DWT kosong):
        // Baik L/NM maupun Propeller Slip TIDAK dibandingkan antar kelas berbeda.
        // Sementara dua kapal berbeda bahan bakar (MFO vs HSD) yang kW & DWT ±10% tetap dipisah pada L/NM,
        // namun tetap dibandingkan pada Propeller Slip.
        $fleet = [
            $vessel('ODI', 160.0, 10.0),
            $vessel('HSJ', 80.0, 10.0),
            $vessel('OSA', 40.0, 19.0),
            $vessel('NOD', 40.0, 20.0),
            $vessel('MFO', 30.0, 10.0, false),
            $vessel('HSD', 60.0, 22.0, true),
        ];
        $specs = [
            'ODI' => ['power_kw' => 10000.0, 'dwt' => 26000.0],
            'HSJ' => ['power_kw' => 5000.0, 'dwt' => 10500.0],
            // DWT sama dengan HSJ, tapi kW beda >10% -> bukan kapal serupa.
            'OSA' => ['power_kw' => 3000.0, 'dwt' => 10500.0],
            // DWT tidak ada -> dilewati.
            'NOD' => ['power_kw' => 3000.0, 'dwt' => null],
            // MFO & HSD spesifikasi serupa kW & DWT ±10%.
            'MFO' => ['power_kw' => 2000.0, 'dwt' => 5000.0],
            'HSD' => ['power_kw' => 2100.0, 'dwt' => 5200.0],
        ];

        $benchmarks = VesselEvidence::fleetBenchmarks($fleet, $specs);

        $this->assertNull($benchmarks['ODI']['basis']);
        $this->assertNull($benchmarks['ODI']['fleet_slip_median']);
        $this->assertNull($benchmarks['ODI']['diagnosis']);

        $this->assertNull($benchmarks['OSA']['basis']);
        $this->assertNull($benchmarks['OSA']['fleet_slip_median']);
        $this->assertNull($benchmarks['OSA']['diagnosis']);

        $this->assertNull($benchmarks['NOD']['basis']);
        $this->assertNull($benchmarks['NOD']['fleet_slip_median']);

        // MFO & HSD beda jenis BBM -> L/NM tidak dibandingkan, tetapi slip dibandingkan (median = 16.0%, HSD diff = +6.0 pt, slip 22% > 15%).
        $this->assertNull($benchmarks['HSD']['basis']);
        $this->assertSame([], $benchmarks['HSD']['fuel_peer_ids']);
        $this->assertSame(['MFO'], $benchmarks['HSD']['slip_peer_ids']);
        $this->assertCount(2, $benchmarks['HSD']['peers']);
        $this->assertFalse($benchmarks['HSD']['peers'][1]['in_fuel_benchmark']);
        $this->assertTrue($benchmarks['HSD']['peers'][1]['in_slip_benchmark']);
        $this->assertEqualsWithDelta(16.0, $benchmarks['HSD']['fleet_slip_median'], 1e-9);
        $this->assertSame('slip', $benchmarks['HSD']['diagnosis']['kind']);
    }

    public function test_engine_performance_separates_tc1_and_tc2_and_computes_daily_ratios_and_exhaust_temp(): void
    {
        $rows = [
            $this->row([
                'date' => '2026-06-03',
                'load_me_ind' => 80.0,
                'me_tc_rpm' => 12000.0,
                'me_tc_no2_rpm' => 12400.0,
                'scav_air_press' => 0.6,
                'scav_air_temp' => 42.0,
                'exh_me_temp_raw' => '400/430',
                'exh_me_temp_min' => 400.0,
                'exh_me_temp_max' => 430.0,
                'sea_state' => 'Moderate',
            ]),
            $this->row([
                'date' => '2026-06-01',
                'load_me_ind' => 70.0,
                'me_tc_rpm' => 10000.0,
                'me_tc_no2_rpm' => 10500.0,
                'scav_air_press' => 0.4,
                'scav_air_temp' => 38.0,
                'exh_me_temp_raw' => '380/405',
                'exh_me_temp_min' => 380.0,
                'exh_me_temp_max' => 405.0,
                'sea_state' => 'Smooth',
            ]),
            $this->row([
                'date' => '2026-06-02',
                'load_me_ind' => 77.0,
                'me_tc_rpm' => 11600.0,
                'me_tc_no2_rpm' => 11800.0,
                'scav_air_press' => 0.5,
                'scav_air_temp' => 40.0,
                'exh_me_temp_raw' => '390/420',
                'exh_me_temp_min' => 390.0,
                'exh_me_temp_max' => 420.0,
                'sea_state' => 'Slight',
            ]),
            // Di luar periode & nilai tidak valid harus dikecualikan.
            $this->row([
                'date' => '2026-05-31',
                'in_period' => false,
                'load_me_ind' => 90.0,
                'me_tc_rpm' => 13000.0,
                'me_tc_no2_rpm' => 13000.0,
                'scav_air_press' => 0.9,
                'exh_me_temp_min' => 410.0,
                'exh_me_temp_max' => 450.0,
            ]),
            $this->row([
                'date' => '2026-06-04',
                'load_me_ind' => 150.0, // > 120% tidak valid
                'me_tc_rpm' => 0.0,     // 0 tidak valid
                'me_tc_no2_rpm' => null,
                'scav_air_press' => 15.0, // > 10 bar tidak valid
                'exh_me_temp_min' => 0.0,
                'exh_me_temp_max' => 1200.0,
            ]),
        ];

        $perf = VesselEvidence::enginePerformance($rows);

        // T/C No. 1 dan T/C No. 2 terpisah (tidak dirata-ratakan) dan terurut kronologis.
        $tc1Load = $perf['tc_load']['tc1'];
        $tc2Load = $perf['tc_load']['tc2'];
        $this->assertNotNull($tc1Load);
        $this->assertNotNull($tc2Load);
        $this->assertSame(['2026-06-01', '2026-06-02', '2026-06-03'], array_column($tc1Load['points'], 'date'));
        $this->assertSame([10000.0, 11600.0, 12000.0], array_column($tc1Load['points'], 'x'));
        $this->assertSame([10500.0, 11800.0, 12400.0], array_column($tc2Load['points'], 'x'));
        $this->assertEqualsWithDelta(77.0 / 11600.0, $tc1Load['points'][1]['ratio'], 1e-9);
        $this->assertEqualsWithDelta(77.0 / 11800.0, $tc2Load['points'][1]['ratio'], 1e-9);
        $this->assertNotNull($tc1Load['regression']);
        $this->assertGreaterThan(0.95, $tc1Load['regression']['r']);

        // Scavenge air pressure juga terpisah untuk T/C No. 1 & T/C No. 2.
        $tc1Scav = $perf['tc_scav']['tc1'];
        $tc2Scav = $perf['tc_scav']['tc2'];
        $this->assertNotNull($tc1Scav);
        $this->assertNotNull($tc2Scav);
        $this->assertEqualsWithDelta(0.5 / 11600.0, $tc1Scav['points'][1]['ratio'], 1e-10);
        $this->assertEqualsWithDelta(0.5 / 11800.0, $tc2Scav['points'][1]['ratio'], 1e-10);
        $this->assertSame(40.0, $tc1Scav['points'][1]['scav_air_temp']);

        // Exhaust temp harian Min, Max, dan Spread.
        $exhaust = $perf['exhaust_temp'];
        $this->assertNotNull($exhaust);
        $this->assertSame(3, $exhaust['reports']);
        $this->assertSame(390.0, $exhaust['min_median']);
        $this->assertSame(420.0, $exhaust['max_median']);
        $this->assertSame(30.0, $exhaust['spread_median']);
        $this->assertSame(30.0, $exhaust['spread_max']);
        $this->assertTrue($exhaust['has_tc2']);
    }

    public function test_engine_performance_returns_null_for_tc2_when_vessel_has_single_turbocharger(): void
    {
        $perf = VesselEvidence::enginePerformance([
            $this->row([
                'date' => '2026-06-01',
                'load_me_ind' => 75.0,
                'me_tc_rpm' => 11500.0,
                'me_tc_no2_rpm' => null,
                'scav_air_press' => 1.2,
                'exh_me_temp_min' => 380.0,
                'exh_me_temp_max' => 405.0,
            ]),
        ]);

        $this->assertNotNull($perf['tc_load']['tc1']);
        $this->assertNull($perf['tc_load']['tc2']);
        $this->assertNotNull($perf['tc_scav']['tc1']);
        $this->assertNull($perf['tc_scav']['tc2']);
        $this->assertFalse($perf['exhaust_temp']['has_tc2']);
    }

    public function test_route_peer_benchmarks_compare_same_route_among_similar_spec_vessels(): void
    {
        $route = fn (string $orig, string $dest, float $meNm, int $reports, int $passages = 2) => [
            'origin' => $orig,
            'destination' => $dest,
            'me_nm' => $meNm,
            'me_reports' => $reports,
            'passages' => $passages,
            'speed_median' => 11.0,
        ];

        $self = [
            'id' => 'FIX',
            'name' => 'SPIL FIX',
            'fleet' => 'G',
            'power_kw' => 2000.0,
            'dwt' => 8000.0,
            'me_fuel' => 'mfo',
            'routes' => [
                'JAKARTA|SURABAYA' => $route('JAKARTA', 'SURABAYA', 30.0, 4),
                'SURABAYA|MAKASSAR' => $route('SURABAYA', 'MAKASSAR', 25.0, 4),
            ],
        ];

        $peers = [
            [
                'id' => 'FIA',
                'name' => 'SPIL SATU',
                'fleet' => 'G',
                'power_kw' => 2000.0,
                'dwt' => 8000.0,
                'me_fuel' => 'mfo',
                'routes' => ['JAKARTA|SURABAYA' => $route('JAKARTA', 'SURABAYA', 20.0, 4)],
            ],
            [
                'id' => 'FIB',
                'name' => 'SPIL DUA',
                'fleet' => 'A',
                'power_kw' => 2100.0,
                'dwt' => 8200.0,
                'me_fuel' => 'mfo',
                'routes' => ['JAKARTA|SURABAYA' => $route('JAKARTA', 'SURABAYA', 20.0, 3)],
            ],
            [
                'id' => 'HSD',
                'name' => 'KAPAL HSD',
                'fleet' => 'B',
                'power_kw' => 2000.0,
                'dwt' => 8000.0,
                'me_fuel' => 'hsd',
                'routes' => ['JAKARTA|SURABAYA' => $route('JAKARTA', 'SURABAYA', 15.0, 4)],
            ],
            [
                'id' => 'ONE',
                'name' => 'SATU LAPORAN',
                'fleet' => 'C',
                'power_kw' => 2000.0,
                'dwt' => 8000.0,
                'me_fuel' => 'mfo',
                'routes' => ['JAKARTA|SURABAYA' => $route('JAKARTA', 'SURABAYA', 10.0, 1, 1)],
            ],
        ];

        $benchmarks = VesselEvidence::routePeerBenchmarks($self, $peers);

        // SURABAYA|MAKASSAR tidak dilayari kapal serupa lain -> tidak ada di benchmark.
        $this->assertArrayNotHasKey('SURABAYA|MAKASSAR', $benchmarks);
        $this->assertArrayHasKey('JAKARTA|SURABAYA', $benchmarks);

        $jktSby = $benchmarks['JAKARTA|SURABAYA'];
        // Eligible: FIX (30), FIA (20), FIB (20) -> median = 20.0; diff FIX = +50%.
        $this->assertEqualsWithDelta(20.0, $jktSby['peer_median'], 1e-9);
        $this->assertEqualsWithDelta(50.0, $jktSby['diff_pct'], 1e-9);
        $this->assertTrue($jktSby['is_high']);
        $this->assertSame(3, $jktSby['peer_count']);
        $this->assertSame(['FIA', 'FIB'], $jktSby['peer_ids']);

        // Semua 5 kapal tampil di tabel vessels, dengan HSD dan ONE ditandai in_benchmark = false.
        $byId = collect($jktSby['vessels'])->keyBy('id');
        $this->assertCount(5, $byId);
        $this->assertTrue($jktSby['vessels'][0]['is_self']);
        $this->assertTrue($byId['FIA']['in_benchmark']);
        $this->assertTrue($byId['FIB']['in_benchmark']);
        $this->assertFalse($byId['HSD']['in_benchmark']);
        $this->assertFalse($byId['ONE']['in_benchmark']);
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
