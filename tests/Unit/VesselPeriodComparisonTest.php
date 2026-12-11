<?php

namespace Tests\Unit;

use App\Services\VesselPeriodComparison;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class VesselPeriodComparisonTest extends TestCase
{
    use DatabaseTransactions, SeedsMaritimeFixture;

    public function test_yoy_compares_full_12_months_and_uses_apple_to_apple_ytd_for_current_year(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');

        // 2025: Jan–Jun (masuk YTD 15 Jun) dan Nov (di luar YTD 15 Jun, hanya tampil di grafik 12 bulan).
        $this->fixtureDaily([
            'vessel_id' => 'FIX',
            'report_date' => '2025-03-10',
            'me_mfo' => 480,
            'ae_mfo' => 100,
            'boiler_hsd' => 50,
            'steam_time' => 24,
            'steam_dist' => 240,
            'ship_speed' => 10.0,
            'prop_slip' => 8.0,
            'exh_me_temp_unit_min_max' => '370/400',
            'scav_air_press' => 0.40,
            'me_tc_rpm' => 10000,
        ]);
        $this->fixtureDaily([
            'vessel_id' => 'FIX',
            'report_date' => '2025-11-10',
            'me_mfo' => 960,
            'ae_mfo' => 100,
            'boiler_hsd' => 50,
            'steam_time' => 24,
            'steam_dist' => 240,
            'ship_speed' => 10.0,
            'prop_slip' => 20.0,
        ]);

        // 2026: Mar (masuk YTD 15 Jun), konsumsi lebih tinggi +10% & slip naik +4 pt.
        $this->fixtureDaily([
            'vessel_id' => 'FIX',
            'report_date' => '2026-03-10',
            'me_mfo' => 528,
            'ae_mfo' => 100,
            'boiler_hsd' => 50,
            'steam_time' => 24,
            'steam_dist' => 240,
            'ship_speed' => 10.0,
            'prop_slip' => 12.0,
            'exh_me_temp_unit_min_max' => '390/420',
            'scav_air_press' => 0.44,
            'me_tc_rpm' => 10200,
        ]);

        $now = Carbon::parse('2026-06-15 15:00:00', 'Asia/Jakarta');
        $result = app(VesselPeriodComparison::class)->compare('FIX', 'yoy', ['cmp_year' => 2026], null, $now);

        $this->assertSame('yoy', $result['mode']);
        $this->assertSame('2026 vs 2025', $result['title']);
        $this->assertSame('2025-06-15', $result['previous_period']['end']);
        $this->assertCount(12, $result['series']['me_nm']);

        // YTD 2025 hanya menghitung 2025-03-10 (480/240 = 2.0 L/NM), bukan 2025-11-10 (4.0 L/NM).
        $this->assertEqualsWithDelta(2.2, $result['metrics']['me_nm']['current'], 0.01);
        $this->assertEqualsWithDelta(2.0, $result['metrics']['me_nm']['previous'], 0.01);
        $this->assertEqualsWithDelta(10.0, $result['metrics']['me_nm']['pct'], 0.1);
        $this->assertSame('worse', $result['metrics']['me_nm']['tone']);

        // Propeller slip delta dalam point (+4.0 pt), bukan persentase.
        $this->assertEqualsWithDelta(4.0, $result['metrics']['prop_slip']['diff'], 0.01);
        $this->assertSame('pt', $result['metrics']['prop_slip']['delta_mode']);
        $this->assertSame('worse', $result['metrics']['prop_slip']['tone']);

        // Engine performance ikut terhitung dan T/C No. 2 disembunyikan karena tidak ada data.
        $this->assertEqualsWithDelta(420.0, $result['metrics']['exh_max']['current'], 0.01);
        $this->assertEqualsWithDelta(400.0, $result['metrics']['exh_max']['previous'], 0.01);
        $this->assertEqualsWithDelta(0.44, $result['metrics']['scav_press']['current'], 0.001);
        $this->assertEqualsWithDelta(10200.0, $result['metrics']['tc1_rpm']['current'], 0.01);
        $this->assertArrayNotHasKey('tc2_rpm', $result['metrics']);

        // Titik Nov 2025 tetap ada di grafik 12 bulan.
        $novPoint = $result['series']['me_nm'][10];
        $this->assertSame('11', $novPoint['key']);
        $this->assertEqualsWithDelta(4.0, $novPoint['previous'], 0.01);

        // Konteks operasional periode terhitung untuk current & previous (YTD).
        $this->assertSame(1, $result['period_context']['current']['sea_days']);
        $this->assertEqualsWithDelta(24.0, $result['period_context']['current']['steam_hours'], 0.01);
        $this->assertEqualsWithDelta(240.0, $result['period_context']['current']['distance_nm'], 0.01);
        $this->assertSame(1, $result['period_context']['previous']['sea_days']);
    }

    public function test_yoy_compares_full_calendar_years_for_historical_years(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->fixtureDaily(['vessel_id' => 'FIX', 'report_date' => '2024-11-10', 'me_mfo' => 480, 'steam_dist' => 240]);
        $this->fixtureDaily(['vessel_id' => 'FIX', 'report_date' => '2025-11-10', 'me_mfo' => 600, 'steam_dist' => 240]);

        $now = Carbon::parse('2026-06-15 15:00:00', 'Asia/Jakarta');
        $result = app(VesselPeriodComparison::class)->compare('FIX', 'yoy', ['cmp_year' => 2025], null, $now);

        $this->assertSame('2025-12-31', $result['current_period']['end']);
        $this->assertSame('2024-12-31', $result['previous_period']['end']);
        $this->assertEqualsWithDelta(2.5, $result['metrics']['me_nm']['current'], 0.01);
        $this->assertEqualsWithDelta(2.0, $result['metrics']['me_nm']['previous'], 0.01);
    }

    public function test_mom_compares_selected_month_against_previous_month_by_day_of_month(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        // Lintas tahun: Jan 2026 vs Des 2025.
        $this->fixtureDaily([
            'vessel_id' => 'FIX',
            'report_date' => '2025-12-05',
            'departure' => 'JAKARTA',
            'destination' => 'SURABAYA',
            'me_mfo' => 600,
            'steam_dist' => 240,
            'total_rf' => 20,
            'raw_payload' => ['steam_time' => 24, 'steam_dist' => 240, 'ship_speed' => 10, 'me_mfo' => 600, 'me_hsd' => 0, 'ae' => 1, 'ae_pararel_duration' => 0],
        ]);
        $this->fixtureDaily([
            'vessel_id' => 'FIX',
            'report_date' => '2026-01-05',
            'departure' => 'SURABAYA',
            'destination' => 'MAKASSAR',
            'me_mfo' => 480,
            'steam_dist' => 240,
            'total_rf' => 35,
            'ae_paralel_duration' => 12,
            'raw_payload' => ['steam_time' => 24, 'steam_dist' => 240, 'ship_speed' => 10, 'me_mfo' => 480, 'me_hsd' => 0, 'ae' => 2, 'ae_pararel_duration' => 12],
        ]);

        $now = Carbon::parse('2026-06-15 15:00:00', 'Asia/Jakarta');
        $result = app(VesselPeriodComparison::class)->compare('FIX', 'mom', ['cmp_month' => '2026-01'], null, $now);

        $this->assertSame('mom', $result['mode']);
        $this->assertSame('2026-01-01', $result['current_period']['start']);
        $this->assertSame('2025-12-01', $result['previous_period']['start']);
        $this->assertCount(31, $result['series']['me_nm']);
        $this->assertEqualsWithDelta(2.0, $result['series']['me_nm'][4]['current'], 0.01);
        $this->assertEqualsWithDelta(2.5, $result['series']['me_nm'][4]['previous'], 0.01);
        $this->assertSame('better', $result['metrics']['me_nm']['tone']);
        $this->assertSame('SURABAYA → MAKASSAR', $result['period_context']['current']['top_route']);
        $this->assertEqualsWithDelta(35.0, $result['period_context']['current']['reefer_avg'], 0.01);
        $this->assertSame(35, $result['period_context']['current']['reefer_max']);
        $this->assertSame(1, $result['period_context']['current']['parallel_days']);
        $this->assertEqualsWithDelta(100.0, $result['period_context']['current']['parallel_share_pct'], 0.1);
        $this->assertSame(0, $result['period_context']['previous']['parallel_days']);
    }

    public function test_dod_detects_in_port_status_and_provides_last_two_sea_days_fallback(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->fixtureDaily(['vessel_id' => 'FIX', 'report_date' => '2026-06-10', 'me_mfo' => 480, 'steam_dist' => 240]);
        $this->fixtureDaily(['vessel_id' => 'FIX', 'report_date' => '2026-06-12', 'me_mfo' => 520, 'steam_dist' => 240]);
        $this->fixtureDaily([
            'vessel_id' => 'FIX',
            'report_date' => '2026-06-15',
            'session_type' => 'port',
            'position' => 'SURABAYA',
            'steam_time' => 0,
            'steam_dist' => 0,
            'ship_speed' => 0,
        ]);

        $now = Carbon::parse('2026-06-15 15:00:00', 'Asia/Jakarta');
        $result = app(VesselPeriodComparison::class)->compare('FIX', 'dod', ['cmp_date' => '2026-06-15'], null, $now);

        $this->assertSame('dod', $result['mode']);
        $this->assertSame('port', $result['day_context']['current']['status']);
        $this->assertStringContainsString('SURABAYA', $result['day_context']['current']['status_label']);
        $this->assertSame('no_report', $result['day_context']['previous']['status']);
        $this->assertNotNull($result['fallback']);
        $this->assertSame('last_two_sea_days', $result['fallback']['type']);
        $this->assertSame('2026-06-12', $result['fallback']['params']['cmp_date']);
        $this->assertSame('2026-06-10', $result['fallback']['params']['cmp_prev_date']);
    }

    public function test_dod_compares_two_specific_sea_days_with_engine_and_weather_context(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->fixtureDaily([
            'vessel_id' => 'FIX',
            'report_date' => '2026-06-10',
            'departure' => 'SURABAYA',
            'destination' => 'MAKASSAR',
            'me_mfo' => 480,
            'steam_dist' => 240,
            'ship_speed' => 10.0,
            'prop_slip' => 6.0,
            'exh_me_temp_unit_min_max' => '380/410',
            'scav_air_press' => 0.40,
            'me_tc_rpm' => 10000,
            'me_tc_no2_rpm' => 9800,
            'sea_state' => 'Calm',
        ]);
        $this->fixtureDaily([
            'vessel_id' => 'FIX',
            'report_date' => '2026-06-12',
            'departure' => 'MAKASSAR',
            'destination' => 'BITUNG',
            'me_mfo' => 540,
            'steam_dist' => 240,
            'ship_speed' => 10.5,
            'prop_slip' => 8.5,
            'exh_me_temp_unit_min_max' => '390/430',
            'scav_air_press' => 0.45,
            'me_tc_rpm' => 10400,
            'me_tc_no2_rpm' => 10100,
            'sea_state' => 'Moderate',
        ]);

        $now = Carbon::parse('2026-06-15 15:00:00', 'Asia/Jakarta');
        $result = app(VesselPeriodComparison::class)->compare('FIX', 'dod', [
            'cmp_date' => '2026-06-12',
            'cmp_prev_date' => '2026-06-10',
        ], null, $now);

        $this->assertTrue($result['day_context']['current']['has_data']);
        $this->assertTrue($result['day_context']['previous']['has_data']);
        $this->assertSame('MAKASSAR → BITUNG', $result['day_context']['current']['route']);
        $this->assertSame('Moderate', $result['day_context']['current']['weather']);
        $this->assertEqualsWithDelta(2.25, $result['metrics']['me_nm']['current'], 0.01);
        $this->assertEqualsWithDelta(2.0, $result['metrics']['me_nm']['previous'], 0.01);
        $this->assertArrayHasKey('tc2_rpm', $result['metrics']);
        $this->assertEqualsWithDelta(10100.0, $result['metrics']['tc2_rpm']['current'], 0.01);
        $this->assertNull($result['fallback']);
    }

    public function test_hsd_only_vessel_omits_mfo_metric_and_respects_hsd_source_filter(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->fixtureDaily([
            'vessel_id' => 'FIX',
            'report_date' => '2025-05-01',
            'me_mfo' => 0,
            'ae_mfo' => 0,
            'me_hsd' => 480,
            'ae_hsd' => 100,
            'boiler_hsd' => 30,
            'genset_consum_hsd' => 20,
            'steam_dist' => 240,
        ]);
        $this->fixtureDaily([
            'vessel_id' => 'FIX',
            'report_date' => '2026-05-01',
            'me_mfo' => 0,
            'ae_mfo' => 0,
            'me_hsd' => 520,
            'ae_hsd' => 120,
            'boiler_hsd' => 30,
            'genset_consum_hsd' => 40,
            'steam_dist' => 240,
        ]);

        $now = Carbon::parse('2026-06-15 15:00:00', 'Asia/Jakarta');
        $result = app(VesselPeriodComparison::class)->compare('FIX', 'yoy', ['cmp_year' => 2026], ['ae'], $now);

        $this->assertTrue($result['is_hsd_only']);
        $this->assertArrayNotHasKey('mfo_24h', $result['metrics']);
        // Hanya sumber A/E yang dihitung (120 vs 100, bukan 190 vs 150).
        $this->assertEqualsWithDelta(120.0, $result['metrics']['hsd_day']['current'], 0.01);
        $this->assertEqualsWithDelta(100.0, $result['metrics']['hsd_day']['previous'], 0.01);
    }
}
