<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BunkerAnalysisService;
use App\Services\SummaryReportService;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiSyncTest extends TestCase
{
    public function test_noon_fetch_uses_configured_ids_and_range_payload(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test',
            'services.bunker_api.noon_departure_id' => 12, 'services.bunker_api.noon_arrival_id' => 13]);
        Http::fake([
            'http://bunker.test/get-summary-noon-report' => Http::response(['data' => []]),
        ]);
        app(SummaryReportService::class)->syncForDate(Carbon::parse('2026-08-01', 'Asia/Jakarta'));
        Http::assertSentCount(2, 'http://bunker.test/get-summary-noon-report');
        Http::assertSent(fn ($request) => $request['report_id'] === '12'
            && $request['tanggal_start'] === '01/08/2026' && $request['tanggal_end'] === '01/08/2026');
    }

    public function test_sync_writes_progress_and_preserves_eav_payload(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake([
            'http://bunker.test/get-summary-noon-report' => Http::response(['data' => []]),
            'http://bunker.test/get-bunker-analysis' => Http::response(['data' => [
                ['vesselid' => 'TST', 'me_mfo' => '1.508,3', 'CUACA' => 'CERAH'],
            ]]),
        ]);
        try {
            $this->artisan('bunker:sync-daily', ['--date' => '2026-08-01'])->assertSuccessful();
            $progress = DB::table('sync_progress')->where('sync_type', 'daily')
                ->where('target_date', '2026-08-01')->first();
            $this->assertNotNull($progress);
            $this->assertSame('done', $progress->status);
            $stored = DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')
                ->where('report_date', '2026-08-01')->first();
            $this->assertNotNull($stored);
            $this->assertStringContainsString('CUACA', (string) $stored->raw_payload);
            $this->assertEqualsWithDelta(1508.3, (float) $stored->me_mfo, 0.01);
        } finally {
            DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')->where('report_date', '2026-08-01')->delete();
            DB::table('sync_progress')->where('sync_type', 'daily')->where('target_date', '2026-08-01')->delete();
        }
    }

    public function test_admin_can_trigger_api_sync_buttons(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake([
            'http://bunker.test/get-summary-noon-report' => Http::response(['data' => []]),
            'http://bunker.test/get-bunker-analysis' => Http::response(['data' => []]),
        ]);
        $admin = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $admin->id = 1;
        $regular = new User(['name' => 'Bunker User', 'username' => 'bunker.user', 'role' => 'user']);
        $regular->id = 2;

        try {
            \Illuminate\Support\Facades\Queue::fake();
            $this->actingAs($admin)->post(route('report.analysis.sync-all'),
                ['from' => '2026-08-02', 'to' => '2026-08-03'])->assertRedirect();
            \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SyncMaritimeReports::class);
            $this->actingAs($regular)->post(route('report.analysis.sync-all'),
                ['from' => '2026-08-02', 'to' => '2026-08-03'])->assertForbidden();
            $this->actingAs($admin)->post(route('report.analysis.sync-all'),
                ['from' => '2026-08-03', 'to' => '2026-08-02'])->assertSessionHasErrors();
            $this->actingAs($admin)->post(route('report.analysis.sync-all'),
                ['from' => '2026-01-01', 'to' => '2026-03-15'])->assertSessionHasErrors();
        } finally {
            DB::table('sync_progress')->whereIn('target_date', ['2026-08-02', '2026-08-03'])->delete();
            DB::table('maritime_sync_runs')->where('from_date', '2026-08-02')->delete();
        }
    }

    public function test_noon_fuel_parsing_matches_importer(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake([
            'http://bunker.test/get-summary-noon-report' => Http::response(['data' => [
                ['vesselid' => 'TST', 'DEPARTURE PORT' => 'AMBON', 'DESTINATION' => 'TUAL',
                    'ARRIVAL DATE' => '09/06/2026 23:30', 'TOTAL STEAM. DIST.' => '300',
                    'M/E MFO CONSUMPTION AT SEA' => '1.508,3'],
            ]]),
        ]);
        try {
            app(SummaryReportService::class)->syncForDate(Carbon::parse('2026-06-09', 'Asia/Jakarta'));
            $stored = DB::table('voyages')->where('vessel_id', 'TST')->first();
            $this->assertNotNull($stored);
            $this->assertEqualsWithDelta(1508.3, (float) $stored->total_mfo, 0.01);
        } finally {
            DB::table('voyages')->where('vessel_id', 'TST')->delete();
            DB::table('voyage_departure_reports')->where('vessel_id', 'TST')->delete();
        }
    }

    public function test_unpaired_arrival_does_not_store_garbage_speed(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake([
            'http://bunker.test/get-summary-noon-report' => Http::response(['data' => [
                ['vesselid' => 'TST', 'DEPARTURE PORT' => 'AMBON', 'DESTINATION' => 'TUAL',
                    'ARRIVAL DATE' => '09/06/2026 23:30', 'TOTAL STEAM. DIST.' => '300',
                    'DURATION AT SEA (HOURS)' => '1.74'],
            ]]),
        ]);
        try {
            app(SummaryReportService::class)->syncForDate(Carbon::parse('2026-06-09', 'Asia/Jakarta'));
            $stored = DB::table('voyages')->where('vessel_id', 'TST')->first();
            $this->assertNotNull($stored);
            $this->assertNull($stored->departure_at);
            $this->assertNull($stored->duration_hours);
            $this->assertNull($stored->average_speed_knots);
        } finally {
            DB::table('voyages')->where('vessel_id', 'TST')->delete();
            DB::table('voyage_departure_reports')->where('vessel_id', 'TST')->delete();
        }
    }

    public function test_arrival_rows_missing_key_fields_are_counted_as_skipped(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake([
            'http://bunker.test/get-summary-noon-report' => Http::response(['data' => [
                ['vesselid' => 'TST', 'DESTINATION' => 'TUAL', 'ARRIVAL DATE' => '09/06/2026 23:30'],
                ['vesselid' => 'TST', 'DEPARTURE PORT' => 'AMBON', 'DESTINATION' => 'TUAL',
                    'ARRIVAL DATE' => '09/06/2026 23:30', 'TOTAL STEAM. DIST.' => '300'],
            ]]),
        ]);
        try {
            $result = app(SummaryReportService::class)->syncForDate(Carbon::parse('2026-06-09', 'Asia/Jakarta'));
            $this->assertSame(1, $result['arrivals']);
            $this->assertSame(1, $result['arrivals_skipped']);
        } finally {
            DB::table('voyages')->where('vessel_id', 'TST')->delete();
            DB::table('voyage_departure_reports')->where('vessel_id', 'TST')->delete();
        }
    }

    public function test_daily_sync_aborts_fast_when_api_unreachable(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/*' => function () {
            throw new ConnectionException('Connection timed out');
        }]);
        try {
            $this->artisan('bunker:sync-daily', ['--from' => '2026-08-02', '--to' => '2026-08-05'])
                ->expectsOutputToContain('tidak terjangkau')
                ->assertFailed();
            $this->assertSame(1, DB::table('sync_progress')->where('sync_type', 'daily')
                ->whereIn('target_date', ['2026-08-02', '2026-08-03', '2026-08-04', '2026-08-05'])->count());
        } finally {
            DB::table('sync_progress')->where('sync_type', 'daily')
                ->whereIn('target_date', ['2026-08-02', '2026-08-03', '2026-08-04', '2026-08-05'])->delete();
        }
    }

    public function test_daily_sync_stores_reported_speed_and_position(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake([
            'http://bunker.test/get-bunker-analysis' => Http::response(['data' => [
                ['vesselid' => 'TST', 'me_mfo' => 5, 'ship_speed' => '6.06', 'steam_dist' => '142.4',
                    'steam_time' => '23.5', 'position' => 'SELAT MAKASSAR'],
            ]]),
        ]);
        try {
            app(BunkerAnalysisService::class)->syncForDate(Carbon::parse('2026-08-01', 'Asia/Jakarta'));
            $stored = DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')
                ->where('report_date', '2026-08-01')->where('session_type', 'sea')->first();
            $this->assertNotNull($stored);
            $this->assertEqualsWithDelta(6.06, (float) $stored->ship_speed, 0.001);
            $this->assertSame('SELAT MAKASSAR', $stored->position);
        } finally {
            DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')->delete();
        }
    }

    public function test_scheduled_daily_sync_updates_the_new_api_columns(): void
    {
        // Jalur scheduler (syncForDate) sebelumnya menduplikasi upsert tanpa
        // mappedReportColumns(), jadi selisih/excess/rpm/slip tidak pernah
        // berubah walau API mengirim nilai revisi.
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        $row = fn (array $extra) => array_merge([
            'vesselid' => 'TST', 'me_mfo' => 1000, 'me_hsd' => 0, 'ae_mfo' => 0, 'ae_hsd' => 0,
            'boiler_mfo' => 0, 'boiler_hsd' => 0, 'genset_consum_hsd' => 0,
        ], $extra);
        $revision = 0;
        $payload = fn (int $rev) => ['selisih' => $rev * 10, 'excess_mefo' => $rev * 3,
            'me_rpm' => 600 + $rev * 40, 'prop_slip' => 4.1 + $rev * 2.1, 'me_manuev_consum' => 7 + $rev * 4];

        // syncForDate memanggil endpoint dua kali (port lalu sea), jadi
        // revision bumped setelah dua panggilan, bukan satu.
        Http::fake(function () use ($row, $payload, &$revision) {
            $revision++;

            return Http::response(['data' => [$row($payload($revision <= 2 ? 1 : 2))]]);
        });

        try {
            $service = app(BunkerAnalysisService::class);
            $service->syncForDate(Carbon::parse('2026-08-02', 'Asia/Jakarta'));
            $before = DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')
                ->where('report_date', '2026-08-02')->where('session_type', 'sea')->first();
            $this->assertEqualsWithDelta(10, (float) $before->selisih, 0.001);

            $service->syncForDate(Carbon::parse('2026-08-02', 'Asia/Jakarta'));
            $after = DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')
                ->where('report_date', '2026-08-02')->where('session_type', 'sea')->first();

            $this->assertEqualsWithDelta(20, (float) $after->selisih, 0.001, 'selisih harus ter-update');
            $this->assertEqualsWithDelta(6, (float) $after->excess_mefo, 0.001, 'excess_mefo harus ter-update');
            $this->assertEqualsWithDelta(680, (float) $after->me_rpm, 0.001, 'me_rpm harus ter-update');
            $this->assertEqualsWithDelta(8.3, (float) $after->prop_slip, 0.001, 'prop_slip harus ter-update');
            $this->assertEqualsWithDelta(15, (float) $after->me_manuev_consum, 0.001, 'me_manuev_consum harus ter-update');
        } finally {
            DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')->delete();
        }
    }

    public function test_eav_noon_response_stores_single_arrival(): void
    {
        $attr = fn ($field, $value) => ['baseline' => null, 'fieldid' => '1', 'fieldname' => $field,
            'reportname' => 'ARRIVAL REPORT', 'tanggal' => '2026-09-18T01:50:04Z',
            'value' => $value, 'vesselid' => 'TST'];
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake([
            'http://bunker.test/get-summary-noon-report' => Http::response(['data' => [
                $attr('DEPARTURE PORT', 'Ambon'),
                $attr('DESTINATION', 'Tual'),
                $attr('ARRIVAL DATE', '17-09-2026 23:48'),
                $attr('ARRIVAL DATE', '17-09-2026 23:48'),
                $attr('TOTAL STEAM. DIST.', '300'),
                $attr('M/E MFO CONSUMPTION AT SEA', '1000'),
                $attr('ROB HSD', '15643'),
                $attr('ROB MFO', '51828'),
            ]]),
        ]);
        try {
            $result = app(SummaryReportService::class)->syncForDate(Carbon::parse('2026-09-18', 'Asia/Jakarta'));
            $this->assertSame(1, $result['arrivals']);
            $this->assertSame(0, $result['arrivals_skipped']);
            $stored = DB::table('voyages')->where('vessel_id', 'TST')->get();
            $this->assertCount(1, $stored);
            $this->assertSame('AMBON', $stored[0]->departure_port);
            $this->assertEqualsWithDelta(1000.0, (float) $stored[0]->total_mfo, 0.01);
            $this->assertEqualsWithDelta(15643.0, (float) $stored[0]->rob_hsd, 0.01);
            $this->assertEqualsWithDelta(51828.0, (float) $stored[0]->rob_mfo, 0.01);
        } finally {
            DB::table('voyages')->where('vessel_id', 'TST')->delete();
            DB::table('voyage_departure_reports')->where('vessel_id', 'TST')->delete();
        }
    }

    public function test_sync_reports_fetched_updated_and_new_counts(): void
    {
        $attr = fn ($field, $value) => ['fieldname' => $field, 'value' => $value,
            'reportname' => 'ARRIVAL REPORT', 'tanggal' => '2026-09-18T01:50:04Z', 'vesselid' => 'TST'];
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake([
            'http://bunker.test/get-summary-noon-report' => Http::response(['data' => [
                $attr('DEPARTURE PORT', 'Ambon'),
                $attr('DESTINATION', 'Tual'),
                $attr('ARRIVAL DATE', '17-09-2026 23:48'),
                $attr('TOTAL STEAM. DIST.', '300'),
            ]]),
            'http://bunker.test/get-bunker-analysis' => Http::response(['data' => [
                ['vesselid' => 'TST', 'me_mfo' => 5],
            ]]),
        ]);
        try {
            $date = Carbon::parse('2026-09-18', 'Asia/Jakarta');
            $first = app(SummaryReportService::class)->syncForDate($date);
            $this->assertSame(1, $first['arrivals_new']);
            $second = app(SummaryReportService::class)->syncForDate($date);
            $this->assertSame(0, $second['arrivals_new']);
            $this->assertSame(1, $second['arrivals']);

            $daily = app(BunkerAnalysisService::class)->syncForDate($date);
            $this->assertSame(2, $daily['new']);
            $dailyAgain = app(BunkerAnalysisService::class)->syncForDate($date);
            $this->assertSame(0, $dailyAgain['new']);
        } finally {
            DB::table('voyages')->where('vessel_id', 'TST')->delete();
            DB::table('voyage_departure_reports')->where('vessel_id', 'TST')->delete();
            DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')->delete();
        }
    }

    public function test_daily_sync_stores_and_updates_engine_telemetry_fields_from_report_16(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        $baseRow = [
            'vesselid' => 'TST',
            'me_mfo' => '6260',
            'steam_time' => '24',
            'steam_dist' => '157.4',
            'ship_speed' => '6.56',
            'exh_me_temp_unit_min_max' => '390/420',
            'load_me_ind' => '77',
            'me_tc_rpm' => '11600',
            'me_tc_no1_temp_in' => '300',
            'me_tc_no1_temp_out' => '390',
            'me_tc_no2_rpm' => '11800',
            'me_tc_no2_temp_in' => '300',
            'me_tc_no2_temp_out' => '390',
            'scav_air_press' => '0.5',
            'scav_air_temp' => '40',
            'sea_state' => 'Slight',
            'wind_direction' => 'NW',
            'force_wind_direction' => '17',
        ];
        $call = 0;
        Http::fake(function () use ($baseRow, &$call) {
            $call++;
            $row = $call <= 2 ? $baseRow : array_merge($baseRow, [
                'exh_me_temp_unit_min_max' => '395/425',
                'me_tc_rpm' => '11750',
                'scav_air_press' => '0.525',
            ]);

            return Http::response(['data' => [$row]]);
        });

        try {
            $service = app(BunkerAnalysisService::class);
            $date = Carbon::parse('2026-08-05', 'Asia/Jakarta');
            $service->syncForDate($date);

            $stored = DB::table('vessel_consumption_daily')
                ->where('vessel_id', 'TST')
                ->where('report_date', '2026-08-05')
                ->where('session_type', 'sea')
                ->first();
            $this->assertNotNull($stored);
            $this->assertSame('390/420', $stored->exh_me_temp_unit_min_max);
            $this->assertEqualsWithDelta(77.0, (float) $stored->load_me_ind, 0.001);
            $this->assertEqualsWithDelta(11600.0, (float) $stored->me_tc_rpm, 0.001);
            $this->assertEqualsWithDelta(300.0, (float) $stored->me_tc_no1_temp_in, 0.001);
            $this->assertEqualsWithDelta(390.0, (float) $stored->me_tc_no1_temp_out, 0.001);
            $this->assertEqualsWithDelta(11800.0, (float) $stored->me_tc_no2_rpm, 0.001);
            $this->assertEqualsWithDelta(300.0, (float) $stored->me_tc_no2_temp_in, 0.001);
            $this->assertEqualsWithDelta(390.0, (float) $stored->me_tc_no2_temp_out, 0.001);
            $this->assertEqualsWithDelta(0.5, (float) $stored->scav_air_press, 0.0005);
            $this->assertEqualsWithDelta(40.0, (float) $stored->scav_air_temp, 0.001);
            $this->assertSame('Slight', $stored->sea_state);
            $this->assertSame('NW', $stored->wind_direction);
            $this->assertSame('17', $stored->force_wind_direction);

            // Sinkronisasi ulang mendeteksi revisi dan memperbarui kolom telemetri.
            $service->syncForDate($date);
            $updated = DB::table('vessel_consumption_daily')
                ->where('vessel_id', 'TST')
                ->where('report_date', '2026-08-05')
                ->where('session_type', 'sea')
                ->first();
            $this->assertSame('395/425', $updated->exh_me_temp_unit_min_max);
            $this->assertEqualsWithDelta(11750.0, (float) $updated->me_tc_rpm, 0.001);
            $this->assertEqualsWithDelta(0.525, (float) $updated->scav_air_press, 0.0005);
        } finally {
            DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')->delete();
        }
    }
}
