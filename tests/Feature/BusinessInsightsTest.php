<?php

namespace Tests\Feature;

use App\Services\BusinessInsights;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Fixture-based, bukan mengandalkan data dev. Test yang bergantung pada data
 * nyata tetap hijau walau separuh datanya rusak — itulah bagaimana angka
 * L/NM 20,1 dan "kapal 279% di atas rata-rata" bisa lolos ke layar manajemen.
 */
class BusinessInsightsTest extends TestCase
{
    private const FIXTURE_VESSELS = ['AAA', 'BBB', 'CCC', 'DDD'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearFixtures();
    }

    protected function tearDown(): void
    {
        $this->clearFixtures();
        parent::tearDown();
    }

    private function clearFixtures(): void
    {
        $ids = self::FIXTURE_VESSELS;
        DB::table('vessel_consumption_daily')->whereIn('vessel_id', $ids)->delete();
        DB::table('voyages')->whereIn('vessel_id', $ids)->delete();
    }

    /**
     * 2 kapal, masing-masing 5 perjalanan. Setiap perjalanan 300 NM, 30 jam,
     * 9.000 L → 30 L/NM dan 10 knot. Keberangkatan dispaced 3 hari supaya
     * kapal benar-benar sempat tiba sebelum berangkat lagi.
     */
    private function seedFleet(): void
    {
        foreach (['AAA', 'BBB'] as $vessel) {
            for ($i = 0; $i < 5; $i++) {
                $depart = Carbon::parse('2026-01-01 08:00', 'Asia/Jakarta')->addDays($i * 3);
                $this->voyage($vessel, 'JAKARTA', 'SURABAYA',
                    $depart->toDateTimeString(), $depart->copy()->addHours(30)->toDateTimeString(), 300);
            }
        }
    }

