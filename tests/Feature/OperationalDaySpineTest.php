<?php

namespace Tests\Feature;

use App\Services\OperationalDaySpine;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class OperationalDaySpineTest extends TestCase
{
    use DatabaseTransactions, SeedsMaritimeFixture;

    public function test_measurements_are_not_initialized_then_added_twice(): void
    {
        $this->fixtureDaily(['vessel_id' => 'CST', 'report_date' => '2026-06-01',
            'session_type' => 'sea', 'total_rf' => 12, 'crane_duration' => 3]);
        $this->fixtureDaily(['vessel_id' => 'CST', 'report_date' => '2026-06-01',
            'session_type' => 'port', 'total_rf' => 12, 'crane_duration' => 2]);
        $spine = app(OperationalDaySpine::class)->build(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-01'), 'CST');

        $this->assertSame(12.0, $spine['rows'][0]['reefers']);
        $this->assertSame(5.0, $spine['rows'][0]['crane_hours']);
    }

    public function test_shared_boundary_day_does_not_invent_an_exclusive_trip_assignment(): void
    {
        $first = $this->fixtureVoyage(['vessel_id' => 'CST', 'departure_at' => '2026-06-01 08:00:00',
            'arrival_at' => '2026-06-03 08:00:00']);
        $second = $this->fixtureVoyage(['vessel_id' => 'CST', 'departure_at' => '2026-06-03 18:00:00',
            'arrival_at' => '2026-06-05 08:00:00']);
        $this->fixtureDaily(['vessel_id' => 'CST', 'report_date' => '2026-06-03']);
        $spine = app(OperationalDaySpine::class)->build(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-05'), 'CST');

        $this->assertNull($spine['rows'][0]['leg_id']);
        $this->assertSame('ambiguous_day_boundary', $spine['rows'][0]['leg_assignment']);
        $this->assertSame([$first, $second], array_column($spine['rows'][0]['leg_candidates'], 'id'));
        $this->assertSame(1, $spine['days_ambiguous']);
        $this->assertSame(0, $spine['days_without_leg']);
        $this->assertSame(0, $spine['legs_with_no_days']);
    }

    public function test_mixed_day_fuel_is_not_lost_from_sea_and_port_totals(): void
    {
        $this->fixtureDaily(['vessel_id' => 'CST', 'report_date' => '2026-06-01', 'session_type' => 'sea']);
        $this->fixtureDaily(['vessel_id' => 'CST', 'report_date' => '2026-06-01', 'session_type' => 'port']);
        $spine = app(OperationalDaySpine::class)->build(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-01'), 'CST');

        $this->assertSame('campuran', $spine['rows'][0]['state']);
        $this->assertSame(650.0, $spine['fuel']['at_sea_l']);
        $this->assertSame(650.0, $spine['fuel']['in_port_l']);
        $this->assertSame(1300.0, $spine['fuel']['mfo_l'] + $spine['fuel']['hsd_l']);
    }

    public function test_other_ships_reports_cannot_cover_a_trip_without_its_own_daily_data(): void
    {
        $id = $this->fixtureVoyage(['vessel_id' => 'CST']);
        $this->fixtureDaily(['vessel_id' => 'CSX', 'report_date' => '2026-01-02']);
        $spine = app(OperationalDaySpine::class)->build(Carbon::parse('2026-01-01'), Carbon::parse('2026-01-03'));

        $this->assertNotContains($id, array_column($spine['rows'], 'leg_id'));
        $this->assertGreaterThanOrEqual(1, $spine['legs_with_no_days']);
    }

    public function test_daily_flags_are_not_lost_after_the_first_two_hundred_reports(): void
    {
        $start = Carbon::parse('2025-01-01');
        for ($day = 0; $day < 205; $day++) {
            $this->fixtureDaily(['vessel_id' => 'CST', 'report_date' => $start->copy()->addDays($day)->toDateString(), 'steam_time' => 30]);
        }
        $scan = app(\App\Services\DailyAnomalyScan::class)->scan($start, $start->copy()->addDays(204), 'CST');

        $this->assertSame(205, $scan['total_findings']);
        $this->assertCount(205, $scan['findings']);
        $user = new \App\Models\User(['name' => 'Flag Test', 'username' => 'flag-test', 'role' => 'user']);
        $user->id = 2;
        $this->actingAs($user)->get('/report-analysis/data?type=sea&vessel_id=CST&start_date=2025-01-01&end_date=2025-07-24&flagged_only=1')
            ->assertOk()->assertViewHas('records', fn ($records) => $records->total() === 205);
    }
}
