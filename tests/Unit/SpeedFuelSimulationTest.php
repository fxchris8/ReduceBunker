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

    public function test_normal_point_leaves_out_days_the_engine_ran_on_the_other_fuel(): void
    {
        $rows = [...$this->week(), $this->row(10.0, ['fuel_me_mfo' => 0, 'fuel_me_hsd' => 960, 'fuel_mfo' => 0, 'fuel_hsd' => 984, 'me_switched' => true])];

        $normal = (new SpeedFuelSimulation)->normal($rows);

        $this->assertSame([5, 40.0, 0.0], [$normal['reports'], $normal['me_mfo'], $normal['me_hsd']]);
    }

    public function test_normal_point_leaves_out_reports_whose_hsd_is_not_valid(): void
    {
        $normal = (new SpeedFuelSimulation)->normal([...$this->week(), $this->row(10.0, ['fuel_hsd' => 24011, 'hsd_ok' => false])]);

        $this->assertSame([5, 1.0], [$normal['reports'], $normal['other_hsd']]);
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

    public function test_each_route_also_gets_its_hours_and_fuel_at_the_normal_speed(): void
    {
        $routes = (new SpeedFuelSimulation)->simulate($this->week(), 12.0, ['A|B' => 300.0])['routes'];

        // Normal 10 knot: 300 NM dalam 30 jam; M/E MFO 40 L/jam, HSD lain 1 L/jam. Pembanding selisih per pelayaran.
        $this->assertEqualsWithDelta([30.0, 1200.0, 30.0], [$routes['A|B']['normal']['hours'], $routes['A|B']['normal']['mfo'], $routes['A|B']['normal']['hsd']], 1e-9);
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
    public function test_at_matches_simulate_and_gives_per_1000_nm(): void
    {
        $sim = new SpeedFuelSimulation;
        $at = $sim->at($sim->normal($this->week()), 12.0);

        $this->assertEquals($sim->simulate($this->week(), 12.0, [])['per_hour'], $at['per_hour']);
        // Normal: M/E MFO 40 L/jam, HSD lain 1 L/jam. Pada 12 knot M/E 69,12 L/jam.
        $this->assertEqualsWithDelta(69.12 * 1000 / 12, $at['per_1000nm']['mfo'], 1e-9);
        $this->assertEqualsWithDelta(1000 / 12, $at['per_1000nm']['hsd'], 1e-9);
        $this->assertEqualsWithDelta(1000 / 12, $at['per_1000nm']['hours'], 1e-9);
        $this->assertEqualsWithDelta(69.12 / 12, $at['me_per_nm']['mfo'], 1e-9);
    }

    public function test_curve_stays_inside_1_to_25_knots_and_includes_the_normal_speed(): void
    {
        $sim = new SpeedFuelSimulation;
        $curve = fn (float $speed) => array_column($sim->curve(['speed' => $speed, 'reports' => 5, 'me_mfo' => 40.0, 'me_hsd' => 0.0,
            'other_mfo' => 0.0, 'other_hsd' => 1.0]), 'speed');

        $this->assertSame([1.0, 1.5, 2.0, 2.5, 3.0, 3.5, 4.0, 4.5, 5.0], $curve(2.0));
        $this->assertSame([21.0, 21.5, 22.0, 22.5, 23.0, 23.5, 24.0, 24.5, 25.0], $curve(24.0));
        $odd = $curve(13.68);
        $this->assertSame([11.0, 16.5], [$odd[0], end($odd)]);
        $this->assertContains(13.68, $odd);
        // Kecepatan yang diketik ikut digambar bila masih di dalam rentang grafik.
        $normal = ['speed' => 10.0, 'reports' => 5, 'me_mfo' => 40.0, 'me_hsd' => 0.0, 'other_mfo' => 0.0, 'other_hsd' => 1.0];
        $this->assertContains(12.3, array_column($sim->curve($normal, 12.3), 'speed'));
        $this->assertNotContains(18.0, array_column($sim->curve($normal, 18.0), 'speed'));
    }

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
