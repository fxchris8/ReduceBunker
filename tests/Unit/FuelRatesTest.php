<?php

namespace Tests\Unit;

use App\Services\FuelRates;
use PHPUnit\Framework\TestCase;

class FuelRatesTest extends TestCase
{
    public function test_rates_divide_totals_not_average_ratios(): void
    {
        $rates = FuelRates::of([
            $this->row(['fuel' => 100, 'fuel_mfo' => 80, 'fuel_hsd' => 20, 'nm' => 10, 'hours' => 1]),
            $this->row(['fuel' => 1000, 'fuel_mfo' => 900, 'fuel_hsd' => 100, 'nm' => 200, 'hours' => 24]),
        ]);

        $this->assertEqualsWithDelta(1100 / 210, $rates['per_nm']['total'], 1e-9);
        $this->assertEqualsWithDelta(980 / 210, $rates['per_nm']['mfo'], 1e-9);
        $this->assertSame([1056.0, 550.0], [$rates['per_24h']['total'], $rates['per_day']['total']]);
        $this->assertSame(['valid' => 2, 'reports' => 2], $rates['coverage']);
    }

    public function test_invalid_numbers_are_left_out_per_rate(): void
    {
        $rates = FuelRates::of([
            $this->row(['fuel' => 100, 'nm' => 10]),
            $this->row(['fuel' => 5000, 'nm' => 10, 'fuel_ok' => false]),
            $this->row(['fuel' => 300, 'nm' => 999, 'distance_ok' => false]),
        ]);

        $this->assertSame([1, 2, 2], [$rates['per_nm']['reports'], $rates['per_24h']['reports'], $rates['per_day']['reports']]);
        $this->assertSame([10.0, 200.0, 200.0], [$rates['per_nm']['total'], $rates['per_24h']['total'], $rates['per_day']['total']]);
        $this->assertSame(['valid' => 1, 'reports' => 3], $rates['coverage']);
    }

    public function test_no_valid_report_gives_empty_rates_not_zero(): void
    {
        $rates = FuelRates::of([$this->row(['fuel_ok' => false])]);

        $this->assertSame([null, null, null, 0], [$rates['per_nm']['total'], $rates['per_24h']['total'],
            $rates['per_day']['total'], $rates['per_nm']['reports']]);
    }

    private function row(array $changes): array
    {
        return array_replace(['fuel' => 650, 'fuel_mfo' => 600, 'fuel_hsd' => 50, 'nm' => 240, 'hours' => 24,
            'fuel_ok' => true, 'hours_ok' => true, 'distance_ok' => true], $changes);
    }
}
