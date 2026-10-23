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

    public function test_months_use_only_months_with_enough_valid_reports(): void
    {
        $month = fn (string $m, float $nm, int $reports, ?int $meReports = null) => ['month' => $m, 'rates' => [
            'per_nm' => ['reports' => $reports, 'me_mfo_reports' => $meReports ?? $reports, 'me_mfo' => $nm, 'me_hsd' => 0.0],
            'per_24h' => ['reports' => $reports, 'mfo' => $nm * 300],
            'per_day' => ['reports' => $reports, 'hsd' => 200.0]]];
        // Desember: 20 laporan sah, tetapi hanya 3 hari mesin utama memakai MFO, jadi BBM M/E per NM-nya tidak dihitung.
        $months = [$month('2025-12', 80, 20, 3), $month('2026-01', 80, 20), $month('2026-02', 82, 4), $month('2026-03', 81, 20), $month('2026-04', 79, 20),
            $month('2026-05', 80, 20), $month('2026-06', 82, 20), $month('2026-07', 120, 20)];

        $result = VesselEvidence::months($months, 'mfo');

        $this->assertSame([null, null], [$result['me_nm']['points'][0]['value'], $result['me_nm']['points'][2]['value']]);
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

        $different = VesselEvidence::routes($apart, 'mfo', 7);
        $same = VesselEvidence::routes($mixed, 'mfo', 7);

        $this->assertLessThan(0.05, $different['p']);
        $this->assertSame(['A → B', 'A → C'], array_column($different['routes'], 'route'));
        $this->assertEqualsWithDelta(100.4 / 79.6 - 1, $different['spread_pct'] / 100, 1e-9);
        // L/NM tiap pelayaran yang ikut diuji, untuk titik grafik rute.
        $this->assertEqualsWithDelta([100, 101, 99, 100, 102], $different['routes'][0]['rates'], 1e-9);
        $this->assertEqualsWithDelta([80, 81, 79, 80, 78], $different['routes'][1]['rates'], 1e-9);
        $this->assertGreaterThan(0.2, $same['p']);
        $this->assertNull(VesselEvidence::routes([$route('B', [100, 90, 95])], 'mfo', 7));
    }

    public function test_route_rates_leave_out_days_the_engine_ran_mainly_on_the_other_fuel(): void
    {
        $passage = fn (float $perNm) => ['rows' => [$this->row(['nm' => 240, 'fuel_me_mfo' => 240 * $perNm]),
            $this->row(['nm' => 240, 'fuel_me_mfo' => 0, 'fuel_me_hsd' => 18000])]];
        $routes = [['origin' => 'A', 'destination' => 'B', 'items' => array_map($passage, [100, 101])],
            ['origin' => 'A', 'destination' => 'C', 'items' => array_map($passage, [80, 81])]];

        $this->assertEqualsWithDelta([100, 101], VesselEvidence::routes($routes, 'mfo', 7)['routes'][0]['rates'], 1e-9);
    }

    public function test_full_days_on_the_other_fuel_are_not_checked_for_patterns_or_speed(): void
    {
        $flat = array_map(fn (int $i) => $this->row(['speed_used' => 10 + $i / 4, 'fuel_me_mfo' => 24 * 500]), range(0, 23));
        $switched = [...$flat, $this->row(['speed_used' => 12.0, 'fuel_me_mfo' => 300, 'fuel_me_hsd' => 11000])];
        $vessel = ['sea_rows' => $switched, 'routes' => [], 'months' => [], 'headline' => ['rates' => \App\Services\FuelRates::of($switched)]];

        $this->assertSame(24, VesselEvidence::speed($switched, 'mfo')['days']);
        $this->assertEqualsWithDelta(0.0, VesselEvidence::speed($switched, 'mfo')['exponent'], 1e-9);
        $this->assertSame(24, VesselEvidence::of($vessel)['full_days']);
        $this->assertSame(24, VesselEvidence::patterns($switched, 'mfo')[0]['days']);
    }

    public function test_reefer_slope_is_reported_with_a_permutation_p_value(): void
    {
        $linked = array_map(fn (int $i) => $this->row(['reefers' => $i % 21, 'fuel_hsd' => 200 + 40 * ($i % 21) + 15 * sin($i)]), range(0, 39));
        $unlinked = array_map(fn (int $i) => $this->row(['reefers' => $i % 21, 'fuel_hsd' => 600 + 40 * sin(7 * $i)]), range(0, 39));
        $few = array_map(fn (int $i) => $this->row(['reefers' => $i < 10 ? $i : 0, 'fuel_hsd' => 300]), range(0, 39));

        $linkedResult = VesselEvidence::reefer($linked, 7);

        $this->assertEqualsWithDelta(40, $linkedResult['slope'], 1.5);
        $this->assertLessThan(0.05, $linkedResult['p']);
        $this->assertSame(38, $linkedResult['reefer_days']);
        $this->assertGreaterThan(0.05, VesselEvidence::reefer($unlinked, 7)['p']);
        $this->assertNull(VesselEvidence::reefer($few, 7));
    }

    public function test_reefer_leaves_out_far_out_hsd_days_and_groups_days_by_reefer_count(): void
    {
        $rows = array_map(fn (int $i) => $this->row(['reefers' => $i % 21, 'fuel_hsd' => 200 + 40 * ($i % 21)]), range(0, 41));
        $rows[] = $this->row(['reefers' => 3, 'fuel_hsd' => 50000]);

        $result = VesselEvidence::reefer($rows, 7);

        $this->assertSame(1, $result['excluded']);
        $this->assertEqualsWithDelta(40, $result['slope'], 1e-9);
        $this->assertSame(['0', '1–7', '8–14', '15–20'], array_column($result['groups'], 'label'));
        $this->assertSame([200.0, 360.0, 640.0, 900.0], array_column($result['groups'], 'median'));
        $this->assertSame([2, 14, 14, 12], array_column($result['groups'], 'days'));
    }

    public function test_reefer_leaves_out_days_the_engine_ran_on_hsd(): void
    {
        $rows = array_map(fn (int $i) => $this->row(['reefers' => $i % 21, 'fuel_hsd' => 200 + 40 * ($i % 21)]), range(0, 41));
        $rows[] = $this->row(['reefers' => 3, 'fuel_hsd' => 9000, 'me_switched' => true]);

        $result = VesselEvidence::reefer($rows, 7);

        $this->assertSame([42, 0], [$result['days'], $result['excluded']]);
    }

    public function test_speed_exponent_is_the_slope_of_log_fuel_per_hour_on_log_speed(): void
    {
        $cube = array_map(fn (int $i) => $this->row(['speed_used' => 10 + $i / 4, 'fuel_me_mfo' => 24 * 500 * ((10 + $i / 4) / 12) ** 3]), range(0, 23));
        $flat = array_map(fn (int $i) => $this->row(['speed_used' => 10 + $i / 4, 'fuel_me_mfo' => 24 * 500]), range(0, 23));

        $this->assertEqualsWithDelta(3.0, VesselEvidence::speed($cube, 'mfo')['exponent'], 1e-9);
        $this->assertEqualsWithDelta(0.0, VesselEvidence::speed($flat, 'mfo')['exponent'], 1e-9);
        $this->assertSame(24, VesselEvidence::speed($flat, 'mfo')['days']);
        $this->assertNull(VesselEvidence::speed(array_slice($flat, 0, 19), 'mfo'));
    }

    public function test_a_month_above_its_range_at_the_same_speed_reads_as_more_fuel_per_mile(): void
    {
        // Pola KLE Agt 2026: 25 L/NM sebelumnya, 34 L/NM pada kecepatan yang sama.
        $rows = array_merge($this->months(25.0), $this->month('2026-08', 34.0));

        $meaning = VesselEvidence::meanings($rows, $this->chart('me_nm', '2026-08', 'atas'), 'mfo', [])['me_nm']['2026-08'];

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

        $meaning = VesselEvidence::meanings($rows, $this->chart('me_nm', '2026-09', 'atas'), 'mfo', [])['me_nm']['2026-09'];

        $this->assertSame(['kecepatan', 'wajar: kapal lebih lambat (8,0 knot, biasanya 9,2)'], [$meaning['kind'], $meaning['text']]);
    }

    public function test_a_signal_on_a_vessel_that_writes_fuel_from_a_formula_is_the_crews_number_changing(): void
    {
        // Pola HSJ Sep 2026: BBM = 72 L × NM, lalu 69 L × NM.
        $rows = array_merge($this->months(72.0), $this->month('2026-09', 69.0));
        $pattern = [['code' => 'per_nm', 'share' => .9, 'value' => 72.0, 'days' => 60]];

        $meaning = VesselEvidence::meanings($rows, $this->chart('me_nm', '2026-09', 'bawah'), 'mfo', $pattern)['me_nm']['2026-09'];

        $this->assertSame(['rumus', 'kru mengganti hitungan: 72,0 → 69,0 L per NM'], [$meaning['kind'], $meaning['text']]);
    }

    public function test_fixed_litres_per_hour_still_reads_a_slower_month_per_mile_as_speed(): void
    {
        // Pola OSA Sep 2026: BBM M/E ditulis tetap 250 L per jam; lebih lambat, jadi per NM naik, bukan angka kru berubah.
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
        $pattern = [['code' => 'per_jam', 'share' => .9, 'value' => 250.0, 'days' => 39]];

        $meaning = VesselEvidence::meanings($rows, $this->chart('me_nm', '2026-09', 'atas'), 'mfo', $pattern)['me_nm']['2026-09'];

        $this->assertSame('kecepatan', $meaning['kind']);
    }

    public function test_a_formula_vessel_whose_fixed_number_stayed_the_same_is_not_called_a_crew_change(): void
    {
        // Pola BSA Apr 2026: hari berlayar penuh tetap 195 L per jam; MFO per 24 jam naik karena laporan pendek ber-BBM besar.
        $rows = [];
        foreach (range(1, 9) as $month) {
            foreach ([9, 10, 11, 10, 9] as $index => $knots) {
                $rows[] = $this->row(['date' => sprintf('2026-%02d-%02d', $month, $index + 1), 'nm' => $knots * 24.0, 'fuel_me_mfo' => 4680.0, 'fuel_mfo' => 4680.0]);
            }
        }
        $rows[] = $this->row(['date' => '2026-09-25', 'hours' => 0.7, 'nm' => 5.0, 'fuel_me_mfo' => 2769.0, 'fuel_mfo' => 2769.0]);
        $pattern = [['code' => 'per_jam', 'share' => .9, 'value' => 195.0, 'days' => 45]];

        $meaning = VesselEvidence::meanings($rows, $this->chart('mfo_24h', '2026-09', 'atas'), 'mfo', $pattern)['mfo_24h']['2026-09'];

        $this->assertSame(['sedikit', 'di atas biasanya; angka kru tetap 195,0 L per jam'], [$meaning['kind'], $meaning['text']]);
    }

    public function test_a_few_odd_days_do_not_make_a_month_read_as_more_fuel_at_the_same_speed(): void
    {
        // Pola SLA Sep 2026: kebanyakan hari sama dengan hari lain pada kecepatannya, 3 dari 7 hari jauh di atas.
        $rows = $this->months(25.0);
        foreach ([[9, 25], [10, 25], [11, 25], [9, 25], [10, 40], [11, 40], [9, 40]] as $index => [$knots, $perNm]) {
            $rows[] = $this->row(['date' => sprintf('2026-09-%02d', $index + 1), 'nm' => $knots * 24.0, 'fuel_me_mfo' => $perNm * $knots * 24, 'fuel_mfo' => $perNm * $knots * 24]);
        }

        $meaning = VesselEvidence::meanings($rows, $this->chart('me_nm', '2026-09', 'atas'), 'mfo', [])['me_nm']['2026-09'];

        $this->assertSame('kecepatan', $meaning['kind']);
    }

    public function test_hsd_per_day_rising_only_from_main_engine_hsd_says_so(): void
    {
        // Pola MBU Agt 2026: HSD mesin bantu tetap 900 L, HSD mesin utama naik di hari pendek.
        $rows = array_merge($this->months(25.0, ['fuel_hsd' => 900.0]), $this->month('2026-08', 25.0, ['fuel_hsd' => 1500.0, 'fuel_me_hsd' => 600.0]));

        $meaning = VesselEvidence::meanings($rows, $this->chart('hsd_day', '2026-08', 'atas'), 'mfo', [])['hsd_day']['2026-08'];

        $this->assertSame(['me_hsd', 'naik karena mesin utama ikut memakai HSD; mesin bantu normal'], [$meaning['kind'], $meaning['text']]);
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

        $meaning = VesselEvidence::meanings($rows, $this->chart('hsd_day', '2026-09', 'atas'), 'mfo', [])['hsd_day']['2026-09'];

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

        $meaning = VesselEvidence::meanings($rows, $this->chart('hsd_day', '2026-09', 'atas'), 'mfo', [])['hsd_day']['2026-09'];

        $this->assertSame(['reefer', 'wajar untuk jumlah reefernya'], [$meaning['kind'], $meaning['text']]);
    }

    public function test_eight_months_on_one_side_reads_as_a_shift_and_thin_months_keep_the_range_words(): void
    {
        // Pola KLE MFO per 24 jam: Okt 2025–Mei 2026 di bawah rata-rata, lalu naik; Agt tanpa hari pembanding.
        $months = ['2025-10', '2025-11', '2025-12', '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08'];
        $run = array_fill_keys(array_slice($months, 0, 8), 'bawah');
        $chart = ['mfo_24h' => ['points' => array_map(fn ($month) => ['month' => $month, 'value' => 1.0], $months),
            'signals' => $run + ['2026-08' => 'atas'], 'outside' => ['2026-08' => 'atas']]];

        $meanings = VesselEvidence::meanings([], $chart, 'mfo', [])['mfo_24h'];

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

        $result = VesselEvidence::routes($routes, 'mfo', 7);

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
        return array_replace(['in_period' => true, 'fuel_ok' => true, 'hours_ok' => true, 'distance_ok' => true, 'hours' => 24.0, 'nm' => 240.0,
            'speed_used' => 10.0, 'fuel_me_mfo' => 7920.0, 'fuel_me_hsd' => 0.0, 'fuel_hsd' => 300.0, 'reefers' => 0], $changes);
    }
}
