<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MaritimeReportService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportAnalysisTest extends TestCase
{
    private function user(): User
    {
        $user = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        return $user;
    }

    public function test_overall_vessel_and_route_pages_show_observed_data_without_price_claims(): void
    {
        $overall = $this->actingAs($this->user())->get('/report-analysis');
        $overall->assertOk()->assertSee('Keseluruhan')->assertSee('Per kapal')->assertSee('Per rute')
            ->assertSee('Cakupan dan kualitas data')->assertSee('Ringkasan untuk keputusan')
            ->assertSee('Grafik tren konsumsi per bulan')->assertSee('Grafik rute tersibuk')
            ->assertSee('Grafik jenis temuan')->assertSee('Bulan parsial ditandai')->assertSee('Lihat seluruh')
            ->assertDontSee('Potensi Penghematan Tahunan');

        $vessel = $this->get('/report-analysis?scope=vessel&vessel_id=RET');
        $vessel->assertOk()->assertSee('Status terbaru kapal')->assertSee('Perbandingan kapal sebanding')
            ->assertSee('SPIL RETNO')->assertDontSee('Sister Ship Anomaly Detection');

        $route = $this->get('/report-analysis?scope=route&route_key=MAKASSAR%7CTIMIKA');
        $route->assertOk()->assertSee('kapal pada rute ini');

        $analysis = app(MaritimeReportService::class)->analyze();
        $this->assertGreaterThan(0, $analysis['quality']['low_mfo']);
        $this->assertCount(array_sum($analysis['quality']), $analysis['anomalies']);
    }

    public function test_boundary_clips_first_partial_voyage_and_excludes_unrealistic_speed(): void
    {
        $candidate = DB::table('voyages')->whereNotNull('departure_at')->whereNotNull('arrival_at')
            ->where('distance_nm', '>', 0)->where('duration_hours', '>', 24)
            ->whereBetween('average_speed_knots', [1, 25])->orderBy('arrival_at')->first();
        $this->assertNotNull($candidate);

        $start = Carbon::parse($candidate->departure_at)->addDay()->toDateString();
        $end = Carbon::parse($candidate->arrival_at)->addDay()->toDateString();
        $result = app(MaritimeReportService::class)->analyze([
            'scope' => 'vessel', 'vessel_id' => $candidate->vessel_id,
            'start_date' => $start, 'end_date' => $end,
        ]);

        $this->assertGreaterThan(0, $result['quality']['clipped_start']);
        $this->assertNotContains($candidate->id, array_map(fn ($row) => $row->id, $result['voyages']));
        $this->assertSame($result['summary']['voyages'], array_sum($result['fuel_assessment']));
        $this->assertCount(array_sum($result['quality']), $result['anomalies']);
        $this->assertContains($candidate->id, array_column($result['anomalies'], 'id'));
        $this->assertNotEmpty($result['anomalies'][0]['reason']);
        foreach ($result['voyages'] as $voyage) {
            $this->assertLessThanOrEqual(25, $voyage->average_speed_knots);
            $this->assertGreaterThanOrEqual(1, $voyage->average_speed_knots);
        }

        $endClipped = app(MaritimeReportService::class)->analyze([
            'scope' => 'vessel', 'vessel_id' => $candidate->vessel_id,
            'start_date' => Carbon::parse($candidate->departure_at)->subDay()->toDateString(),
            'end_date' => Carbon::parse($candidate->arrival_at)->subDay()->toDateString(),
        ]);
        $this->assertGreaterThan(0, $endClipped['quality']['clipped_end']);
        $this->assertNotContains($candidate->id, array_map(fn ($row) => $row->id, $endClipped['voyages']));
    }

    public function test_suspected_rob_copy_is_listed_but_not_counted_as_consumption(): void
    {
        $candidate = DB::table('voyages')->where('total_hsd', '>', 20000)->first();
        $this->assertNotNull($candidate);

        $result = app(MaritimeReportService::class)->analyze([
            'scope' => 'vessel', 'vessel_id' => $candidate->vessel_id,
            'start_date' => Carbon::parse($candidate->departure_at)->subDay()->toDateString(),
            'end_date' => Carbon::parse($candidate->arrival_at)->addDay()->toDateString(),
        ]);

        $this->assertGreaterThan(0, $result['quality']['suspect_rob_copy']);
        $this->assertNotContains($candidate->id, array_map(fn ($row) => $row->id, $result['voyages']));
        $this->assertSame('Konsumsi sama dengan ROB', collect($result['anomalies'])->firstWhere('id', $candidate->id)['type']);
    }

    public function test_data_explorer_is_reachable_and_flags_source_rows(): void
    {
        $this->get('/report-analysis/data')->assertRedirect('/login');
        $this->actingAs($this->user())->get('/report-analysis')->assertOk()
            ->assertSee('Lihat semua data dan flag anomali');

        $this->get('/report-analysis/data')->assertOk()
            ->assertSee('Semua Data Laporan Maritim')
            ->assertSee('Departure (')
            ->assertSee('At Sea (')
            ->assertSee('In Port (')
            ->assertSee('Arrival / voyage (');
        $this->get('/report-analysis/data?type=voyage&vessel_id=VEI&start_date=2026-03-29&end_date=2026-03-29&flagged_only=1')
            ->assertOk()->assertSee('Konsumsi sama dengan ROB')->assertSee('1256');
        $this->get('/report-analysis/data?type=sea&flagged_only=1')->assertOk()
            ->assertSee('Speed At Sea perlu ditinjau');
        $this->get('/report-analysis/data?type=port')->assertOk()->assertSee('Belum dinilai otomatis');
        $this->get('/report-analysis/data?type=departure')->assertOk()
            ->assertSee('Belum dinilai otomatis')->assertSee('Departure');

        $regular = new User(['name' => 'Bunker User', 'username' => 'bunker.user', 'role' => 'user']);
        $regular->id = 2;
        $this->actingAs($regular)->get('/report-analysis/data?type=departure')->assertOk();
    }

    public function test_unmatched_departure_is_not_treated_as_completed_voyage(): void
    {
        $candidate = DB::table('voyages')->whereNull('departure_payload')->whereNotNull('arrival_at')
            ->where('arrival_at', '<=', today('Asia/Jakarta')->toDateTimeString())->first();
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
        $voyage = DB::table('voyages')->first();
        $this->assertNotNull($voyage);
        $this->actingAs($this->user())->get(route('report.analysis.voyage', $voyage->id))
            ->assertOk()->assertSee($voyage->vessel_id);
    }

    public function test_voyage_detail_without_departure_says_not_verified(): void
    {
        $voyage = DB::table('voyages')->whereNull('departure_payload')->first();
        $this->assertNotNull($voyage);
        $this->actingAs($this->user())->get(route('report.analysis.voyage', $voyage->id))
            ->assertOk()->assertSee('belum terverifikasi');
    }

    public function test_voyage_detail_includes_reported_duration(): void
    {
        $detail = app(MaritimeReportService::class)->voyageDetail(76);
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
            ['source_key' => 'tst-used', 'vessel_id' => 'TST', 'destination' => 'TUAL',
                'departed_at' => $time, 'payload' => '{}',
                'created_at' => now(), 'updated_at' => now()],
            ['source_key' => 'tst-orphan', 'vessel_id' => 'TST', 'destination' => 'BIAK',
                'departed_at' => $time, 'payload' => '{}',
                'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('voyages')->insert([
            'source_key' => 'tst-voy', 'vessel_id' => 'TST', 'departure_port' => 'AMBON',
            'destination' => 'TUAL', 'departure_at' => $time, 'arrival_at' => '2026-08-16 10:00:00',
            'distance_nm' => 300, 'total_mfo' => 0, 'total_hsd' => 100,
            'source' => 'excel', 'arrival_payload' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            $html = $this->actingAs($this->user())
                ->get('/report-analysis/data?type=departure&vessel_id=TST')->assertOk()->getContent();
            $tualPos = strpos($html, 'TUAL');
            $biakPos = strpos($html, 'BIAK');
            $this->assertNotFalse($tualPos);
            $this->assertNotFalse($biakPos);
            $this->assertStringContainsString('Terpakai', substr($html, $tualPos, 2000));
            $this->assertStringContainsString('Belum terpakai', substr($html, $biakPos, 2000));
        } finally {
            DB::table('voyages')->where('vessel_id', 'TST')->delete();
            DB::table('voyage_departure_reports')->where('vessel_id', 'TST')->delete();
        }
    }

    public function test_vessel_scope_shows_rob_history(): void
    {
        $analysis = app(MaritimeReportService::class)->analyze(['scope' => 'vessel', 'vessel_id' => 'RET']);
        $this->assertNotEmpty($analysis['latest']['rob_history']);
        $this->actingAs($this->user())->get('/report-analysis?scope=vessel&vessel_id=RET')
            ->assertOk()->assertSee('Riwayat ROB');
    }

    public function test_route_scope_shows_vessels_with_engine_split_and_assessment(): void
    {
        $this->actingAs($this->user())->get('/report-analysis?scope=route&route_key=MAKASSAR%7CTIMIKA')
            ->assertOk()->assertSee('ME (L)')->assertSee('AE (L)')->assertSee('Pola belum dinilai');
    }

    public function test_vessel_scope_shows_ship_timeline(): void
    {
        $this->actingAs($this->user())->get('/report-analysis?scope=vessel&vessel_id=RET')
            ->assertOk()->assertSee('Alur perjalanan')->assertSee('Lokasi terkini');
    }

    public function test_timeline_sail_segments_show_fuel_and_rate(): void
    {
        $timeline = app(MaritimeReportService::class)->shipTimeline(
            'RET', Carbon::parse('2025-01-01'), Carbon::parse('2026-09-24'));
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
        $future = DB::table('voyages')->where('arrival_at', '>', today('Asia/Jakarta')->endOfDay()->toDateTimeString())
            ->whereNotNull('departure_payload')->first();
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
        $row = DB::table('voyages')->whereNotNull('departure_payload')->first();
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

    public function test_future_arrivals_counted_regardless_of_departure(): void
    {
        $start = today('Asia/Jakarta')->subYear()->addDay()->startOfDay();
        $expected = DB::table('voyages')->where('arrival_at', '>=', $start->toDateTimeString())
            ->where('arrival_at', '>', today('Asia/Jakarta')->endOfDay()->toDateTimeString())->count();
        $this->assertGreaterThan(0, $expected);
        $analysis = app(MaritimeReportService::class)->analyze();
        $this->assertSame($expected, $analysis['quality']['future_arrival']);
    }

    public function test_voyage_detail_shows_maneuver_duration(): void
    {
        $voyage = DB::table('voyages')->whereNotNull('departure_at')->whereNotNull('arrival_at')
            ->orderBy('id')->limit(50)->get()->first(function ($row) {
                return DB::table('vessel_consumption_daily')->where('vessel_id', $row->vessel_id)
                    ->whereBetween('report_date', [substr($row->departure_at, 0, 10), substr($row->arrival_at, 0, 10)])
                    ->exists();
            });
        $this->assertNotNull($voyage);
        $this->actingAs($this->user())->get(route('report.analysis.voyage', $voyage->id))
            ->assertOk()->assertSee('Manuver');
    }
}
