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

    public function test_a_report_whose_hsd_alone_is_not_valid_stays_in_mfo_but_not_in_hsd(): void
    {
        $rates = FuelRates::of([$this->row([]), $this->row(['fuel_hsd' => 24011, 'fuel' => 24611, 'hsd_ok' => false])]);

        $this->assertSame([50.0, 1, 50.0], [$rates['per_day']['hsd'], $rates['per_day']['reports'], $rates['total']['hsd_l']]);
        $this->assertSame([600.0, 2], [$rates['per_24h']['mfo'], $rates['per_24h']['reports']]);
    }

    public function test_main_engine_mfo_per_nm_uses_only_me_mfo_over_valid_distance(): void
    {
        $rates = FuelRates::of([
            $this->row(['fuel_me_mfo' => 500, 'nm' => 240]),
            $this->row(['fuel_me_mfo' => 700, 'nm' => 260]),
            // Jarak tidak sah: tidak ikut, walau BBM-nya sah.
            $this->row(['fuel_me_mfo' => 9000, 'nm' => 10, 'distance_ok' => false]),
        ]);

        $this->assertEqualsWithDelta(2.4, $rates['per_nm']['me_mfo'], 1e-9);
        // Tidak ada hari mesin utama memakai HSD, jadi M/E HSD per NM kosong, bukan 0.
        $this->assertSame([1200.0, 0.0, null], [$rates['per_nm']['me_mfo_l'], $rates['per_nm']['me_hsd_l'], $rates['per_nm']['me_hsd']]);
        $this->assertSame([1200.0, 100.0], [$rates['per_nm']['mfo_l'], $rates['per_nm']['hsd_l']]);
        $this->assertSame('mfo', FuelRates::meFuel($rates));
    }

    public function test_main_engine_per_nm_leaves_out_days_the_engine_ran_mainly_on_the_other_fuel(): void
    {
        $rates = FuelRates::of([
            $this->row(['fuel_me_mfo' => 1000, 'nm' => 100]),
            $this->row(['fuel_me_mfo' => 900, 'fuel_me_hsd' => 100, 'nm' => 100]),
            // Mesin utama berganti ke HSD: jaraknya tidak ikut MFO per NM, supaya bulan itu tidak tampak hemat palsu.
            $this->row(['fuel_me_mfo' => 0, 'fuel_me_hsd' => 950, 'nm' => 100]),
        ]);

        $this->assertEqualsWithDelta(1900 / 200, $rates['per_nm']['me_mfo'], 1e-9);
        $this->assertSame([1900.0, 200.0, 2], [$rates['per_nm']['me_mfo_l'], $rates['per_nm']['me_mfo_nm'], $rates['per_nm']['me_mfo_reports']]);
        $this->assertEqualsWithDelta(9.5, $rates['per_nm']['me_hsd'], 1e-9);
        $this->assertSame([300.0, 3], [$rates['per_nm']['nm'], $rates['per_nm']['reports']]);
        $this->assertSame('mfo', FuelRates::meFuel($rates));
    }

    public function test_combine_divides_main_engine_fuel_by_the_distance_of_its_own_days(): void
    {
        $vessel = FuelRates::of([$this->row(['fuel_me_mfo' => 1000, 'nm' => 400]), $this->row(['fuel_me_mfo' => 0, 'fuel_me_hsd' => 500, 'nm' => 100])]);

        $this->assertEqualsWithDelta(2.5, FuelRates::combine([$vessel])['me_nm'], 1e-9);
    }

    public function test_days_the_engine_ran_on_the_other_fuel_stay_in_totals_but_not_in_daily_rates(): void
    {
        $rows = FuelRates::markSwitched([
            $this->row(['fuel_me_mfo' => 500, 'fuel_mfo' => 600, 'fuel_hsd' => 50]),
            $this->row(['fuel_me_mfo' => 520, 'fuel_mfo' => 620, 'fuel_hsd' => 50]),
            // Sehari mesin utama memakai HSD: MFO turun dan HSD naik karena ganti BBM, bukan karena lebih hemat atau boros.
            $this->row(['fuel_me_mfo' => 0, 'fuel_me_hsd' => 480, 'fuel_mfo' => 100, 'fuel_hsd' => 530]),
        ]);
        $rates = FuelRates::of($rows);

        $this->assertSame([false, false, true], array_column($rows, 'me_switched'));
        $this->assertEqualsWithDelta(610.0, $rates['per_24h']['mfo'], 1e-9);
        $this->assertEqualsWithDelta(50.0, $rates['per_day']['hsd'], 1e-9);
        $this->assertSame([1320.0, 630.0, 3, 1], [$rates['total']['mfo_l'], $rates['total']['hsd_l'], $rates['total']['reports'], $rates['total']['switched']]);
    }

    public function test_switched_days_follow_the_engines_usual_fuel_in_the_period(): void
    {
        $rows = FuelRates::markSwitched([
            $this->row(['fuel_me_hsd' => 400]), $this->row(['fuel_me_hsd' => 420]), $this->row(['fuel_me_mfo' => 300]),
            // Di luar periode: tidak menentukan jenis BBM biasa, tetapi tetap ditandai.
            $this->row(['fuel_me_mfo' => 5000, 'in_period' => false]),
        ]);

        $this->assertSame([false, false, true, true], array_column($rows, 'me_switched'));
    }

    public function test_main_engine_fuel_type_follows_the_larger_share(): void
    {
        $rates = FuelRates::of([$this->row(['fuel_me_mfo' => 0, 'fuel_me_hsd' => 500])]);

        $this->assertSame('hsd', FuelRates::meFuel($rates));
        $this->assertEqualsWithDelta(500 / 240, $rates['per_nm']['me_hsd'], 1e-9);
    }

    public function test_combine_sums_vessels_and_leaves_hsd_engines_out_of_me_per_nm(): void
    {
        $mfoEngine = FuelRates::of([$this->row(['fuel_me_mfo' => 1000, 'nm' => 400, 'fuel_hsd' => 60])]);
        $hsdEngine = FuelRates::of([$this->row(['fuel_me_mfo' => 0, 'fuel_me_hsd' => 900, 'fuel_mfo' => 0, 'fuel_hsd' => 940, 'nm' => 300])]);

        $fleet = FuelRates::combine([$mfoEngine, $hsdEngine]);

        $this->assertEqualsWithDelta(2.5, $fleet['me_nm'], 1e-9);
        // 600 L MFO dalam 48 jam layar; HSD 60 + 940 L dalam 2 hari.
        $this->assertEqualsWithDelta(300.0, $fleet['mfo_24h'], 1e-9);
        $this->assertEqualsWithDelta(500.0, $fleet['hsd_day'], 1e-9);
        $this->assertSame([2, 2], [$fleet['valid'], $fleet['reports']]);
    }

    public function test_combine_without_any_valid_report_gives_empty_numbers(): void
    {
        $this->assertSame(['me_nm' => null, 'mfo_24h' => null, 'hsd_day' => null, 'valid' => 0, 'reports' => 1],
            FuelRates::combine([FuelRates::of([$this->row(['fuel_ok' => false])])]));
    }

    private function row(array $changes): array
    {
        return array_replace(['in_period' => true, 'fuel' => 650, 'fuel_mfo' => 600, 'fuel_hsd' => 50, 'fuel_me_mfo' => 0, 'fuel_me_hsd' => 0, 'nm' => 240, 'hours' => 24,
            'fuel_ok' => true, 'hours_ok' => true, 'distance_ok' => true], $changes);
    }
}
