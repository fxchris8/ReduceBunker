<?php

namespace Tests\Feature;

use App\Services\BunkerAnalysisService;
use App\Services\DailyAnomalyScan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DailySnapshotTest extends TestCase
{
    use DatabaseTransactions;

    private function row(array $changes = []): array
    {
        return array_replace([
            'id' => '1', 'vesselid' => 'DAILYTEST', 'tanggal' => '2026-08-01T12:00:00Z',
            'departure' => 'SURABAYA', 'destination' => 'MAKASSAR',
            'me_mfo' => '6820', 'ae_hsd' => '720', 'steam_time' => '24', 'steam_dist' => '256.1',
            'ship_speed' => '10.67', 'me_rpm' => '520', 'load_ae_1' => '40',
            'rob_mfo' => '98425', 'rob_hsd' => '18289', 'prop_slip' => '6.65',
        ], $changes);
    }

    private function ingest(array $rows): array
    {
        return app(BunkerAnalysisService::class)->ingestDocument($rows, Carbon::parse('2026-08-01'), 16);
    }

    private function stored(): object
    {
        return DB::table('vessel_consumption_daily')->where('vessel_id', 'DAILYTEST')->first();
    }

    public function test_identical_reports_with_different_ids_do_not_double_consumption_or_rpm(): void
    {
        $this->ingest([$this->row(), $this->row(['id' => '2'])]);
        $stored = $this->stored();
        $this->assertEqualsWithDelta(6820, (float) $stored->me_mfo, 0.01);
        $this->assertEqualsWithDelta(24, (float) $stored->steam_time, 0.01);
        $this->assertEqualsWithDelta(520, (float) $stored->me_rpm, 0.01);
        $this->assertEqualsWithDelta(40, (float) $stored->load_ae_1, 0.01);
    }

    public function test_conflicting_reports_choose_latest_independent_of_input_order_and_keep_sources(): void
    {
        $old = $this->row();
        $new = $this->row(['id' => '2', 'tanggal' => '2026-08-01T13:00:00Z',
            'me_mfo' => '7000', 'me_rpm' => '540', 'rob_mfo' => '90000']);
        $this->ingest([$new, $old]);
        $stored = $this->stored();
        $this->assertEqualsWithDelta(7000, (float) $stored->me_mfo, 0.01);
        $this->assertEqualsWithDelta(540, (float) $stored->me_rpm, 0.01);
        $this->assertEqualsWithDelta(90000, (float) $stored->rob_mfo, 0.01);
        $payload = json_decode($stored->raw_payload, true);
        $this->assertCount(2, $payload['_source_reports']);
        $this->assertTrue($payload['_selection']['conflicting']);
        $this->assertSame('latest_submission', $payload['_selection']['rule']);
        $this->ingest([$old, $new]);
        $this->assertEqualsWithDelta(7000, (float) $this->stored()->me_mfo, 0.01);

        $scan = app(DailyAnomalyScan::class)->scan(Carbon::parse('2026-08-01'), Carbon::parse('2026-08-01'), 'DAILYTEST');
        $this->assertArrayNotHasKey('laporan_harian_ganda', $scan['counts']);
        $this->assertCount(1, $scan['revisions']);
        $this->assertContains('rob_mfo', $scan['revisions'][0]['changed_fields']);

        $user = new \App\Models\User(['name' => 'Auditor', 'username' => 'auditor', 'role' => 'user']);
        $user->id = 1;
        $this->actingAs($user)->get(route('report.analysis.data', [
            'type' => 'sea', 'vessel_id' => 'DAILYTEST',
        ]))->assertOk()->assertSeeText('versi terbaru yang digunakan pada analisis')->assertSee('data-report-revision="information"', false);
    }

    public function test_rob_only_revision_is_reported_as_an_update(): void
    {
        $this->ingest([$this->row()]);
        $result = $this->ingest([$this->row(['rob_mfo' => '90000'])]);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(0, $result['unchanged']);
    }

    public function test_rob_only_revision_keeps_latest_stock_without_warning_or_double_fuel(): void
    {
        $this->ingest([$this->row(['rob_hsd' => '86074']),
            $this->row(['id' => '2', 'tanggal' => '2026-08-01T13:00:00Z', 'rob_hsd' => '26074'])]);
        $this->assertSame(26074.0, (float) $this->stored()->rob_hsd);
        $this->assertSame(6820.0, (float) $this->stored()->me_mfo);
        $scan = app(DailyAnomalyScan::class)->scan(Carbon::parse('2026-08-01'), Carbon::parse('2026-08-01'), 'DAILYTEST');
        $this->assertSame([], $scan['findings']);
        $this->assertCount(1, $scan['revisions']);
        $this->assertSame(['rob_hsd'], $scan['revisions'][0]['changed_fields']);
    }

    public function test_unknown_report_id_cannot_silently_become_in_port(): void
    {
        $this->expectException(\RuntimeException::class);
        app(BunkerAnalysisService::class)->ingestDocument([$this->row()], Carbon::parse('2026-08-01'), 999);
    }

    public function test_in_port_explorer_shows_revision_as_information_not_anomaly(): void
    {
        app(BunkerAnalysisService::class)->ingestDocument([
            $this->row(['position' => 'AMBON']),
            $this->row(['id' => '2', 'position' => 'AMBON', 'me_mfo' => '7000']),
        ], Carbon::parse('2026-08-01'), 14);
        $user = new \App\Models\User(['name' => 'Auditor', 'username' => 'auditor', 'role' => 'user']);
        $user->id = 1;
        $this->actingAs($user)->get(route('report.analysis.data', [
            'type' => 'port', 'vessel_id' => 'DAILYTEST',
        ]))->assertOk()->assertSeeText('versi terbaru yang digunakan pada analisis')->assertSee('data-report-revision="information"', false)->assertSeeText('_source_reports')->assertSeeText('Normal');
        $this->get(route('report.analysis.data', [
            'type' => 'port', 'vessel_id' => 'DAILYTEST', 'flagged_only' => 1,
        ]))->assertOk()->assertViewHas('records', fn ($records) => $records->total() === 0)->assertSeeText('Tidak ada laporan yang cocok dengan pencarian ini.');
    }
}
