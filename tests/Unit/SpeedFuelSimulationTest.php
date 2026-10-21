<?php

namespace Tests\Unit;

use App\Services\SpeedFuelSimulation;
use PHPUnit\Framework\TestCase;

class SpeedFuelSimulationTest extends TestCase
{
    public function test_normal_point_comes_from_full_day_valid_reports(): void
    {
        $rows = $this->week();
        $rows[] = $this->row(15.0, ['hours' => 12, 'nm' => 180]);
        $rows[] = $this->row(15.0, ['fuel_ok' => false]);

        $normal = (new SpeedFuelSimulation)->simulate($rows, 10.0, [])['normal'];

        $this->assertSame([10.0, 5, 40.0, 0.0, 0.0, 1.0],
            [$normal['speed'], $normal['reports'], $normal['me_mfo'], $normal['me_hsd'], $normal['other_mfo'], $normal['other_hsd']]);
    }

    public function test_main_engine_fuel_scales_with_the_cube_of_speed_and_the_rest_stays(): void
    {
        $result = (new SpeedFuelSimulation)->simulate($this->week(), 12.0, []);

        $this->assertEqualsWithDelta(1.728, $result['factor'], 1e-9);
        $this->assertEqualsWithDelta(69.12, $result['per_hour']['mfo'], 1e-9);
        $this->assertEqualsWithDelta(1.0, $result['per_hour']['hsd'], 1e-9);
        $this->assertEqualsWithDelta(70.12 * 24, $result['per_24h']['total'], 1e-9);
        $this->assertEqualsWithDelta(70.12 / 12, $result['per_nm']['total'], 1e-9);
    }

    public function test_each_route_gets_hours_and_fuel_at_that_speed(): void
    {
        $routes = (new SpeedFuelSimulation)->simulate($this->week(), 12.0, ['A|B' => 300.0, 'C|D' => null])['routes'];

        $this->assertEqualsWithDelta(25.0, $routes['A|B']['hours'], 1e-9);
        $this->assertEqualsWithDelta(25 * 70.12, $routes['A|B']['total'], 1e-9);
        $this->assertNull($routes['C|D']);
    }

    public function test_speed_far_from_normal_is_flagged(): void
    {
        $sim = new SpeedFuelSimulation;

        $this->assertSame([true, false], [$sim->simulate($this->week(), 13.5, [])['far'], $sim->simulate($this->week(), 12.9, [])['far']]);
    }

    public function test_fewer_than_five_full_day_reports_gives_no_numbers(): void
    {
        $result = (new SpeedFuelSimulation)->simulate(array_slice($this->week(), 0, 3), 12.0, ['A|B' => 300.0]);

        $this->assertSame(['none', 3, null, null, []],
            [$result['status'], $result['steady_reports'], $result['normal'], $result['per_hour'], $result['routes']]);
    }

    /** Lima laporan berlayar penuh sah: M/E MFO 960 L dan A/E HSD 24 L per 24 jam. */
    private function week(): array
    {
        return array_map(fn ($speed) => $this->row($speed), [9.0, 10.0, 10.0, 10.0, 11.0]);
    }

    private function row(float $speed, array $changes = []): array
    {
        return array_replace(['in_period' => true, 'fuel_ok' => true, 'hours_ok' => true, 'distance_ok' => true,
            'speed_used' => $speed, 'hours' => 24, 'nm' => $speed * 24, 'fuel' => 984, 'fuel_mfo' => 960, 'fuel_hsd' => 24,
            'fuel_me_mfo' => 960, 'fuel_me_hsd' => 0], $changes);
    }
}
