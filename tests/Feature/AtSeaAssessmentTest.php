<?php

namespace Tests\Feature;

use App\Services\AtSeaAssessment;
use App\Services\BunkerAnalysisService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class AtSeaAssessmentTest extends TestCase
{
    use DatabaseTransactions, SeedsMaritimeFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('bunker_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        $this->clearMaritimeFixtures();
    }

    public function test_selected_snapshot_is_counted_once_with_context_and_original_payload_unchanged(): void
    {
        $this->fixtureDaily(['report_date' => '2026-05-31', 'departure' => 'MAKASSAR', 'destination' => 'SURABAYA']);
        $source = ['id' => 'old', 'vesselid' => 'FIX', 'tanggal' => '2026-06-01T11:00:00Z',
            'departure' => 'MAKASAR', 'destination' => 'SURABAYA', 'steam_time' => 24, 'steam_dist' => 240,
            'ship_speed' => 10, 'me_mfo' => 700];
        app(BunkerAnalysisService::class)->ingestDocument([$source,
            array_replace($source, ['id' => 'new', 'tanggal' => '2026-06-01T12:00:00Z', 'me_mfo' => 800])], Carbon::parse('2026-06-01'), 16);
        $this->fixtureDaily(['report_date' => '2026-06-02', 'departure' => 'MAKASSAR', 'destination' => 'SURABAYA']);
        $this->fixtureDaily(['report_date' => '2026-06-06', 'departure' => 'MAKASSAR', 'destination' => 'SURABAYA']);
        $before = DB::table('vessel_consumption_daily')->where('vessel_id', 'FIX')->orderBy('id')->get()->all();

        $result = app(AtSeaAssessment::class)->forPeriod(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-01'), 'fix');

        $this->assertCount(3, $result['rows_by_id']);
        $this->assertSame(1, $result['summary']['rows_scanned']);
        $row = collect($result['rows_by_id'])->firstWhere('in_period', true);
        $this->assertSame('new', $row['source_id']);
        $this->assertSame('MAKASAR', $row['source_departure']);
        $this->assertSame('MAKASSAR', $row['departure']);
        $this->assertSame(800.0, $row['fuel']);
        $this->assertTrue($row['incomplete']);
        $this->assertSame(24.0, $result['summary']['hours_total']);
        $this->assertEquals($before, DB::table('vessel_consumption_daily')->where('vessel_id', 'FIX')->orderBy('id')->get()->all());
    }

    public function test_a_late_report_kept_as_an_older_version_is_read_back_into_its_own_date(): void
    {
        $this->fixtureDaily(['report_date' => '2026-06-15', 'departure' => 'MAKASSAR', 'destination' => 'TIMIKA', 'distance_to_go' => 856]);
        $sea = ['vesselid' => 'FIX', 'departure' => 'MAKASSAR', 'destination' => 'TIMIKA', 'me_mfo' => '9000', 'me_hsd' => '0'];
        app(BunkerAnalysisService::class)->ingestDocument([
            $sea + ['id' => 'a', 'tanggal' => '2026-06-17T00:58:00Z', 'steam_time' => '24', 'steam_dist' => '265', 'ship_speed' => '11.04', 'distance_to_go' => '592'],
            $sea + ['id' => 'b', 'tanggal' => '2026-06-17T11:23:00Z', 'steam_time' => '23', 'steam_dist' => '266.8', 'ship_speed' => '11.6', 'distance_to_go' => '307'],
        ], Carbon::parse('2026-06-17'), 16);
        $before = DB::table('vessel_consumption_daily')->where('vessel_id', 'FIX')->orderBy('id')->get()->all();

        $result = app(AtSeaAssessment::class)->forPeriod(Carbon::parse('2026-06-15'), Carbon::parse('2026-06-17'), 'FIX');

        $this->assertSame(['2026-06-15', '2026-06-16', '2026-06-17'], array_column(array_values($result['rows_by_id']), 'date'));
        $this->assertSame(['laporan_telat'], array_column($result['findings'], 'code'));
        $this->assertEquals($before, DB::table('vessel_consumption_daily')->where('vessel_id', 'FIX')->orderBy('id')->get()->all());
    }

    public function test_rows_carry_the_reefer_count_of_the_daily_report(): void
    {
        $this->fixtureDaily(['report_date' => '2026-06-01', 'departure' => 'MAKASSAR', 'destination' => 'SURABAYA', 'total_rf' => 12]);
        $this->fixtureDaily(['report_date' => '2026-06-02', 'departure' => 'MAKASSAR', 'destination' => 'SURABAYA']);

        $rows = app(AtSeaAssessment::class)->forPeriod(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-02'), 'FIX')['rows_by_id'];

        $this->assertSame([12, 0], collect($rows)->sortBy('date')->pluck('reefers')->all());
    }

    public function test_rows_carry_fuel_per_engine_and_the_auxiliary_engines_running(): void
    {
        // Laporan baru mencatat jumlah A/E yang jalan dan jam paralelnya di payload; laporan lama (payload kosong) tidak.
        $this->fixtureDaily(['report_date' => '2026-06-01', 'departure' => 'MAKASSAR', 'destination' => 'SURABAYA', 'ae_mfo' => 100,
            'boiler_mfo' => 20, 'ae_hsd' => 300, 'boiler_hsd' => 50, 'genset_consum_hsd' => 10, 'raw_payload' => ['ae' => 2, 'ae_pararel_duration' => 6]]);
        $this->fixtureDaily(['report_date' => '2026-06-02', 'departure' => 'MAKASSAR', 'destination' => 'SURABAYA']);

        $rows = collect(app(AtSeaAssessment::class)->forPeriod(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-02'), 'FIX')['rows_by_id'])->sortBy('date')->values();

        $this->assertSame([100.0, 20.0, 300.0, 50.0, 10.0, 2, 6.0],
            [$rows[0]['fuel_ae_mfo'], $rows[0]['fuel_boiler_mfo'], $rows[0]['fuel_ae_hsd'], $rows[0]['fuel_boiler_hsd'], $rows[0]['fuel_genset_hsd'], $rows[0]['ae_running'], $rows[0]['ae_parallel_hours']]);
        $this->assertNull($rows[1]['ae_running']);
        $this->assertNull($rows[1]['ae_parallel_hours']);
    }

    public function test_main_engine_fuel_zero_is_measured_only_when_the_source_reports_both_fields(): void
    {
        // Kolom tabel bernilai 0 bila sumber tidak mengirim isiannya; payload sumber yang menentukan.
        $sea = ['departure' => 'JAKARTA', 'destination' => 'SURABAYA', 'steam_time' => '24', 'steam_dist' => '240', 'ship_speed' => '10'];
        $this->fixtureDaily(['report_date' => '2026-06-01', 'departure' => 'JAKARTA', 'destination' => 'SURABAYA',
            'me_mfo' => 0, 'me_hsd' => 0, 'raw_payload' => $sea + ['me_mfo' => '0', 'me_hsd' => '0']]);
        $this->fixtureDaily(['report_date' => '2026-06-03', 'departure' => 'JAKARTA', 'destination' => 'SURABAYA',
            'me_mfo' => 0, 'me_hsd' => 0, 'raw_payload' => $sea + ['me_mfo' => '0']]);

        $rows = array_values(app(AtSeaAssessment::class)->forPeriod(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-03'), 'FIX')['rows_by_id']);

        $this->assertSame([0.0, null], array_column($rows, 'me_fuel'));
    }

    public function test_rows_carry_propeller_slip_from_database_and_ignore_api_placeholder_zeros(): void
    {
        $sea = ['vesselid' => 'FIX', 'departure' => 'JAKARTA', 'destination' => 'SURABAYA',
            'steam_time' => '24', 'steam_dist' => '240', 'ship_speed' => '10', 'me_mfo' => '500', 'me_hsd' => '0'];
        app(BunkerAnalysisService::class)->ingestDocument([
            $sea + ['id' => 's1', 'tanggal' => '2026-06-01T12:00:00Z', 'prop_slip' => '11.25', 'propeller_slip' => '11.25'],
        ], Carbon::parse('2026-06-01'), 16);
        app(BunkerAnalysisService::class)->ingestDocument([
            $sea + ['id' => 's2', 'tanggal' => '2026-06-02T12:00:00Z', 'prop_slip' => '0', 'propeller_slip' => '-¿'],
        ], Carbon::parse('2026-06-02'), 16);
        $this->fixtureDaily(['report_date' => '2026-06-03', 'departure' => 'JAKARTA', 'destination' => 'SURABAYA', 'prop_slip' => -3.5]);

        $rows = collect(app(AtSeaAssessment::class)->forPeriod(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-03'), 'FIX')['rows_by_id'])
            ->sortBy('date')->values();

        $this->assertSame([11.25, null, -3.5], $rows->pluck('prop_slip')->all());
    }

    public function test_arrival_route_mismatch_is_found_the_same_way_for_the_fleet_and_for_one_vessel(): void
    {
        $this->fixtureDaily(['report_date' => '2026-06-10', 'departure' => 'TANJUNG EMAS', 'destination' => 'TANJUNG PRIOK']);
        $this->fixtureVoyage(['departure_port' => 'SEMARANG', 'destination' => 'JAKARTA', 'pairing_status' => 'terverifikasi',
            'departure_at' => '2026-06-10 07:12:00', 'arrival_at' => '2026-06-11 06:54:00', 'distance_nm' => 260]);
        $found = fn (array $result) => array_values(array_column(array_filter($result['findings'],
            fn ($finding) => $finding['code'] === 'rute_tiba_berbeda' && $finding['vessel_id'] === 'FIX'), 'id'));
        [$start, $end] = [Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30')];

        $fleet = $found(app(AtSeaAssessment::class)->forPeriod($start, $end));

        $this->assertCount(1, $fleet);
        $this->assertSame($fleet, $found(app(AtSeaAssessment::class)->forPeriod($start, $end, 'FIX')));
    }

    public function test_port_arrival_and_departure_events_explain_a_gap_without_claiming_missing_reports(): void
    {
        $this->fixtureDaily(['report_date' => '2026-06-01', 'departure' => 'JAKARTA', 'destination' => 'SURABAYA']);
        $this->fixtureDaily(['report_date' => '2026-06-03', 'departure' => 'JAKARTA', 'destination' => 'SURABAYA']);
        $this->fixtureDaily(['report_date' => '2026-06-02', 'session_type' => 'port']);
        $this->fixtureVoyage(['departure_at' => '2026-05-31 08:00:00', 'arrival_at' => '2026-06-02 08:00:00']);
        $this->fixtureDeparture(['departed_at' => '2026-06-02 18:00:00']);

        $result = app(AtSeaAssessment::class)->forPeriod(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-03'), 'FIX');

        $this->assertSame(2, $result['summary']['rows_scanned']);
        $this->assertSame([], $result['findings']);
        $rows = array_values($result['rows_by_id']);
        $this->assertNotSame($rows[0]['segment_id'], $rows[1]['segment_id']);
        $this->assertSame(['arrival', 'departure', 'port'], collect($rows[0]['context_events'])->pluck('type')->sort()->values()->all());
        $this->assertFalse($rows[0]['incomplete']);
    }
}
