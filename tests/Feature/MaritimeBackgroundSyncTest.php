<?php

namespace Tests\Feature;

use App\Jobs\SyncMaritimeReports;
use App\Models\User;
use App\Services\TripGrouper;
use App\Services\UnifiedReportSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MaritimeBackgroundSyncTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = new User(['name' => 'Admin', 'username' => 'sync-test', 'role' => 'admin']);
        $admin->id = 1;

        return $admin;
    }

    public function test_seven_day_web_request_never_waits_for_upstream_api(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/*' => Http::response(['data' => []])]);
        Queue::fake();

        $this->actingAs($this->admin())->post(route('report.analysis.sync-all'), [
            'from' => '2026-09-18', 'to' => '2026-09-24',
        ])->assertRedirect();

        // Any upstream call here makes response time depend on 28 API requests,
        // reproducing the seven-day gateway timeout even with a healthy queue.
        Http::assertNothingSent();
        Queue::assertPushed(SyncMaritimeReports::class, fn ($job) => $job->connection === 'maritime');
    }

    public function test_duplicate_clicks_reuse_active_run_and_do_not_enqueue_twice(): void
    {
        Queue::fake();
        foreach ([1, 2] as $click) {
            $this->actingAs($this->admin())->post(route('report.analysis.sync-all'), [
                'from' => '2026-09-18', 'to' => '2026-09-24',
            ])->assertRedirect();
        }
        $this->assertSame(1, DB::table('maritime_sync_runs')->count());
        Queue::assertPushed(SyncMaritimeReports::class, 1);
    }

    public function test_worker_processes_28_documents_and_preserves_partial_failure(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/get-summary-noon-report' => Http::response(['data' => []]),
            'http://bunker.test/get-bunker-analysis' => function ($request) {
                return $request['report_id'] === '16' ? Http::response(['error' => 'unavailable'], 503)
                    : Http::response(['data' => []]);
            }]);
        Queue::fake();
        $response = $this->actingAs($this->admin())->post(route('report.analysis.sync-all'), [
            'from' => '2026-09-18', 'to' => '2026-09-24',
        ]);
        $id = $response->getSession()->get('sync_run_id');
        for ($day = 0; $day < 7; $day++) {
            (new SyncMaritimeReports($id))->handle(app(UnifiedReportSync::class), app(TripGrouper::class));
        }
        Http::assertSentCount(28);
        $this->actingAs($this->admin())->get(route('report.analysis.sync-status', $id))
            ->assertOk()->assertJsonPath('status', 'partial')->assertJsonPath('processed', 28)
            ->assertJsonPath('result.total_failed', 7)->assertJsonPath('result.documents.di_laut.fetched', 0)
            ->assertJsonPath('result.documents.di_pelabuhan.error', null);
        $this->assertNull(DB::table('maritime_sync_runs')->where('id', $id)->value('active_key'));
    }

    public function test_real_database_queue_serializes_and_runs_every_day_without_api_in_web_request(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/*' => Http::response(['data' => []])]);
        $response = $this->actingAs($this->admin())->post(route('report.analysis.sync-all'), [
            'from' => '2026-09-18', 'to' => '2026-09-24',
        ])->assertRedirect();
        Http::assertNothingSent();
        $this->assertSame(1, DB::table('jobs')->where('queue', 'maritime')->count());
        for ($day = 0; $day < 7; $day++) {
            \Illuminate\Support\Facades\Artisan::call('queue:work', ['connection' => 'maritime',
                '--queue' => 'maritime', '--once' => true, '--sleep' => 0, '--tries' => 1]);
        }
        Http::assertSentCount(28);
        $id = $response->getSession()->get('sync_run_id');
        $run = DB::table('maritime_sync_runs')->where('id', $id)->first();
        $this->assertSame('done', $run->status);
        $this->assertSame(7, $run->completed_days);
        $this->assertSame(0, DB::table('jobs')->where('queue', 'maritime')->count());
    }

    public function test_stopped_worker_marks_failure_without_erasing_saved_results(): void
    {
        DB::table('maritime_sync_runs')->insert(['id' => 'e4fd4c4b-fdcc-4dcf-b405-1ff834191108',
            'active_key' => 'active', 'from_date' => '2026-09-18', 'to_date' => '2026-09-24',
            'result' => '{"total_new":12}', 'created_at' => now(), 'updated_at' => now()]);
        (new SyncMaritimeReports('e4fd4c4b-fdcc-4dcf-b405-1ff834191108'))->failed(new \RuntimeException('timeout'));
        $row = DB::table('maritime_sync_runs')->first();
        $this->assertSame('failed', $row->status);
        $this->assertSame(12, json_decode($row->result, true)['total_new']);
        $this->assertNull($row->active_key);
    }

    public function test_status_and_name_confirmation_are_admin_only(): void
    {
        $user = new User(['name' => 'User', 'username' => 'user', 'role' => 'user']);
        $user->id = 2;
        $this->actingAs($user)->get('/report-analysis/sync-status/e4fd4c4b-fdcc-4dcf-b405-1ff834191108')->assertForbidden();
        $this->actingAs($user)->post(route('report.analysis.names.confirm'), ['alias' => 'TYPO', 'canonical' => 'MAKASSAR'])->assertForbidden();
    }

    public function test_31_inclusive_days_are_accepted(): void
    {
        Queue::fake();

        $this->actingAs($this->admin())->post(route('report.analysis.sync-all'), [
            'from' => '2026-08-01', 'to' => '2026-08-31',
        ])->assertRedirect()->assertSessionHasNoErrors();

        Queue::assertPushed(SyncMaritimeReports::class);
    }

    public function test_32_inclusive_days_are_rejected(): void
    {
        $this->actingAs($this->admin())->post(route('report.analysis.sync-all'), [
            'from' => '2026-08-01', 'to' => '2026-09-01',
        ])->assertSessionHasErrors('to');
    }
}
