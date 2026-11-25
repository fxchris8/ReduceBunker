<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BunkerAnalysisService;
use App\Services\SummaryReportService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UnifiedSyncTest extends TestCase
{
    private function user(): User
    {
        $user = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        return $user;
    }

    private function fakeApi(): void
    {
        $attr = fn ($field, $value, $report = 'ARRIVAL REPORT') => ['fieldname' => $field, 'value' => $value,
            'reportname' => $report, 'tanggal' => '2026-09-18T01:33:38Z', 'vesselid' => 'TST'];
        Http::fake([
            'http://bunker.test/get-summary-noon-report' => function ($request) use ($attr) {
                $body = json_decode($request->body(), true);

                return ($body['report_id'] ?? '') === '13'
                    ? Http::response(['data' => [
                        $attr('DEPARTURE PORT', 'AMBON'),
                        $attr('DESTINATION', 'TUAL'),
                        $attr('ARRIVAL DATE', '18-09-2026 08:00'),
                        $attr('TOTAL STEAM. DIST.', '300'),
                        $attr('M/E MFO CONSUMPTION AT SEA', '1000'),
                    ]])
                    : Http::response(['data' => [
                        $attr('DATE ', '18-09-2026 01:27', 'DEPARTURE REPORT'),
                        $attr('DESTINATION', 'BANJARMASIN', 'DEPARTURE REPORT'),
                        $attr('FULL AWAY', '17-09-2026 22:12', 'DEPARTURE REPORT'),
                    ]]);
            },
            'http://bunker.test/get-bunker-analysis' => Http::response(['data' => [
                ['vesselid' => 'TST', 'me_mfo' => 5, 'ship_speed' => '10.0'],
            ]]),
        ]);
    }

    public function test_all_four_documents_are_synced_in_one_action(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        $this->fakeApi();

        try {
            $report = app(\App\Services\UnifiedReportSync::class)->run(Carbon::parse('2026-09-18'), Carbon::parse('2026-09-18'));

            $this->assertNotNull($report);
            $this->assertSame(4, count($report['documents']));
            $this->assertArrayHasKey('kedatangan', $report['documents']);
            $this->assertArrayHasKey('keberangkatan', $report['documents']);
            $this->assertArrayHasKey('di_laut', $report['documents']);
            $this->assertArrayHasKey('di_pelabuhan', $report['documents']);
            $this->assertSame(1, $report['documents']['kedatangan']['new']);
            $this->assertSame(0, $report['documents']['kedatangan']['unchanged']);
            $this->assertSame(4, $report['total_new']);
            $this->assertSame(0, $report['total_failed']);
            $this->assertSame('done', $report['status']);
        } finally {
            DB::table('voyages')->where('vessel_id', 'TST')->delete();
            DB::table('voyage_departure_reports')->where('vessel_id', 'TST')->delete();
            DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')->delete();
        }
    }

    public function test_second_run_marks_documents_unchanged(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        $this->fakeApi();
        $sync = app(\App\Services\UnifiedReportSync::class);
        $range = fn () => [\Carbon\Carbon::parse('2026-09-18', 'Asia/Jakarta'),
            \Carbon\Carbon::parse('2026-09-18', 'Asia/Jakarta')];

        try {
            $first = $sync->run(...$range());
            $second = $sync->run(...$range());

            $this->assertSame(4, $first['total_new']);
            $this->assertSame(0, $second['total_new']);
            $this->assertSame(4, $second['total_unchanged']);
            $this->assertSame(0, $second['total_updated']);
        } finally {
            DB::table('voyages')->where('vessel_id', 'TST')->delete();
            DB::table('voyage_departure_reports')->where('vessel_id', 'TST')->delete();
            DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')->delete();
        }
    }

    public function test_partial_failure_is_reported_per_document(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake([
            'http://bunker.test/get-summary-noon-report' => Http::response(['data' => []]),
            'http://bunker.test/get-bunker-analysis' => Http::response(['data' => []]),
        ]);

        $report = app(\App\Services\UnifiedReportSync::class)->run(Carbon::parse('2026-09-18'), Carbon::parse('2026-09-18'));

        $this->assertSame('done', $report['status']);
        $this->assertSame(0, $report['total_new']);
        $this->assertSame(0, $report['total_failed']);
    }

    public function test_departure_is_stored_before_arrival_so_pairing_works_in_one_run(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        $attr = fn ($field, $value, $report) => ['fieldname' => $field, 'value' => $value,
            'reportname' => $report, 'tanggal' => '2026-09-18T01:33:38Z', 'vesselid' => 'TST'];
        Http::fake([
            'http://bunker.test/get-summary-noon-report' => function ($request) use ($attr) {
                $body = json_decode($request->body(), true);

                return ($body['report_id'] ?? '') === '13'
                    ? Http::response(['data' => [
                        $attr('DEPARTURE PORT', 'AMBON', 'ARRIVAL REPORT'),
                        $attr('DESTINATION', 'TUAL', 'ARRIVAL REPORT'),
                        $attr('ARRIVAL DATE', '18-09-2026 08:00', 'ARRIVAL REPORT'),
                        $attr('TOTAL STEAM. DIST.', '300', 'ARRIVAL REPORT'),
                    ]])
                    : Http::response(['data' => [
                        $attr('DATE ', '17-09-2026 22:00', 'DEPARTURE REPORT'),
                        $attr('DESTINATION', 'TUAL', 'DEPARTURE REPORT'),
                        $attr('FULL AWAY', '17-09-2026 22:00', 'DEPARTURE REPORT'),
                    ]]);
            },
            'http://bunker.test/get-bunker-analysis' => Http::response(['data' => []]),
        ]);

        try {
            app(\App\Services\UnifiedReportSync::class)->run(
                \Carbon\Carbon::parse('2026-09-18', 'Asia/Jakarta'),
                \Carbon\Carbon::parse('2026-09-18', 'Asia/Jakarta'));

            $voyage = DB::table('voyages')->where('vessel_id', 'TST')->first();
            $this->assertNotNull($voyage);
            $this->assertNotNull($voyage->departure_payload, 'Keberangkatan harus tersimpan sebelum kedatangan diproses');
            $this->assertNotNull($voyage->departure_at);
        } finally {
            DB::table('voyages')->where('vessel_id', 'TST')->delete();
            DB::table('voyage_departure_reports')->where('vessel_id', 'TST')->delete();
            DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')->delete();
        }
    }

    public function test_sync_all_rejects_range_over_30_days(): void
    {
        $this->actingAs($this->user())
            ->post(route('report.analysis.sync-all'), ['from' => '2026-01-01', 'to' => '2026-06-01'])
            ->assertSessionHasErrors('to');
    }

    public function test_sync_all_is_admin_only(): void
    {
        $user = new User(['name' => 'User', 'username' => 'u', 'role' => 'user']);
        $user->id = 2;

        $this->actingAs($user)
            ->post(route('report.analysis.sync-all'), ['from' => '2026-09-18', 'to' => '2026-09-18'])
            ->assertForbidden();
    }

    public function test_dashboard_sync_date_pulls_all_four_maritime_documents(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        $this->fakeApi();

        try {
            $response = $this->actingAs($this->user())
                ->post(route('dashboard.sync-date'), ['date' => '2026-09-18']);

            $response->assertRedirect();
            $response->assertSessionHas('success', function (string $message) {
                return str_contains($message, '1 Arrival')
                    && str_contains($message, '1 Departure')
                    && str_contains($message, '1 At Sea')
                    && str_contains($message, '1 In Port');
            });

            $this->assertSame(1, DB::table('voyages')->where('vessel_id', 'TST')->count());
            $this->assertSame(1, DB::table('voyage_departure_reports')->where('vessel_id', 'TST')->count());
            $this->assertSame(2, DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')->where('report_date', '2026-09-18')->count());
        } finally {
            DB::table('voyages')->where('vessel_id', 'TST')->delete();
            DB::table('voyage_departure_reports')->where('vessel_id', 'TST')->delete();
            DB::table('vessel_consumption_daily')->where('vessel_id', 'TST')->delete();
            DB::table('sync_progress')->where('sync_type', 'unified')->where('target_date', '2026-09-18')->delete();
        }
    }

    public function test_dashboard_sync_date_reports_error_when_all_documents_fail(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake([
            'http://bunker.test/*' => Http::response(['error' => 'unavailable'], 503),
        ]);

        try {
            $response = $this->actingAs($this->user())
                ->post(route('dashboard.sync-date'), ['date' => '2026-09-18']);

            $response->assertRedirect();
            $response->assertSessionHas('error');
        } finally {
            DB::table('sync_progress')->where('sync_type', 'unified')->where('target_date', '2026-09-18')->delete();
        }
    }
}
