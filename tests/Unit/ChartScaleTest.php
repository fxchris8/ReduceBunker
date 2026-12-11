<?php

namespace Tests\Unit;

use App\Services\ChartScale;
use PHPUnit\Framework\TestCase;

class ChartScaleTest extends TestCase
{
    public function test_ticks_are_round_numbers_that_cover_the_values(): void
    {
        $this->assertSame([26000.0, 28000.0, 30000.0, 32000.0, 34000.0], ChartScale::ticks(26056.58, 32229)['ticks']);
        $this->assertSame([70.0, 80.0, 90.0, 100.0, 110.0], ChartScale::ticks(73.89, 101.95)['ticks']);
        $this->assertSame([0.0, 250.0, 500.0, 750.0, 1000.0], ChartScale::ticks(0, 855.59)['ticks']);
        $this->assertSame([-40.0, -20.0, 0.0, 20.0, 40.0], ChartScale::ticks(-35.3, 36.8)['ticks']);
        $this->assertSame([2.0, 2.2, 2.4, 2.6], ChartScale::ticks(2.08, 2.5)['ticks']);
        $this->assertSame(['lo' => 70.0, 'hi' => 110.0], array_intersect_key(ChartScale::ticks(73.89, 101.95), ['lo' => 0, 'hi' => 0]));
    }

    public function test_equal_values_still_get_a_range_around_them(): void
    {
        $scale = ChartScale::ticks(5, 5);

        $this->assertLessThan(5, $scale['lo']);
        $this->assertGreaterThan(5, $scale['hi']);
    }

    public function test_share_is_the_percent_position_inside_the_range(): void
    {
        $this->assertEqualsWithDelta(77.8625, ChartScale::share(32229, 26000, 34000), 1e-9);
        $this->assertSame(0.0, ChartScale::share(26000, 26000, 34000));
        $this->assertSame(100.0, ChartScale::share(34000, 26000, 34000));
    }

    public function test_path_joins_points_and_breaks_at_gaps(): void
    {
        $this->assertSame('M0.0 1000.0 L500.0 500.0 M1000.0 0.0', ChartScale::path([[0, 100], [50, 50], null, [100, 0]]));
        $this->assertSame('', ChartScale::path([null, null]));
    }

    public function test_decimals_for_ticks_adapts_to_integer_and_tiny_ratio_scales(): void
    {
        $this->assertSame(0, ChartScale::decimalsForTicks([0.0, 20.0, 40.0, 60.0]));
        $this->assertSame(1, ChartScale::decimalsForTicks([0.2, 0.4, 0.6, 0.8]));
        $this->assertSame(2, ChartScale::decimalsForTicks([0.0, 0.25, 0.5, 0.75, 1.0]));
        $this->assertSame(4, ChartScale::decimalsForTicks([0.006, 0.0065, 0.007]));
        $this->assertSame(6, ChartScale::decimalsForTicks([0.000035, 0.00004, 0.000045, 0.00005]));
    }

    public function test_area_path_closes_upper_and_lower_runs_and_skips_gaps(): void
    {
        $path = ChartScale::areaPath(
            [[0, 20], [50, 10], null, [80, 30], [100, 25]],
            [[0, 40], [50, 30], null, [80, 50], [100, 45]]
        );

        $this->assertSame(
            'M0.0 200.0 L500.0 100.0 L500.0 300.0 L0.0 400.0 Z M800.0 300.0 L1000.0 250.0 L1000.0 450.0 L800.0 500.0 Z',
            $path
        );
        $this->assertSame('', ChartScale::areaPath([[0, 20]], [[0, 40]]));
    }

    public function test_date_ticks_returns_evenly_spaced_indices_including_endpoints(): void
    {
        $this->assertSame([], ChartScale::dateTicks([]));
        $this->assertSame([0, 1, 2], ChartScale::dateTicks(['2026-06-01', '2026-06-02', '2026-06-03'], 8));

        $dates = array_map(fn (int $d): string => sprintf('2026-06-%02d', $d), range(1, 30));
        $ticks = ChartScale::dateTicks($dates, 6);
        $this->assertCount(6, $ticks);
        $this->assertSame(0, $ticks[0]);
        $this->assertSame(29, $ticks[count($ticks) - 1]);
    }
}