    private function voyage(string $vessel, string $from, string $to, string $departed, string $arrived, float $nm, ?float $mfo = 6000, ?float $hsd = 3000): void
    {
        DB::table('voyages')->insert([
            'source_key' => $vessel.'-'.$from.'-'.$to.'-'.$arrived,
            'vessel_id' => $vessel,
            'departure_port' => $from,
            'destination' => $to,
            'departure_at' => $departed,
            'arrival_at' => $arrived,
            'duration_hours' => (strtotime($arrived) - strtotime($departed)) / 3600,
            'distance_nm' => $nm,
            'average_speed_knots' => 10,
            'total_mfo' => $mfo,
            'total_hsd' => $hsd,
            'source' => 'api',
            'arrival_payload' => '{}',
            'departure_payload' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_vessel_scope_never_returns_fleet_numbers(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $d = Carbon::parse('2026-08-01 08:00')->addDays($i * 3);
            $this->voyage('AAA', 'JAKARTA', 'SURABAYA', $d->toDateTimeString(), $d->copy()->addHours(30)->toDateTimeString(), 300, 6000, 3000);
            $this->voyage('BBB', 'SURABAYA', 'BALIKPAPAN', $d->toDateTimeString(), $d->copy()->addHours(40)->toDateTimeString(), 800, 12000, 6000);
        }

        $from = Carbon::parse('2026-08-01');
        $to = Carbon::parse('2026-08-31');
        $fleet = app(BusinessInsights::class)->fleet($from, $to);
        $aaa = app(BusinessInsights::class)->fleet($from, $to, 'AAA');

        $this->assertSame('fleet', $fleet['scope']['type']);
        $this->assertSame('vessel', $aaa['scope']['type']);
        $this->assertSame('AAA', $aaa['scope']['vessel_id']);
        $this->assertSame(5, $aaa['headline']['voyages'], 'Hanya perjalanan AAA yang boleh dihitung');
        $this->assertSame(1500.0, $aaa['headline']['total_nm']);
        $this->assertSame(45000.0, $aaa['headline']['total_fuel_l']);
        $this->assertSame([], $aaa['efficiency'], 'Ranking armada tidak relevan saat scope satu kapal');
        $this->assertCount(1, $aaa['routes'], 'Rute milik BBB tidak boleh muncul');
    }

    public function test_returns_all_business_sections(): void
    {
        $this->seedFleet();
        $result = app(BusinessInsights::class)->fleet(
            Carbon::parse('2026-01-01'), Carbon::parse('2026-01-31'));

        foreach (['headline', 'routes', 'vessel_routes', 'ports', 'fuel_split', 'efficiency', 'time_split', 'trend'] as $section) {
            $this->assertArrayHasKey($section, $result, "Bagian {$section} wajib ada");
        }
    }

    public function test_headline_numbers_are_exact_for_known_fixture(): void
    {
        $this->seedFleet();
        $headline = app(BusinessInsights::class)->fleet(
            Carbon::parse('2026-01-01'), Carbon::parse('2026-01-31'))['headline'];

        $this->assertSame(10, $headline['voyages']);
        $this->assertSame(3000.0, $headline['total_nm']);
        $this->assertSame(90000.0, $headline['total_fuel_l']);
        $this->assertSame(30.0, $headline['avg_l_per_nm']);
        $this->assertSame(10.0, $headline['avg_speed_knots']);
    }

    public function test_routes_expose_average_hours_speed_and_fuel(): void
    {
        $this->seedFleet();
        $routes = app(BusinessInsights::class)->fleet(
            Carbon::parse('2026-01-01'), Carbon::parse('2026-01-31'))['routes'];

        $this->assertCount(1, $routes);
        $this->assertSame('JAKARTA', $routes[0]['origin']);
        $this->assertSame('SURABAYA', $routes[0]['destination']);
        $this->assertSame(10, $routes[0]['voyages']);
        $this->assertSame(30.0, $routes[0]['avg_hours']);
        $this->assertSame(30.0, $routes[0]['avg_l_per_nm']);
    }

    public function test_vessel_routes_are_scoped_per_vessel(): void
    {
        $this->seedFleet();
        $rows = app(BusinessInsights::class)->fleet(
            Carbon::parse('2026-01-01'), Carbon::parse('2026-01-31'))['vessel_routes'];

        $this->assertCount(2, $rows, 'Tiap kapal harus punya barisnya sendiri');
        $this->assertSame(['AAA', 'BBB'], collect($rows)->pluck('vessel_id')->sort()->values()->all());
        foreach ($rows as $row) {
            $this->assertSame(5, $row['voyages']);
            $this->assertSame(30.0, $row['avg_l_per_nm']);
        }
    }

    public function test_vessels_with_different_fuel_are_ranked_against_the_fleet(): void
    {
        // AAA hemat 9.000 L, BBB boros 18.000 L per perjalanan, keduanya 300 NM.
        for ($i = 0; $i < 5; $i++) {
            $depart = Carbon::parse('2026-02-01 08:00', 'Asia/Jakarta')->addDays($i * 3);
            $this->voyage('AAA', 'JAKARTA', 'SURABAYA',
                $depart->toDateTimeString(), $depart->copy()->addHours(30)->toDateTimeString(), 300, 6000, 3000);
            $this->voyage('BBB', 'JAKARTA', 'SURABAYA',
                $depart->toDateTimeString(), $depart->copy()->addHours(30)->toDateTimeString(), 300, 12000, 6000);
        }

        $efficiency = app(BusinessInsights::class)->fleet(
            Carbon::parse('2026-02-01'), Carbon::parse('2026-02-28'))['efficiency'];

        $this->assertCount(2, $efficiency);
        // Rata-rata armada = (5×9.000 + 5×18.000) / 3.000 NM = 45 L/NM
        $this->assertSame(60.0, $efficiency[1]['l_per_nm']);
        $this->assertSame(33.3, $efficiency[1]['vs_fleet_pct']);
        $this->assertSame(30.0, $efficiency[0]['l_per_nm']);
        $this->assertSame(-33.3, $efficiency[0]['vs_fleet_pct']);
    }

    public function test_fuel_split_separates_at_sea_and_in_port(): void
    {
        DB::table('vessel_consumption_daily')->insert([
            ['report_date' => '2026-03-01', 'vessel_id' => 'AAA', 'session_type' => 'sea',
                'me_mfo' => 1000, 'me_hsd' => 0, 'ae_mfo' => 0, 'ae_hsd' => 100,
                'boiler_mfo' => 0, 'boiler_hsd' => 0, 'genset_consum_hsd' => 0,
                'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['report_date' => '2026-03-01', 'vessel_id' => 'AAA', 'session_type' => 'port',
                'me_mfo' => 200, 'me_hsd' => 0, 'ae_mfo' => 0, 'ae_hsd' => 50,
                'boiler_mfo' => 0, 'boiler_hsd' => 0, 'genset_consum_hsd' => 25,
                'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $split = app(BusinessInsights::class)->fleet(
            Carbon::parse('2026-03-01'), Carbon::parse('2026-03-31'))['fuel_split'];

        $this->assertSame(1100.0, $split['at_sea']['total']);
        $this->assertSame(275.0, $split['in_port']['total'], 'Port mencakup genset');
        $this->assertSame(1, $split['at_sea']['reports']);
        $this->assertSame(1, $split['in_port']['reports']);
    }

    public function test_time_split_uses_calendar_hours_and_port_calls(): void
    {
        $this->seedFleet();
        $split = app(BusinessInsights::class)->fleet(
            Carbon::parse('2026-01-01'), Carbon::parse('2026-01-31'))['time_split'];

        // 10 perjalanan × 30 jam = 300 jam perjalanan.
        $this->assertSame(300.0, $split['voyage_hours']);
        $this->assertSame(8, $split['port_calls'], '4 jeda per kapal × 2 kapal');
        $this->assertEqualsWithDelta(
            $split['voyage_hours'] / ($split['voyage_hours'] + $split['port_hours']) * 100,
            $split['voyage_pct'],
            0.1
        );
    }

    public function test_trend_is_withheld_when_previous_period_is_too_thin(): void
    {
        $this->seedFleet();
        $trend = app(BusinessInsights::class)->fleet(
            Carbon::parse('2026-01-01'), Carbon::parse('2026-01-31'))['trend'];

        $this->assertFalse($trend['comparable'], 'Periode sebelumnya kosong tidak bisa dibandingkan');
        $this->assertNull($trend['change_pct']);
        $this->assertNotNull($trend['note']);
    }

    public function test_trend_reports_change_when_both_periods_are_full(): void
    {
        $this->seedFleet();
        for ($i = 0; $i < 6; $i++) {
            $depart = Carbon::parse('2025-12-01 08:00', 'Asia/Jakarta')->addDays($i * 3);
            $this->voyage('AAA', 'JAKARTA', 'SURABAYA',
                $depart->toDateTimeString(), $depart->copy()->addHours(30)->toDateTimeString(), 300, 9000, 4500);
        }

        $trend = app(BusinessInsights::class)->fleet(
            Carbon::parse('2026-01-01'), Carbon::parse('2026-01-31'))['trend'];

        $this->assertTrue($trend['comparable']);
        $this->assertSame(45.0, $trend['l_per_nm_previous'], '13.500 L / 300 NM');
        $this->assertSame(30.0, $trend['l_per_nm_now']);
        $this->assertSame(-33.3, $trend['change_pct']);
    }

    public function test_impossible_speed_is_excluded_from_management_numbers(): void
    {
        $this->seedFleet();
        // 300 NM dalam 1 jam = 300 knot, tidak mungkin
        $this->voyage('CCC', 'AMBON', 'TUAL', '2026-01-10 08:00', '2026-01-10 09:00', 300);

        $headline = app(BusinessInsights::class)->fleet(
            Carbon::parse('2026-01-01'), Carbon::parse('2026-01-31'))['headline'];

        $this->assertSame(10, $headline['voyages'], 'Perjalanan berkecepatan tidak mungkin tidak ikut dihitung');
        $this->assertSame(30.0, $headline['avg_l_per_nm'], 'Data_speed tidak mungkin tidak boleh menggeser rata-rata');
    }

    public function test_future_arrival_is_excluded(): void
    {
        $this->seedFleet();
        $this->voyage('DDD', 'AMBON', 'TUAL',
            now()->addDay()->toDateTimeString(), now()->addDays(2)->toDateTimeString(), 300);

        $headline = app(BusinessInsights::class)->fleet(
            Carbon::parse('2026-01-01'), now()->addDays(3))['headline'];

        $this->assertSame(10, $headline['voyages']);
    }

    public function test_empty_period_returns_zeroes_not_crash(): void
    {
        $result = app(BusinessInsights::class)->fleet(
            Carbon::parse('2000-01-01'), Carbon::parse('2000-01-31'));

        $this->assertSame(0, $result['headline']['voyages']);
        $this->assertSame([], $result['routes']);
        $this->assertSame([], $result['ports']);
        $this->assertSame([], $result['efficiency']);
    }
}
