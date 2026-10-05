<?php

namespace Tests\Feature;

use App\Services\BusinessInsights;
use App\Services\ManagementInsights;
use App\Services\MaritimeReportService;
use App\Services\VoyageValidity;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class AnalysisConsistencyTest extends TestCase
{
    use DatabaseTransactions, SeedsMaritimeFixture;

    public function test_unknown_requested_scope_never_silently_becomes_fleet_scope(): void
    {
        $user = new \App\Models\User(['name' => 'Scope Test', 'username' => 'scope-test', 'role' => 'admin']);
        $user->id = 1;
        $this->actingAs($user)->getJson('/report-analysis?scope=vessel&vessel_id=UNKNOWN')
            ->assertUnprocessable()->assertJsonValidationErrors('vessel_id');
        $this->getJson('/report-analysis?scope=route&route_key=UNKNOWN%7CMISSING')
            ->assertUnprocessable()->assertJsonValidationErrors('route_key');
    }

    public function test_ship_with_daily_reports_only_remains_a_valid_empty_leg_scope(): void
    {
        $this->fixtureDaily(['vessel_id' => 'CST', 'report_date' => '2026-06-01']);
        $analysis = app(MaritimeReportService::class)->analyze(['scope' => 'vessel', 'vessel_id' => 'CST',
            'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);

        $this->assertSame('CST', $analysis['vessel_id']);
        $this->assertSame(0, $analysis['summary']['voyages']);
        $this->assertNotEmpty($analysis['daily']);
    }

    public function test_completed_leg_cohort_and_speed_agree_across_every_summary(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 12:00', 'Asia/Jakarta'));
        try {
            $this->fixtureVessel('CST', 'CONSISTENCY FIXTURE');
            $base = ['vessel_id' => 'CST', 'distance_nm' => 240, 'at_sea_hours' => 24,
                'total_mfo' => 1000, 'total_hsd' => 500,
                'departure_at' => '2026-06-01 00:00:00', 'arrival_at' => '2026-06-03 00:00:00'];
            $this->fixtureVoyage($base);
            // Whole reported leg completed in June; departure is not clipped by a UI filter.
            $this->fixtureVoyage(array_replace($base, ['departure_at' => '2026-05-31 00:00:00',
                'arrival_at' => '2026-06-02 00:00:00']));
            $this->fixtureVoyage(array_replace($base, ['total_mfo' => 0, 'total_hsd' => 0]));
            $this->fixtureVoyage(array_replace($base, ['hsd_at_sea' => 12000, 'rob_hsd' => 12000,
                'total_hsd' => 12000, 'arrival_payload' => ['M/E HSD CONSUMPTION AT SEA' => '12000', 'ROB HSD' => '12000']]));
            $start = Carbon::parse('2026-06-01');
            $end = Carbon::parse('2026-06-30');
            $analysis = app(MaritimeReportService::class)->analyze(['scope' => 'vessel', 'vessel_id' => 'CST',
                'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);
            $business = app(BusinessInsights::class)->fleet($start, $end, 'CST');
            $management = app(ManagementInsights::class)->scope('CST', $start, $end);

            $this->assertSame(2, $analysis['summary']['voyages']);
            $this->assertSame(2, $business['headline']['voyages']);
            $this->assertSame(2, $management['headline']['legs']);
            $this->assertSame(10.0, $analysis['summary']['speed_knots']);
            $this->assertSame(10.0, $business['headline']['avg_speed_knots']);
            $this->assertSame(10.0, $management['headline']['avg_speed_knots']);
            $this->assertSame(6.25, $business['headline']['avg_l_per_nm']);
            $this->assertSame(6.25, $management['headline']['avg_l_per_nm']);
            $this->assertSame(6.25, $analysis['summary']['liters_per_nm']);
            $this->assertSame(2, $management['quality']['excluded']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_missing_and_negative_geometry_partition_php_and_sql_identically(): void
    {
        $ids = [];
        foreach ([['arrival_at' => null], ['departure_at' => null], ['departure_payload' => null],
            ['distance_nm' => -1], ['distance_nm' => 0], ['total_mfo' => 0, 'total_hsd' => 0],
            ['arrival_at' => '2026-01-01 07:00:00']] as $invalid) {
            $ids[] = $this->fixtureVoyage($invalid);
        }
        $rows = DB::table('voyages')->whereIn('id', $ids)->get();
        $validity = app(VoyageValidity::class);

        $this->assertSame([], $validity->filter($rows)->pluck('id')->all());
        $this->assertSame(0, $validity->apply(DB::table('voyages as v')->whereIn('v.id', $ids))->count());
        $this->assertSame(count($ids), array_sum(array_column($validity->reasons($rows), 'count')));
    }

    public function test_arrival_later_today_is_not_already_completed_in_any_summary_or_detail(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 12:00', 'Asia/Jakarta'));
        try {
            $this->fixtureVessel('CST', 'CONSISTENCY FIXTURE');
            $id = $this->fixtureVoyage(['vessel_id' => 'CST', 'departure_at' => '2026-07-13 18:00:00',
                'arrival_at' => '2026-07-15 18:00:00']);
            $start = Carbon::parse('2026-07-01');
            $end = Carbon::parse('2026-07-15')->endOfDay();
            $service = app(MaritimeReportService::class);
            $analysis = $service->analyze(['scope' => 'vessel', 'vessel_id' => 'CST',
                'start_date' => '2026-07-01', 'end_date' => '2026-07-15']);

            $this->assertSame(0, $analysis['summary']['voyages']);
            $this->assertSame(1, $analysis['quality']['future_arrival']);
            $this->assertSame(0, app(BusinessInsights::class)->fleet($start, $end, 'CST')['headline']['voyages']);
            $this->assertSame(0, app(ManagementInsights::class)->scope('CST', $start, $end)['headline']['legs']);
            $this->assertTrue($service->voyageDetail($id)['future_arrival']);
            $this->assertFalse($service->voyageDetail($id)['verified']);
            $this->assertNotContains($id, array_column($service->shipTimeline('CST', $start, $end)['segments'], 'voyage_id'));
        } finally {
            Carbon::setTestNow();
        }
    }
}
