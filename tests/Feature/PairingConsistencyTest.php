<?php

namespace Tests\Feature;

use App\Services\IntervalVoyageMatcher;
use App\Services\SummaryReportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PairingConsistencyTest extends TestCase
{
    use DatabaseTransactions;

    private function departure(array $changes = []): array
    {
        return array_replace([
            'vesselid' => 'PAIRTEST', 'DESTINATION' => 'TUAL',
            'FULL AWAY' => '01-08-2026 08:00', 'VOYAGE' => '17/2026',
            'M/E MFO CONSUMPTION AT MANEUVERING' => '100',
        ], $changes);
    }

    private function arrival(array $changes = []): array
    {
        return array_replace([
            'vesselid' => 'PAIRTEST', 'DEPARTURE PORT' => 'AMBON', 'DESTINATION' => 'TUAL',
            'ARRIVAL DATE' => '02-08-2026 08:00', 'TOTAL STEAM. DIST.' => '240',
            'DURATION AT SEA (HOURS)' => '24', 'M/E MFO CONSUMPTION AT SEA' => '1000',
        ], $changes);
    }

    private function voyage(): object
    {
        return DB::table('voyages')->where('vessel_id', 'PAIRTEST')->orderBy('arrival_at')->first();
    }

    public function test_late_departure_recalculates_existing_arrival_without_resyncing_it(): void
    {
        $summary = app(SummaryReportService::class);
        $summary->ingestDocument([$this->arrival()], 13);
        $this->assertNull($this->voyage()->departure_at);

        $summary->ingestDocument([$this->departure()], 12);
        $voyage = $this->voyage();
        $this->assertSame('2026-08-01 08:00:00', $voyage->departure_at);
        $this->assertNotNull($voyage->departure_payload);
        $this->assertEqualsWithDelta(10, (float) $voyage->average_speed_knots, 0.01);
        $this->assertEqualsWithDelta(1100, (float) $voyage->total_mfo, 0.01);
    }

    public function test_departure_revision_updates_fuel_payload_and_voyage_number(): void
    {
        $summary = app(SummaryReportService::class);
        $summary->ingestDocument([$this->departure()], 12);
        $summary->ingestDocument([$this->arrival()], 13);
        $summary->ingestDocument([$this->departure([
            'VOYAGE' => '18/2026', 'M/E MFO CONSUMPTION AT MANEUVERING' => '250',
        ])], 12);

        $voyage = $this->voyage();
        $this->assertEqualsWithDelta(1250, (float) $voyage->total_mfo, 0.01);
        $this->assertSame('18/2026', $voyage->voyage_no);
        $this->assertSame('250', json_decode($voyage->departure_payload, true)['M/E MFO CONSUMPTION AT MANEUVERING']);
    }

    public function test_separate_arrival_batches_cannot_reuse_the_same_departure(): void
    {
        $summary = app(SummaryReportService::class);
        $summary->ingestDocument([$this->departure()], 12);
        $summary->ingestDocument([$this->arrival()], 13);
        $summary->ingestDocument([$this->arrival(['ARRIVAL DATE' => '02-08-2026 12:00'])], 13);

        $voyages = DB::table('voyages')->where('vessel_id', 'PAIRTEST')->orderBy('arrival_at')->get();
        $this->assertNotNull($voyages[0]->departure_payload);
        $this->assertNull($voyages[1]->departure_at);
        $this->assertNull($voyages[1]->departure_payload);
        $this->assertSame(IntervalVoyageMatcher::DUPLICATE_ARRIVAL, $voyages[1]->pairing_status);
        $this->assertEqualsWithDelta(1000, (float) $voyages[1]->total_mfo, 0.01);
    }

    public function test_rebuild_uses_new_assignment_and_is_idempotent(): void
    {
        $summary = app(SummaryReportService::class);
        $summary->ingestDocument([$this->departure()], 12);
        $summary->ingestDocument([$this->arrival()], 13);
        DB::table('voyages')->where('vessel_id', 'PAIRTEST')->update([
            'departure_at' => null, 'departure_payload' => null, 'average_speed_knots' => null,
            'total_mfo' => 1000, 'mfo_at_manoeuvring' => 0,
        ]);

        $this->artisan('bunker:rebuild-pairing')->assertSuccessful();
        $voyage = $this->voyage();
        $this->assertNotNull($voyage->departure_payload);
        $this->assertEqualsWithDelta(10, (float) $voyage->average_speed_knots, 0.01);
        $this->assertEqualsWithDelta(1100, (float) $voyage->total_mfo, 0.01);
        $this->assertEqualsWithDelta(100, (float) $voyage->mfo_at_manoeuvring, 0.01);

        $this->artisan('bunker:rebuild-pairing')->assertSuccessful();
        $this->assertEqualsWithDelta(1100, (float) $this->voyage()->total_mfo, 0.01);
    }

    public function test_all_engine_components_match_total_fuel_after_rebuild(): void
    {
        $summary = app(SummaryReportService::class);
        $summary->ingestDocument([$this->departure([
            'A/E MFO CONSUMPTION AT MANEUVERING' => 20,
            'BOILER MFO CONSUMPTION AT MANEUVERING' => 30,
            'M/E HSD CONSUMPTION AT MANEUVERING' => 40,
            'A/E HSD CONSUMPTION AT MANEUVERING' => 50,
            'BOILER HSD CONSUMPTION AT MANEUVERING' => 60,
        ])], 12);
        $summary->ingestDocument([$this->arrival([
            'M/E MFO CONSUMPTION AT MANEUVERING' => 10,
            'A/E MFO CONSUMPTION AT SEA' => 100,
            'A/E MFO CONSUMPTION AT MANEUVERING' => 20,
            'BOILER MFO CONSUMPTION AT SEA' => 200,
            'BOILER MFO CONSUMPTION AT MANEUVERING' => 30,
            'M/E HSD CONSUMPTION AT SEA' => 300,
            'M/E HSD CONSUMPTION AT MANEUVERING' => 40,
            'A/E HSD CONSUMPTION AT SEA' => 400,
            'A/E HSD CONSUMPTION AT MANEUVERING' => 50,
            'BOILER HSD CONSUMPTION AT SEA' => 500,
            'BOILER HSD CONSUMPTION AT MANEUVERING' => 60,
        ])], 13);

        $summary->rebuildPairings(['PAIRTEST']);
        $voyage = $this->voyage();
        $this->assertEqualsWithDelta(1510, (float) $voyage->total_mfo, 0.01);
        $this->assertEqualsWithDelta(1500, (float) $voyage->total_hsd, 0.01);
        $components = 0;
        foreach (['mfo', 'hsd', 'ae_mfo', 'ae_hsd', 'boiler_mfo', 'boiler_hsd'] as $engine) {
            $components += (float) $voyage->{$engine.'_at_sea'} + (float) $voyage->{$engine.'_at_manoeuvring'};
        }
        $this->assertEqualsWithDelta((float) $voyage->total_mfo + (float) $voyage->total_hsd, $components, 0.01);
        $this->assertSame(0, $summary->rebuildPairings(['PAIRTEST'])['updated']);
    }

    public function test_departure_without_key_fields_is_counted_as_skipped(): void
    {
        $result = app(SummaryReportService::class)->ingestDocument([
            $this->departure(['DESTINATION' => '']), $this->departure(),
        ], 12);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame($result['fetched'], $result['new'] + $result['updated'] + $result['unchanged'] + $result['skipped']);
    }
}
