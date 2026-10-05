<?php

namespace Tests\Feature;

use App\Services\VoyageReconciliation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class VoyageReconciliationTest extends TestCase
{
    use SeedsMaritimeFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearMaritimeFixtures();
        $this->seedVoyageFixtures();
    }

    protected function tearDown(): void
    {
        $this->clearMaritimeFixtures();
        parent::tearDown();
    }

    private function seedVoyageFixtures(): void
    {
        $this->fixtureVessel('FIX', 'FIXTURE RECONCILIATION');

        $this->fixtureVoyage([
            'source_key' => 'FIX-reconciled',
            'vessel_id' => 'FIX',
            'departure_port' => 'JAKARTA',
            'destination' => 'SURABAYA',
            'departure_at' => '2026-05-01 08:00:00',
            'arrival_at' => '2026-05-03 08:00:00',
        ]);
        foreach (['2026-05-01', '2026-05-02', '2026-05-03'] as $date) {
            $this->fixtureDaily([
                'report_date' => $date,
                'vessel_id' => 'FIX',
                'me_mfo' => $date === '2026-05-01' ? 1000 : 0,
                'me_hsd' => $date === '2026-05-01' ? 500 : 0,
            ]);
        }

        $this->fixtureVoyage([
            'source_key' => 'FIX-mismatch',
            'vessel_id' => 'FIX',
            'departure_port' => 'MAKASSAR',
            'destination' => 'TIMIKA',
            'departure_at' => '2026-06-01 08:00:00',
            'arrival_at' => '2026-06-03 08:00:00',
            'total_mfo' => 2000,
            'total_hsd' => 1000,
        ]);
        foreach (['2026-06-01', '2026-06-02', '2026-06-03'] as $date) {
            $this->fixtureDaily([
                'report_date' => $date,
                'vessel_id' => 'FIX',
                'me_mfo' => $date === '2026-06-01' ? 200 : 0,
                'me_hsd' => $date === '2026-06-01' ? 100 : 0,
            ]);
        }

        $this->fixtureVoyage([
            'source_key' => 'FIX-unreconciled',
            'vessel_id' => 'FIX',
            'departure_port' => 'AMBON',
            'destination' => 'TUAL',
            'departure_at' => '2026-07-01 08:00:00',
            'arrival_at' => '2026-07-03 08:00:00',
        ]);

        $this->fixtureVoyage([
            'source_key' => 'FIX-invalid-speed',
            'vessel_id' => 'FIX',
            'departure_port' => 'SORONG',
            'destination' => 'MANOKWARI',
            'departure_at' => '2026-08-01 08:00:00',
            'arrival_at' => '2026-08-01 14:00:00',
            'duration_hours' => 6,
            'distance_nm' => 300,
            'average_speed_knots' => 50,
        ]);
    }

    public function test_for_voyage_returns_expected_structure(): void
    {
        $voyage = DB::table('voyages')->where('source_key', 'FIX-reconciled')->first();
        $this->assertNotNull($voyage);

        $result = app(VoyageReconciliation::class)->forVoyage((int) $voyage->id);

        $this->assertNotNull($result);
        $this->assertSame(['voyage_id', 'vessel_id', 'route', 'departure_at', 'arrival_at', 'reported', 'daily', 'coverage', 'gap_days', 'verdict'], array_keys($result));
        $this->assertSame(['me', 'ae', 'other', 'mfo', 'hsd'], array_keys($result['reported']));
        $this->assertSame(['rows', 'days', 'mfo', 'hsd', 'me', 'ae', 'other'], array_keys($result['daily']));
        $this->assertContains($result['coverage'], ['none', 'partial', 'full']);
        $this->assertContains($result['verdict'], ['selaras', 'perlu ditinjau', 'data harian tidak lengkap', 'tak dapat dibandingkan']);
        $this->assertSame((int) $voyage->id, $result['voyage_id']);
    }

    public function test_for_voyage_returns_null_when_missing(): void
    {
        $this->assertNull(app(VoyageReconciliation::class)->forVoyage(999999999));
    }

    public function test_fleet_summary_counts_consistent(): void
    {
        $voyage = DB::table('voyages')->where('source_key', 'FIX-reconciled')->first();
        $this->assertNotNull($voyage);

        $arrival = Carbon::parse($voyage->arrival_at);
        $summary = app(VoyageReconciliation::class)->fleetSummary($arrival->copy()->subMonth(), $arrival->copy()->addMonth());

        $this->assertSame(
            ['compared', 'selaras', 'ditinjau', 'tanpa_data', 'tidak_dinilai',
                'data_tidak_lengkap', 'examples', 'limit_applied', 'note'],
            array_keys($summary)
        );
        $this->assertSame($summary['compared'],
            $summary['selaras'] + $summary['ditinjau'] + $summary['tanpa_data']
            + $summary['tidak_dinilai'] + $summary['data_tidak_lengkap']);
        $this->assertLessThanOrEqual(3, count($summary['examples']));
        $this->assertStringContainsString('Laporan harian bisa melintasi batas voyage', $summary['note']);
        $this->assertStringContainsString('voyage terbaru', $summary['note']);
    }

    public function test_partial_coverage_is_never_called_aligned(): void
    {
        // Voyage 3 hari, laporan harian hanya 1 hari. Menjawab "selaras" di
        // atas data separuh akan terlalu optimistis.
        $partial = DB::table('voyages')->where('source_key', 'FIX-reconciled')->first();
        DB::table('vessel_consumption_daily')->where('vessel_id', 'FIX')->delete();
        DB::table('vessel_consumption_daily')->insert([
            'report_date' => '2026-05-10', 'vessel_id' => 'FIX', 'session_type' => 'sea',
            'me_mfo' => 1000, 'me_hsd' => 0, 'ae_mfo' => 0, 'ae_hsd' => 0,
            'boiler_mfo' => 0, 'boiler_hsd' => 0, 'genset_consum_hsd' => 0,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('voyages')->where('id', $partial->id)->update([
            'departure_at' => '2026-05-08 00:00:00', 'arrival_at' => '2026-05-11 00:00:00',
            'total_mfo' => 1000, 'total_hsd' => 0,
        ]);

        $result = app(VoyageReconciliation::class)->forVoyage((int) $partial->id);

        $this->assertSame('partial', $result['coverage']);
        $this->assertSame('data harian tidak lengkap', $result['verdict']);
        $this->assertNotSame('selaras', $result['verdict']);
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
        $bad = DB::table('voyages')->where('source_key', 'FIX-invalid-speed')->first();
        $this->assertNotNull($bad);
        $summary = app(VoyageReconciliation::class)->fleetSummary(
            Carbon::parse('2025-01-01'), Carbon::parse('2026-12-31'));
        $this->assertArrayHasKey('tidak_dinilai', $summary);
        $this->assertGreaterThan(0, $summary['tidak_dinilai']);
        $this->assertSame($summary['compared'],
            $summary['selaras'] + $summary['ditinjau'] + $summary['tanpa_data']
            + $summary['tidak_dinilai'] + $summary['data_tidak_lengkap']);
        foreach ($summary['examples'] as $example) {
            $this->assertNotSame($bad->id, $example['id']);
        }
    }

    public function test_fleet_reconciliation_reads_reports_in_one_batch_not_per_trip(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $summary = app(VoyageReconciliation::class)->fleetSummary(
                Carbon::parse('2026-05-01'), Carbon::parse('2026-07-31'), 200, 'FIX');
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }

        $this->assertSame(3, $summary['compared']);
        $this->assertSame(1, $summary['selaras']);
        $this->assertSame(1, $summary['ditinjau']);
        $this->assertSame(1, $summary['tanpa_data']);
        $this->assertLessThanOrEqual(2, count($queries));
    }
}
