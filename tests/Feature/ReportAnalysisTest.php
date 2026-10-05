<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MaritimeReportService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class ReportAnalysisTest extends TestCase
{
    public function test_vessel_analysis_prioritizes_charts_and_explains_terms_with_collapsible_details(): void
    {
        $response = $this->actingAs($this->user())->get('/report-analysis?scope=vessel&vessel_id=FIX');
        $response->assertOk()->assertSee('Arti istilah')->assertSee('Median dan rata-rata');
        $html = $response->getContent();
        $this->assertLessThan(strpos($html, 'id="data-checks"'), strpos($html, 'id="charts-title"'));
        $this->assertLessThan(strpos($html, 'id="data-checks"'), strpos($html, 'id="vessel-status"'));
        $response->assertSee('selected-vessel-context')->assertSee('BBM reefer belum bisa dihitung')
            ->assertDontSee('Sumbu hari operasional')->assertDontSee('Rasio daya dilaporkan terhadap master')
            ->assertDontSee('Angka harian dan grafik terkait bersifat sementara');
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        foreach (['data-checks', 'daily-activity', 'journey-history', 'more-analysis', 'vessel-status', 'analysis-glossary'] as $id) {
            $this->assertSame(1, $xpath->query('//details[@id="'.$id.'"]')->length, $id);
            $this->assertSame(0, $xpath->query('//details[@id="'.$id.'"]/@open')->length, $id.' should start compact');
        }
        $this->assertSame(0, $xpath->query('//*[@id="charts-title"]/ancestor::details')->length, 'Charts must be visible immediately');
    }

    public function test_crew_notes_use_information_styling_and_management_avoids_unproven_verdicts(): void
    {
        DB::table('voyages')->where('source_key', 'FIX-departure-used')->update(['remarks' => '12.00 LT: OHN']);
        $this->actingAs($this->user())->get('/report-analysis?scope=vessel&vessel_id=FIX')
            ->assertOk()->assertSee('data-crew-notes="information"', false)
            ->assertSee('Singkatan kru yang belum dikenali — bukan penanda kesalahan')
            ->assertDontSee('Kode event yang maknanya belum dikonfirmasi')
            ->assertDontSee('Tidak ada tebakan.')
            ->assertDontSee('Bahan bakar yang bisa dihemat')
            ->assertDontSee('Rute paling boros')
            ->assertDontSee('laporan terburuk');
    }

    public function test_stationary_at_sea_report_is_not_a_speed_anomaly_in_either_panel(): void
    {
        $this->fixtureDaily(['vessel_id' => 'FIX', 'report_date' => '2026-04-10',
            'steam_time' => 10, 'steam_dist' => 0, 'ship_speed' => 0]);
        $row = DB::table('vessel_consumption_daily')->where('vessel_id', 'FIX')
            ->whereDate('report_date', '2026-04-10')->first();

        $analysis = app(MaritimeReportService::class)->analyze(['scope' => 'vessel', 'vessel_id' => 'FIX']);
        $this->assertNotContains('SEA-'.$row->id, array_column($analysis['anomalies'], 'id'));
    }

    use SeedsMaritimeFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearMaritimeFixtures();
        $this->seedReportFixtures();
    }

    protected function tearDown(): void
    {
        $this->clearMaritimeFixtures();
        parent::tearDown();
    }

    private function user(): User
    {
        $user = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        return $user;
    }

    private function seedReportFixtures(): void
    {
        $this->fixtureVessel('FIX', 'SPIL RETNO');
        $this->fixtureVessel('FIA', 'FIXTURE HSD ONLY');
        $this->fixtureVessel('FIB', 'FIXTURE DEPARTURE');

        $positiveDates = [
            '2026-01-05', '2026-01-06', '2026-01-07', '2026-01-08', '2026-01-09',
            '2026-04-05', '2026-04-06', '2026-04-07', '2026-04-08', '2026-04-09',
            '2026-08-05', '2026-08-06', '2026-08-07', '2026-08-08', '2026-08-09',
            '2026-09-01', '2026-09-02', '2026-09-03', '2026-09-04', '2026-09-05',
        ];
        foreach ($positiveDates as $date) {
            $this->fixtureDaily([
                'report_date' => $date,
                'vessel_id' => 'FIX',
                'me_mfo' => 500,
                'ae_mfo' => 100,
                'me_hsd' => 20,
                'boiler_hsd' => 10,
                'steam_time' => 12,
                'steam_dist' => 120,
                'ship_speed' => 10,
                'position' => 'MAKASSAR ROUTE',
            ]);
        }

        for ($day = 1; $day <= 20; $day++) {
            $this->fixtureDaily([
                'report_date' => sprintf('2026-01-%02d', $day),
                'vessel_id' => 'FIA',
                'me_mfo' => 0,
                'ae_mfo' => 0,
                'boiler_mfo' => 0,
                'me_hsd' => 100,
                'ae_hsd' => 20,
                'boiler_hsd' => 10,
                'genset_consum_hsd' => 5,
                'steam_time' => 12,
                'steam_dist' => 120,
                'ship_speed' => 10,
                'position' => 'HSD ONLY ROUTE',
            ]);
        }

        $this->fixtureDaily([
            'report_date' => '2026-03-30',
            'vessel_id' => 'FIX',
            'steam_time' => 1,
            'steam_dist' => 300,
            'ship_speed' => 10,
        ]);
        $this->fixtureDaily([
            'report_date' => '2026-06-02',
            'vessel_id' => 'FIX',
            'duration_manuev' => 2,
            'steam_time' => 24,
            'steam_dist' => 240,
            'ship_speed' => 10,
        ]);
        $this->fixtureDaily([
            'report_date' => '2026-06-05',
            'vessel_id' => 'FIX',
            'session_type' => 'port',
            'me_mfo' => 100,
            'me_hsd' => 10,
            'steam_time' => 0,
            'steam_dist' => 0,
            'ship_speed' => null,
            'position' => 'FIXTURE PORT',
        ]);

        $this->fixtureVoyage([
            'source_key' => 'FIX-departure-used',
            'vessel_id' => 'FIX',
            'departure_port' => 'JAKARTA',
            'destination' => 'SURABAYA',
            'departure_at' => '2026-01-01 08:00:00',
            'arrival_at' => '2026-01-03 08:00:00',
            'arrival_payload' => ['DURATION AT SEA (HOURS)' => '48'],
        ]);
        $this->fixtureVoyage([
            'source_key' => 'FIX-route-makassar',
            'vessel_id' => 'FIX',
            'departure_port' => 'MAKASSAR',
            'destination' => 'TIMIKA',
            'departure_at' => '2026-02-01 08:00:00',
            'arrival_at' => '2026-02-03 08:00:00',
            'arrival_payload' => ['DURATION AT SEA (HOURS)' => '48'],
        ]);
        $this->fixtureVoyage([
            'source_key' => 'FIX-suspect-rob',
            'vessel_id' => 'FIX',
            'departure_port' => 'AMBON',
            'destination' => 'TUAL',
            'departure_at' => '2026-03-25 08:00:00',
            'arrival_at' => '2026-03-29 08:00:00',
            'duration_hours' => 96,
            'distance_nm' => 300,
            'average_speed_knots' => 3.125,
            'total_mfo' => 1000,
            'total_hsd' => 25000,
            'hsd_at_sea' => 12560,
            'rob_hsd' => 12560,
            'arrival_payload' => [
                'DURATION AT SEA (HOURS)' => '96',
                'M/E HSD CONSUMPTION AT SEA' => '12560',
                'ROB HSD' => '12560',
                'REFERENCE' => '1256',
            ],
        ]);
        $this->fixtureVoyage([
            'source_key' => 'FIX-boundary',
            'vessel_id' => 'FIX',
            'departure_port' => 'BALIKPAPAN',
            'destination' => 'TUAL',
            'departure_at' => '2026-04-01 08:00:00',
            'arrival_at' => '2026-04-05 08:00:00',
            'duration_hours' => 96,
            'distance_nm' => 300,
            'average_speed_knots' => 3.125,
        ]);
        $this->fixtureVoyage([
            'source_key' => 'FIX-unmatched-departure',
            'vessel_id' => 'FIX',
            'departure_port' => 'SORONG',
            'destination' => 'MANOKWARI',
            'departure_at' => null,
            'arrival_at' => '2026-04-15 08:00:00',
            'duration_hours' => 48,
            'distance_nm' => 300,
            'average_speed_knots' => 6.25,
            'departure_payload' => null,
        ]);
        $this->fixtureVoyage([
            'source_key' => 'FIX-reported-duration',
            'vessel_id' => 'FIX',
            'departure_port' => 'JAKARTA',
            'destination' => 'SURABAYA',
            'departure_at' => '2026-06-10 08:00:00',
            'arrival_at' => '2026-06-12 08:00:00',
            'arrival_payload' => ['DURATION AT SEA (HOURS)' => '12.9'],
        ]);
        $this->fixtureVoyage([
            'source_key' => 'FIX-engine-split',
            'vessel_id' => 'FIX',
            'departure_port' => 'BALIKPAPAN',
            'destination' => 'TUAL',
            'departure_at' => '2026-07-01 08:00:00',
            'arrival_at' => '2026-07-03 08:00:00',
            'total_mfo' => 1300,
            'total_hsd' => 300,
            'arrival_payload' => [
                'M/E MFO CONSUMPTION AT SEA' => '1000',
                'A/E MFO CONSUMPTION AT SEA' => '300',
                'BOILER HSD CONSUMPTION AT SEA' => '200',
            ],
            'departure_payload' => ['M/E HSD CONSUMPTION AT SEA' => '100'],
        ]);
        $this->fixtureVoyage([
            'source_key' => 'FIX-maneuver',
            'vessel_id' => 'FIX',
            'departure_port' => 'TUAL',
            'destination' => 'JAYAPURA',
            'departure_at' => '2026-06-01 08:00:00',
            'arrival_at' => '2026-06-03 08:00:00',
        ]);
        $this->fixtureVoyage([
            'source_key' => 'FIX-low-mfo',
            'vessel_id' => 'FIX',
            'departure_port' => 'JAKARTA',
            'destination' => 'BANDAR',
            'departure_at' => '2026-08-01 08:00:00',
            'arrival_at' => '2026-08-03 08:00:00',
            'total_mfo' => 50,
            'total_hsd' => 0,
        ]);
        // Tanggal relatif, bukan absolut: "arrival masa depan" harus tetap masa
        // depan besok, kalau tidak test ini busuk sendiri tanggal 2026-09-29.
        $this->fixtureVoyage([
            'source_key' => 'FIX-future-arrival',
            'vessel_id' => 'FIX',
            'departure_port' => 'MAKASSAR',
            'destination' => 'TIMIKA',
            'departure_at' => now()->addDay()->toDateTimeString(),
            'arrival_at' => now()->addDays(3)->toDateTimeString(),
        ]);
        $this->fixtureVoyage([
            'source_key' => 'FIA-hsd-only',
            'vessel_id' => 'FIA',
            'departure_port' => 'AMBON',
            'destination' => 'TUAL',
            'departure_at' => '2026-01-05 08:00:00',
            'arrival_at' => '2026-01-07 08:00:00',
            'total_mfo' => 0,
            'total_hsd' => 1000,
        ]);

        $this->fixtureDeparture([
            'source_key' => 'FIX-used-departure',
            'vessel_id' => 'FIX',
            'destination' => 'SURABAYA',
            'departed_at' => '2026-01-01 08:00:00',
        ]);
        $this->fixtureDeparture([
            'source_key' => 'FIX-orphan-departure',
            'vessel_id' => 'FIX',
            'destination' => 'BIAK',
            'departed_at' => '2026-01-01 08:00:00',
        ]);
    }

    public function test_overall_vessel_and_route_pages_show_observed_data_without_price_claims(): void
    {
        $overall = $this->actingAs($this->user())->get('/report-analysis');
        $overall->assertOk()->assertSee('Keseluruhan')->assertSee('Per kapal')->assertSee('Per rute')
            ->assertSee('Perjalanan antarpelabuhan')->assertSee('Rangkaian perjalanan terbaru (perkiraan)')
            ->assertDontSee('Total Leg')->assertDontSee('API memberi satu laporan per leg')
            ->assertSee('Cakupan dan kualitas data')->assertSee('Ringkasan untuk keputusan')
            ->assertSee('Bagaimana BBM per jarak berubah tiap bulan?')->assertSee('Grafik rute tersibuk')
            ->assertSee('Grafik jenis temuan')->assertSee('sebagian bulan')->assertSee('Lihat seluruh')
            ->assertDontSee('Potensi Penghematan Tahunan');

        $vessel = $this->get('/report-analysis?scope=vessel&vessel_id=FIX');
        $vessel->assertOk()->assertSee('Status terbaru kapal')->assertSee('Perbandingan kapal sebanding')
            ->assertSee('SPIL RETNO')->assertDontSee('Sister Ship Anomaly Detection');

        $route = $this->get('/report-analysis?scope=route&route_key=MAKASSAR%7CTIMIKA');
        $route->assertOk()->assertSee('kapal pada rute ini');

        $analysis = app(MaritimeReportService::class)->analyze();
        $this->assertGreaterThan(0, $analysis['quality']['low_mfo']);
        $this->assertCount(array_sum($analysis['quality']), $analysis['anomalies']);
    }

    public function test_arrival_period_includes_whole_completed_trip_without_clipping_departure(): void
    {
        $candidate = DB::table('voyages')->where('source_key', 'FIX-boundary')->first();
        $this->assertNotNull($candidate);

        $start = Carbon::parse($candidate->departure_at)->addDay()->toDateString();
        $end = Carbon::parse($candidate->arrival_at)->addDay()->toDateString();
        $result = app(MaritimeReportService::class)->analyze([
            'scope' => 'vessel', 'vessel_id' => $candidate->vessel_id,
            'start_date' => $start, 'end_date' => $end,
        ]);

        $this->assertSame(0, $result['quality']['clipped_start']);
        $this->assertContains($candidate->id, array_map(fn ($row) => $row->id, $result['voyages']));
        $this->assertSame($result['summary']['voyages'], array_sum($result['fuel_assessment']));
        $this->assertCount(array_sum($result['quality']), $result['anomalies']);
        $this->assertNotContains($candidate->id, array_column($result['anomalies'], 'id'));
        foreach ($result['voyages'] as $voyage) {
            $this->assertLessThanOrEqual(25, $voyage->average_speed_knots);
            $this->assertGreaterThanOrEqual(1, $voyage->average_speed_knots);
        }

        $endClipped = app(MaritimeReportService::class)->analyze([
            'scope' => 'vessel', 'vessel_id' => $candidate->vessel_id,
            'start_date' => Carbon::parse($candidate->departure_at)->subDay()->toDateString(),
            'end_date' => Carbon::parse($candidate->arrival_at)->subDay()->toDateString(),
        ]);
        $this->assertSame(0, $endClipped['quality']['clipped_end']);
        $this->assertNotContains($candidate->id, array_map(fn ($row) => $row->id, $endClipped['voyages']));
    }

    public function test_suspected_rob_copy_is_listed_but_not_counted_as_consumption(): void
    {
        $candidate = DB::table('voyages')->where('source_key', 'FIX-suspect-rob')->first();
        $this->assertNotNull($candidate);

        $result = app(MaritimeReportService::class)->analyze([
            'scope' => 'vessel', 'vessel_id' => $candidate->vessel_id,
            'start_date' => Carbon::parse($candidate->departure_at)->subDay()->toDateString(),
            'end_date' => Carbon::parse($candidate->arrival_at)->addDay()->toDateString(),
        ]);

        $this->assertGreaterThan(0, $result['quality']['suspect_rob_copy']);
        $this->assertNotContains($candidate->id, array_map(fn ($row) => $row->id, $result['voyages']));
        $this->assertSame('HSD M/E sama dengan ROB: angka ditahan untuk verifikasi, belum dinyatakan salah', collect($result['anomalies'])->firstWhere('id', $candidate->id)['type']);
    }

    public function test_data_explorer_is_reachable_and_flags_source_rows(): void
    {
        $this->get('/report-analysis/data')->assertRedirect('/login');
        $this->actingAs($this->user())->get('/report-analysis')->assertOk()
            ->assertSee('Lihat seluruh data dan penanda anomali');

        $this->get('/report-analysis/data')->assertOk()
            ->assertSee('Semua Data Laporan Maritim')
            ->assertSee('Saat berangkat (Departure)')
            ->assertSee('Harian di laut (At Sea)')
            ->assertSee('Harian di pelabuhan (In Port)')
            ->assertSee('Saat tiba (Arrival)');
        $this->get('/report-analysis/data?type=voyage&vessel_id=FIX&start_date=2026-03-29&end_date=2026-03-29&flagged_only=1')
            ->assertOk()->assertSee('HSD M/E sama dengan ROB')->assertSee('1256');
        $this->get('/report-analysis/data?type=sea&flagged_only=1')->assertOk()
            ->assertSee('Speed At Sea perlu ditinjau');
        $this->get('/report-analysis/data?type=port')->assertOk()->assertSee('Tidak ada penanda dari aturan saat ini')
            ->assertDontSee('Belum dinilai otomatis');
        $this->get('/report-analysis/data?type=departure')->assertOk()
            ->assertSee('Belum dinilai otomatis')->assertSee('Departure');

        $regular = new User(['name' => 'Bunker User', 'username' => 'bunker.user', 'role' => 'user']);
        $regular->id = 2;
        $this->actingAs($regular)->get('/report-analysis/data?type=departure')->assertOk();
    }

    public function test_unmatched_departure_is_not_treated_as_completed_voyage(): void
    {
        $candidate = DB::table('voyages')->where('source_key', 'FIX-unmatched-departure')->first();
        $this->assertNotNull($candidate);
        $analysis = app(MaritimeReportService::class)->analyze([
            'scope' => 'vessel', 'vessel_id' => $candidate->vessel_id,
            'start_date' => Carbon::parse($candidate->arrival_at)->subMonth()->toDateString(),
            'end_date' => Carbon::parse($candidate->arrival_at)->addMonth()->toDateString(),
        ]);
        $this->assertNotContains($candidate->id, array_map(fn ($row) => $row->id, $analysis['voyages']));
        $this->assertContains($candidate->id, array_column($analysis['anomalies'], 'id'));
    }

    public function test_engine_fuel_groups_me_ae_other(): void
    {
        $service = app(MaritimeReportService::class);
        $result = $service->engineFuel([
            'M/E MFO CONSUMPTION AT SEA' => '1000',
            'M/E HSD CONSUMPTION AT SEA' => '200',
            'A/E MFO CONSUMPTION AT SEA' => '300',
            'BOILER HSD CONSUMPTION AT SEA' => '50',
            'ROB HSD' => '8888',
        ]);
        $this->assertSame(1200.0, $result['me']);
        $this->assertSame(300.0, $result['ae']);
        $this->assertSame(50.0, $result['other']);
    }

    public function test_engine_fuel_tolerates_comma_decimals_and_missing_keys(): void
    {
        $service = app(MaritimeReportService::class);
        $result = $service->engineFuel(['M/E MFO CONSUMPTION AT SEA' => '1508,3']);
        $this->assertSame(1508.3, $result['me']);
        $this->assertSame(0.0, $result['ae']);
        $this->assertSame(0.0, $result['other']);
    }

    public function test_voyage_detail_page_loads(): void
    {
        $voyage = DB::table('voyages')->where('source_key', 'FIX-departure-used')->first();
        $this->assertNotNull($voyage);
        $this->actingAs($this->user())->get(route('report.analysis.voyage', $voyage->id))
            ->assertOk()->assertSee($voyage->vessel_id);
    }

    public function test_voyage_detail_without_departure_says_not_verified(): void
    {
        $voyage = DB::table('voyages')->where('source_key', 'FIX-unmatched-departure')->first();
        $this->assertNotNull($voyage);
        $this->actingAs($this->user())->get(route('report.analysis.voyage', $voyage->id))
            ->assertOk()->assertSee('belum bisa dihitung');
    }

    public function test_voyage_detail_includes_reported_duration(): void
    {
        $voyage = DB::table('voyages')->where('source_key', 'FIX-reported-duration')->first();
        $this->assertNotNull($voyage);
        $detail = app(MaritimeReportService::class)->voyageDetail((int) $voyage->id);
        $this->assertNotNull($detail);
        $this->assertEqualsWithDelta(12.9, $detail['reported_duration_hours'], 0.01);
    }

    public function test_departure_explorer_shows_usage_status(): void
    {
        $this->actingAs($this->user())->get('/report-analysis/data?type=departure')
            ->assertOk()->assertSee('Terpakai')->assertSee('Belum terpakai');
    }

    public function test_departure_usage_matches_destination_not_just_time(): void
    {
        $time = '2026-08-15 10:00:00';
        DB::table('voyage_departure_reports')->insert([
            ['source_key' => 'fib-used', 'vessel_id' => 'FIB', 'destination' => 'TUAL',
                'departed_at' => $time, 'payload' => '{}',
                'created_at' => now(), 'updated_at' => now()],
            ['source_key' => 'fib-orphan', 'vessel_id' => 'FIB', 'destination' => 'BIAK',
                'departed_at' => $time, 'payload' => '{}',
                'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('voyages')->insert([
            'source_key' => 'fib-voy', 'vessel_id' => 'FIB', 'departure_port' => 'AMBON',
            'destination' => 'TUAL', 'departure_at' => $time, 'arrival_at' => '2026-08-16 10:00:00',
            'distance_nm' => 300, 'total_mfo' => 0, 'total_hsd' => 100,
            'source' => 'excel', 'arrival_payload' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            $html = $this->actingAs($this->user())
                ->get('/report-analysis/data?type=departure&vessel_id=FIB')->assertOk()->getContent();
            $tualPos = strpos($html, 'TUAL');
            $biakPos = strpos($html, 'BIAK');
            $this->assertNotFalse($tualPos);
            $this->assertNotFalse($biakPos);
            $this->assertStringContainsString('Terpakai', substr($html, $tualPos, 2000));
            $this->assertStringContainsString('Belum terpakai', substr($html, $biakPos, 2000));
        } finally {
            DB::table('voyages')->where('vessel_id', 'FIB')->delete();
            DB::table('voyage_departure_reports')->where('vessel_id', 'FIB')->delete();
        }
    }

    public function test_vessel_scope_shows_rob_history(): void
    {
        $analysis = app(MaritimeReportService::class)->analyze(['scope' => 'vessel', 'vessel_id' => 'FIX']);
        $this->assertNotEmpty($analysis['latest']['rob_history']);
        $this->actingAs($this->user())->get('/report-analysis?scope=vessel&vessel_id=FIX')
            ->assertOk()->assertSee('Sisa stok pada 10 laporan tiba terakhir');
    }

    public function test_route_scope_shows_vessels_with_engine_split_and_assessment(): void
    {
        $this->actingAs($this->user())->get('/report-analysis?scope=route&route_key=MAKASSAR%7CTIMIKA')
            ->assertOk()->assertSee('ME (L)')->assertSee('AE (L)')->assertSee('Pola belum dinilai');
    }

    public function test_vessel_scope_shows_ship_timeline(): void
    {
        $this->actingAs($this->user())->get('/report-analysis?scope=vessel&vessel_id=FIX')
            ->assertOk()->assertSee('Alur perjalanan')->assertSee('Lokasi terakhir yang dilaporkan')
            ->assertSee('Total waktu berangkat–tiba')->assertDontSee('Total berlayar');
    }

    public function test_timeline_sail_segments_show_fuel_and_rate(): void
    {
        $timeline = app(MaritimeReportService::class)->shipTimeline(
            'FIX', Carbon::parse('2025-01-01'), Carbon::parse('2026-09-24'));
        $sails = array_values(array_filter($timeline['segments'], fn ($s) => $s['kind'] === 'sail'));
        $this->assertNotEmpty($sails);
        $this->assertStringContainsString('L/NM', $sails[0]['detail']);
    }

    public function test_hsd_only_vessels_are_listed_and_never_flagged_low_mfo(): void
    {
        $analysis = app(MaritimeReportService::class)->analyze([
            'start_date' => '2025-01-01', 'end_date' => '2026-09-24',
        ]);
        $ids = array_column($analysis['hsd_only'], 'id');
        $this->assertNotEmpty($ids);
        foreach ($analysis['anomalies'] as $anomaly) {
            if ($anomaly['type'] === 'MFO hampir nol') {
                $this->assertNotContains($anomaly['vessel'], $ids);
            }
        }
    }

    public function test_timeline_and_detail_exclude_future_arrivals(): void
    {
        $future = DB::table('voyages')->where('source_key', 'FIX-future-arrival')->first();
        $this->assertNotNull($future);
        $detail = app(MaritimeReportService::class)->voyageDetail($future->id);
        $this->assertFalse($detail['verified']);
        $this->assertTrue($detail['future_arrival']);
        $timeline = app(MaritimeReportService::class)->shipTimeline(
            $future->vessel_id, Carbon::parse('2025-01-01'), Carbon::parse('2026-12-31'));
        $sailIds = array_column(
            array_filter($timeline['segments'], fn ($s) => $s['kind'] === 'sail'), 'voyage_id');
        $this->assertNotContains($future->id, $sailIds);
    }

    public function test_engine_fuel_parses_thousands_like_importer(): void
    {
        // Paritas dengan ImportBunkerExcel::number(): pemisah terakhir menang.
        $service = app(MaritimeReportService::class);
        $this->assertSame(1508.3, $service->engineFuel(['M/E MFO CONSUMPTION AT SEA' => '1.508,3'])['me']);
        $this->assertSame(1508.3, $service->engineFuel(['M/E MFO CONSUMPTION AT SEA' => '1,508.3'])['me']);
        $this->assertSame(88.9, $service->engineFuel(['M/E HSD CONSUMPTION AT SEA' => '88.901'])['me']);
        $this->assertSame(0.0, $service->engineFuel(['M/E HSD AT SEA' => '999'])['me']);
    }

    public function test_engine_split_matches_voyage_totals(): void
    {
        $row = DB::table('voyages')->where('source_key', 'FIX-engine-split')->first();
        $this->assertNotNull($row);
        $service = app(MaritimeReportService::class);
        $sum = $service->engineFuelTotal(
            json_decode($row->arrival_payload, true),
            json_decode($row->departure_payload, true)
        );
        $this->assertEqualsWithDelta(
            (float) $row->total_mfo + (float) $row->total_hsd,
            $sum['me'] + $sum['ae'] + $sum['other'], 1.0);
    }

    public function test_future_arrivals_outside_selected_period_do_not_pollute_its_quality_counts(): void
    {
        $start = today('Asia/Jakarta')->subYear()->addDay()->startOfDay();
        $expected = DB::table('voyages')->where('arrival_at', '>=', $start->toDateTimeString())
            ->where('arrival_at', '>', today('Asia/Jakarta')->endOfDay()->toDateTimeString())->count();
        $this->assertGreaterThan(0, $expected);
        $analysis = app(MaritimeReportService::class)->analyze();
        $end = today('Asia/Jakarta')->endOfDay();
        $inPeriod = DB::table('voyages')->whereBetween('arrival_at', [$start, $end])
            ->where('arrival_at', '>', now()->toDateTimeString())->count();
        $this->assertSame($inPeriod, $analysis['quality']['future_arrival']);
    }

    public function test_voyage_detail_shows_maneuver_duration(): void
    {
        $voyage = DB::table('voyages')->where('source_key', 'FIX-maneuver')->first();
        $this->assertNotNull($voyage);
        $this->actingAs($this->user())->get(route('report.analysis.voyage', $voyage->id))
            ->assertOk()->assertSee('Manuver');
    }
}
