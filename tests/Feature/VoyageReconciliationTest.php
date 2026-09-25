<?php

namespace Tests\Feature;

use App\Services\VoyageReconciliation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VoyageReconciliationTest extends TestCase
{
    public function test_for_voyage_returns_expected_structure(): void
    {
        $voyage = DB::table('voyages')->where('id', 20)->whereNotNull('departure_payload')->first()
            ?? DB::table('voyages')->whereNotNull('departure_payload')->whereNotNull('departure_at')->first();
        $this->assertNotNull($voyage);

        $result = app(VoyageReconciliation::class)->forVoyage((int) $voyage->id);

        $this->assertNotNull($result);
        $this->assertSame(['voyage_id', 'vessel_id', 'route', 'departure_at', 'arrival_at', 'reported', 'daily', 'coverage', 'gap_days', 'verdict'], array_keys($result));
        $this->assertSame(['me', 'ae', 'other', 'mfo', 'hsd'], array_keys($result['reported']));
        $this->assertSame(['rows', 'days', 'mfo', 'hsd', 'me', 'ae', 'other'], array_keys($result['daily']));
        $this->assertContains($result['coverage'], ['none', 'partial', 'full']);
        $this->assertContains($result['verdict'], ['selaras', 'perlu ditinjau', 'tak dapat dibandingkan']);
        $this->assertSame((int) $voyage->id, $result['voyage_id']);
    }

    public function test_for_voyage_returns_null_when_missing(): void
    {
        $this->assertNull(app(VoyageReconciliation::class)->forVoyage(999999999));
    }

    public function test_fleet_summary_counts_consistent(): void
    {
        $voyage = DB::table('voyages')->where('id', 20)->first()
            ?? DB::table('voyages')->whereNotNull('departure_payload')->first();
        $this->assertNotNull($voyage);

        $arrival = Carbon::parse($voyage->arrival_at);
        $summary = app(VoyageReconciliation::class)->fleetSummary($arrival->copy()->subMonth(), $arrival->copy()->addMonth());

        $this->assertSame(['compared', 'selaras', 'ditinjau', 'tanpa_data', 'tidak_dinilai', 'examples', 'note'], array_keys($summary));
        $this->assertSame($summary['compared'], $summary['selaras'] + $summary['ditinjau'] + $summary['tanpa_data'] + $summary['tidak_dinilai']);
        $this->assertLessThanOrEqual(3, count($summary['examples']));
        $this->assertStringContainsString('laporan harian bisa melintasi batas voyage', $summary['note']);
    }

    public function test_examples_report_percent_not_fraction(): void
    {
        $summary = app(VoyageReconciliation::class)->fleetSummary(
            Carbon::parse('2025-01-01'), Carbon::parse('2026-09-24'));
        $this->assertNotEmpty($summary['examples']);
        foreach ($summary['examples'] as $example) {
            $this->assertGreaterThanOrEqual(30.0, $example['selisih_pct']);
        }
    }

    public function test_fleet_summary_skips_unrealistic_speed_voyages(): void
    {
        $bad = DB::table('voyages')->whereNotNull('departure_payload')->where('distance_nm', '>', 0)
            ->whereColumn('arrival_at', '>', 'departure_at')->get()
            ->first(function ($row) {
                $hours = (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600;
                $speed = $hours > 0 ? (float) $row->distance_nm / $hours : 0;

                return $speed < 1 || $speed > 25;
            });
        $this->assertNotNull($bad);
        $summary = app(VoyageReconciliation::class)->fleetSummary(
            Carbon::parse('2025-01-01'), Carbon::parse('2026-12-31'));
        $this->assertArrayHasKey('tidak_dinilai', $summary);
        $this->assertGreaterThan(0, $summary['tidak_dinilai']);
        $this->assertSame($summary['compared'],
            $summary['selaras'] + $summary['ditinjau'] + $summary['tanpa_data'] + $summary['tidak_dinilai']);
        foreach ($summary['examples'] as $example) {
            $this->assertNotSame($bad->id, $example['id']);
        }
    }
}
