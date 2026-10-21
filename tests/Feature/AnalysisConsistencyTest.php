<?php

namespace Tests\Feature;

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

    public function test_ship_with_daily_reports_only_remains_a_valid_empty_leg_scope(): void
    {
        $this->fixtureDaily(['vessel_id' => 'CST', 'report_date' => '2026-06-01']);
        $analysis = app(MaritimeReportService::class)->analyze(['scope' => 'vessel', 'vessel_id' => 'CST',
            'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);

        $this->assertSame('CST', $analysis['vessel_id']);
        $this->assertSame([], $analysis['anomalies']);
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

            $this->assertSame(1, $analysis['quality']['future_arrival']);
            $this->assertSame(0, app(ManagementInsights::class)->scope('CST', $start, $end)['quality']['used']);
            $this->assertTrue($service->voyageDetail($id)['future_arrival']);
            $this->assertFalse($service->voyageDetail($id)['verified']);
        } finally {
            Carbon::setTestNow();
        }
    }
}
