<?php

namespace Tests\Feature;

use App\Services\BusinessInsights;
use Carbon\Carbon;
use Tests\TestCase;

class BusinessInsightsTest extends TestCase
{
    private function insights(): BusinessInsights
    {
        return app(BusinessInsights::class);
    }

    public function test_returns_all_business_sections(): void
    {
        $result = $this->insights()->fleet(
            Carbon::parse('2025-09-25'), Carbon::parse('2026-09-24'));

        foreach (['headline', 'routes', 'vessel_routes', 'ports', 'fuel_split', 'efficiency', 'time_split', 'trend'] as $section) {
            $this->assertArrayHasKey($section, $result, "Bagian {$section} wajib ada");
        }
    }

    public function test_headline_contains_decision_numbers(): void
    {
        $headline = $this->insights()->fleet(
            Carbon::parse('2025-09-25'), Carbon::parse('2026-09-24'))['headline'];

        foreach (['voyages', 'total_nm', 'total_fuel_l', 'avg_l_per_nm', 'avg_speed_knots'] as $key) {
            $this->assertArrayHasKey($key, $headline);
        }
        $this->assertGreaterThan(0, $headline['voyages']);
    }

    public function test_routes_expose_average_hours_speed_and_fuel(): void
    {
        $routes = $this->insights()->fleet(
            Carbon::parse('2025-09-25'), Carbon::parse('2026-09-24'))['routes'];

        $this->assertNotEmpty($routes);
        $this->assertArrayHasKey('origin', $routes[0]);
        $this->assertArrayHasKey('destination', $routes[0]);
        $this->assertArrayHasKey('voyages', $routes[0]);
        $this->assertArrayHasKey('avg_hours', $routes[0]);
        $this->assertArrayHasKey('avg_speed_knots', $routes[0]);
        $this->assertArrayHasKey('avg_l_per_nm', $routes[0]);
    }

    public function test_ports_expose_average_stay_in_hours_and_days(): void
    {
        $ports = $this->insights()->fleet(
            Carbon::parse('2025-09-25'), Carbon::parse('2026-09-24'))['ports'];

        $this->assertNotEmpty($ports);
        $this->assertArrayHasKey('port', $ports[0]);
        $this->assertArrayHasKey('calls', $ports[0]);
        $this->assertArrayHasKey('avg_hours', $ports[0]);
        $this->assertArrayHasKey('avg_days', $ports[0]);
        $this->assertGreaterThan(0, $ports[0]['avg_hours']);
    }

    public function test_fuel_split_separates_at_sea_and_in_port(): void
    {
        $split = $this->insights()->fleet(
            Carbon::parse('2025-09-25'), Carbon::parse('2026-09-24'))['fuel_split'];

        $this->assertArrayHasKey('at_sea', $split);
        $this->assertArrayHasKey('in_port', $split);
        $this->assertArrayHasKey('mfo', $split['at_sea']);
        $this->assertArrayHasKey('hsd', $split['at_sea']);
    }

    public function test_efficiency_lists_vessels_against_fleet_average(): void
    {
        $efficiency = $this->insights()->fleet(
            Carbon::parse('2025-09-25'), Carbon::parse('2026-09-24'))['efficiency'];

        $this->assertNotEmpty($efficiency);
        $this->assertArrayHasKey('vessel_id', $efficiency[0]);
        $this->assertArrayHasKey('l_per_nm', $efficiency[0]);
        $this->assertArrayHasKey('vs_fleet_pct', $efficiency[0]);
    }

    public function test_empty_period_returns_zeroes_not_crash(): void
    {
        $result = $this->insights()->fleet(
            Carbon::parse('2000-01-01'), Carbon::parse('2000-01-31'));

        $this->assertSame(0, $result['headline']['voyages']);
        $this->assertSame([], $result['routes']);
        $this->assertSame([], $result['ports']);
    }
}
