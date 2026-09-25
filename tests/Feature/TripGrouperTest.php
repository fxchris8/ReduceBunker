<?php

namespace Tests\Feature;

use App\Services\TripGrouper;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TripGrouperTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->clearFixtures();
    }

    protected function tearDown(): void
    {
        $this->clearFixtures();
        parent::tearDown();
    }

    private function clearFixtures(): void
    {
        DB::table('voyages')->whereIn('vessel_id', ['TST', 'AAA', 'BBB'])->delete();
        DB::table('trips')->whereIn('vessel_id', ['TST', 'AAA', 'BBB'])->delete();
    }

    public function test_consecutive_legs_are_grouped_into_one_trip(): void
    {
        $this->voyage('TST', 'JAKARTA', 'SURABAYA', '2026-09-01 08:00', '2026-09-02 20:00', 300);
        $this->voyage('TST', 'SURABAYA', 'BALIKPAPAN', '2026-09-03 06:00', '2026-09-05 10:00', 500);
        $this->voyage('TST', 'BALIKPAPAN', 'MAKASSAR', '2026-09-06 02:00', '2026-09-08 12:00', 700);

        $stats = app(TripGrouper::class)->rebuild();

        $this->assertSame(3, DB::table('voyages')->where('vessel_id', 'TST')->count());
        $this->assertGreaterThanOrEqual(3, $stats['legs']);
        $trip = DB::table('trips')->where('vessel_id', 'TST')->first();
        $this->assertNotNull($trip);
        $this->assertSame(3, $trip->leg_count);
        $this->assertSame('JAKARTA → SURABAYA → BALIKPAPAN → MAKASSAR', $trip->route_chain);
        $this->assertSame(1500.0, (float) $trip->total_nm);
        $this->assertSame(3, DB::table('voyages')->where('vessel_id', 'TST')->whereNotNull('trip_id')->count());
    }

    public function test_long_port_gap_starts_a_new_trip(): void
    {
        $this->voyage('TST', 'JAKARTA', 'SURABAYA', '2026-09-01 08:00', '2026-09-02 20:00', 300);
        // 10 hari di Surabaya, bukan sambungan rute
        $this->voyage('TST', 'SURABAYA', 'BALIKPAPAN', '2026-09-12 06:00', '2026-09-14 10:00', 500);

        app(TripGrouper::class)->rebuild();

        $this->assertSame(2, DB::table('trips')->where('vessel_id', 'TST')->count());
    }

    public function test_different_vessels_never_share_a_trip(): void
    {
        $this->voyage('TST', 'JAKARTA', 'SURABAYA', '2026-09-01 08:00', '2026-09-02 20:00', 300);
        $this->voyage('TST', 'SURABAYA', 'BALIKPAPAN', '2026-09-03 06:00', '2026-09-05 10:00', 500);
        $this->voyage('BBB', 'SURABAYA', 'BALIKPAPAN', '2026-09-03 06:00', '2026-09-05 10:00', 500);

        app(TripGrouper::class)->rebuild();

        $this->assertSame(1, DB::table('trips')->where('vessel_id', 'TST')->count(),
            'Kapal berbeda tidak boleh ikut satu trip');
        $this->assertSame(1, DB::table('trips')->where('vessel_id', 'BBB')->count());
    }

    public function test_rebuild_is_idempotent(): void
    {
        $this->voyage('TST', 'JAKARTA', 'SURABAYA', '2026-09-01 08:00', '2026-09-02 20:00', 300);
        $this->voyage('TST', 'SURABAYA', 'BALIKPAPAN', '2026-09-03 06:00', '2026-09-05 10:00', 500);

        app(TripGrouper::class)->rebuild();
        app(TripGrouper::class)->rebuild();

        // rebuild() bekerja pada seluruh tabel, jadi yang dihitung hanya trip
        // kapal fixture — baris kapal lain milik test lain tidak boleh dihitung.
        $this->assertSame(1, DB::table('trips')->where('vessel_id', 'TST')->count());
        $this->assertSame(2, DB::table('voyages')->where('vessel_id', 'TST')->whereNotNull('trip_id')->count());
    }

    private function voyage(string $vessel, string $from, string $to, string $departed, string $arrived, float $nm): void
    {
        DB::table('voyages')->insert([
            'source_key' => $vessel.'-'.$from.'-'.$to.'-'.$arrived,
            'vessel_id' => $vessel,
            'departure_port' => $from,
            'destination' => $to,
            'departure_at' => $departed,
            'arrival_at' => $arrived,
            'duration_hours' => 36,
            'distance_nm' => $nm,
            'total_mfo' => 1000,
            'total_hsd' => 500,
            'source' => 'api',
            'arrival_payload' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
