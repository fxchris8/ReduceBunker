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
}
