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
        // HSD per hari = HSD mesin bantu ÷ laporan: (20 + 100) ÷ 2.
        $this->assertSame([1056.0, 60.0], [$rates['per_24h']['total'], $rates['per_day']['hsd']]);
        $this->assertSame(['valid' => 2, 'reports' => 2], $rates['coverage']);
    }

    public function test_hsd_day_sums_only_the_selected_sources(): void
    {
        $parts = ['fuel_ae_hsd' => 100, 'fuel_boiler_hsd' => 50, 'fuel_genset_hsd' => 20];
        $rates = FuelRates::of([
            $this->row(['fuel_hsd' => 170] + $parts),
            $this->row(['fuel_hsd' => 130, 'fuel_ae_hsd' => 80, 'fuel_boiler_hsd' => 50, 'fuel_genset_hsd' => 0]),
        ]);

        // Tanpa pilihan: angka kartu yang sudah ada, (170 + 130) ÷ 2. Dengan pilihan: hanya sumber itu, dibagi laporan yang sama.
        $this->assertSame([150.0, 100.0, 50.0, 0.0], [FuelRates::hsdDay($rates['per_day']), FuelRates::hsdDay($rates['per_day'], ['ae', 'genset']),
            FuelRates::hsdDay($rates['per_day'], ['boiler']), FuelRates::hsdDay($rates['per_day'], [])]);
        $this->assertNull(FuelRates::hsdDay(FuelRates::of([$this->row(['fuel_ok' => false])])['per_day'], ['ae']));
        $this->assertSame([120.0, 170.0], [FuelRates::auxHsd($this->row($parts), ['ae', 'genset']), FuelRates::auxHsd($this->row(['fuel_hsd' => 170] + $parts))]);
    }

    public function test_invalid_numbers_are_left_out_per_rate(): void
    {
        $rates = FuelRates::of([
            $this->row(['fuel' => 100, 'nm' => 10]),
            $this->row(['fuel' => 5000, 'nm' => 10, 'fuel_ok' => false]),
            $this->row(['fuel' => 300, 'nm' => 999, 'distance_ok' => false]),
        ]);

        $this->assertSame([1, 2, 2], [$rates['per_nm']['reports'], $rates['per_24h']['reports'], $rates['per_day']['reports']]);
        $this->assertSame([10.0, 200.0, 50.0], [$rates['per_nm']['total'], $rates['per_24h']['total'], $rates['per_day']['hsd']]);
        $this->assertSame(['valid' => 1, 'reports' => 3], $rates['coverage']);
    }

    public function test_no_valid_report_gives_empty_rates_not_zero(): void
    {
        $rates = FuelRates::of([$this->row(['fuel_ok' => false])]);

        $this->assertSame([null, null, null, 0], [$rates['per_nm']['total'], $rates['per_24h']['total'],
            $rates['per_day']['hsd'], $rates['per_nm']['reports']]);
    }

    public function test_a_report_whose_hsd_alone_is_not_valid_stays_in_mfo_but_not_in_hsd(): void
    {
        $rates = FuelRates::of([$this->row([]), $this->row(['fuel_hsd' => 24011, 'fuel' => 24611, 'hsd_ok' => false])]);

        $this->assertSame([50.0, 1, 50.0], [$rates['per_day']['hsd'], $rates['per_day']['reports'], $rates['total']['hsd_l']]);
        $this->assertSame([600.0, 2], [$rates['per_24h']['mfo'], $rates['per_24h']['reports']]);
    }

    public function test_main_engine_per_nm_uses_main_engine_fuel_over_valid_distance(): void
    {
        $rates = FuelRates::of([
            $this->row(['fuel_me_mfo' => 500, 'nm' => 240]),
            $this->row(['fuel_me_mfo' => 700, 'nm' => 260]),
            // Jarak tidak sah: tidak ikut, walau BBM-nya sah.
            $this->row(['fuel_me_mfo' => 9000, 'nm' => 10, 'distance_ok' => false]),
        ]);

        // Tidak ada HSD mesin utama: rinciannya MFO 2,4 + HSD 0.
        $this->assertEqualsWithDelta([2.4, 2.4, 0.0], [$rates['per_nm']['me'], $rates['per_nm']['me_mfo'], $rates['per_nm']['me_hsd']], 1e-9);
        $this->assertSame([1200.0, 0.0, 500.0, 2], [$rates['per_nm']['me_mfo_l'], $rates['per_nm']['me_hsd_l'], $rates['per_nm']['me_miles'], $rates['per_nm']['me_reports']]);
        $this->assertSame([1200.0, 100.0], [$rates['per_nm']['mfo_l'], $rates['per_nm']['hsd_l']]);
        $this->assertSame('mfo', FuelRates::meFuel($rates));
    }

    public function test_main_engine_per_nm_adds_mfo_and_hsd_and_keeps_both_parts(): void
    {
        $rates = FuelRates::of([
            $this->row(['fuel_me_mfo' => 1000, 'nm' => 100]),
            $this->row(['fuel_me_mfo' => 900, 'fuel_me_hsd' => 100, 'nm' => 100]),
            // Mesin utama berganti ke HSD: tetap ikut, karena MFO dan HSD mesin utama dijumlah.
            $this->row(['fuel_me_mfo' => 0, 'fuel_me_hsd' => 950, 'nm' => 100]),
            // Tidak mencatat BBM mesin utama: jaraknya tidak ikut.
            $this->row(['nm' => 50, 'hours' => 0.5]),
        ]);

        // (1.900 L MFO + 1.050 L HSD) ÷ 300 NM: MFO 6,33 + HSD 3,5 L/NM.
        $this->assertEqualsWithDelta([2950 / 300, 1900 / 300, 1050 / 300], [$rates['per_nm']['me'], $rates['per_nm']['me_mfo'], $rates['per_nm']['me_hsd']], 1e-9);
        $this->assertSame([300.0, 3], [$rates['per_nm']['me_miles'], $rates['per_nm']['me_reports']]);
        $this->assertSame([350.0, 4], [$rates['per_nm']['nm'], $rates['per_nm']['reports']]);
        $this->assertSame('mfo', FuelRates::meFuel($rates));
    }

    public function test_combine_adds_main_engine_mfo_and_hsd_over_their_distance(): void
    {
        $vessel = FuelRates::of([$this->row(['fuel_me_mfo' => 1000, 'nm' => 400]), $this->row(['fuel_me_mfo' => 0, 'fuel_me_hsd' => 500, 'nm' => 100])]);

        $fleet = FuelRates::combine([$vessel]);

        $this->assertEqualsWithDelta([3.0, 2.0, 1.0], [$fleet['me_nm'], $fleet['me_mfo'], $fleet['me_hsd']], 1e-9);
    }

    public function test_days_the_engine_ran_on_the_other_fuel_stay_out_of_mfo_per_24h_but_count_in_hsd_per_day(): void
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
        // HSD per hari hanya mesin bantu, jadi hari ganti BBM ikut: (50 + 50 + 530 − 480) ÷ 3.
        $this->assertEqualsWithDelta(50.0, $rates['per_day']['hsd'], 1e-9);
        $this->assertSame(3, $rates['per_day']['reports']);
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

    public function test_hsd_per_day_counts_auxiliary_engines_only_with_their_parts(): void
    {
        $rows = [
            $this->row(['fuel_hsd' => 360, 'fuel_ae_hsd' => 300, 'fuel_boiler_hsd' => 50, 'fuel_genset_hsd' => 10]),
            // HSD mesin utama 100 L (manuver) sudah masuk BBM M/E per NM, jadi tidak ikut HSD per hari.
            $this->row(['fuel_me_mfo' => 500, 'fuel_me_hsd' => 100, 'fuel_hsd' => 340, 'fuel_ae_hsd' => 200, 'fuel_boiler_hsd' => 40]),
        ];

        $perDay = FuelRates::of($rows)['per_day'];

        // (360 + 240) ÷ 2 = 300 L per hari = A/E 250 + boiler 45 + genset 5.
        $this->assertEqualsWithDelta([300.0, 600.0, 2], [$perDay['hsd'], $perDay['hsd_l'], $perDay['reports']], 1e-9);
        $this->assertEqualsWithDelta(['ae' => 250.0, 'boiler' => 45.0, 'genset' => 5.0], $perDay['parts'], 1e-9);
        $fleet = FuelRates::combine([FuelRates::of($rows), FuelRates::of([$this->row(['fuel_hsd' => 100, 'fuel_ae_hsd' => 100])])]);
        // Armada: (600 + 100) ÷ 3 hari.
        $this->assertEqualsWithDelta(700 / 3, $fleet['hsd_day'], 1e-9);
        $this->assertEqualsWithDelta(['ae' => 600 / 3, 'boiler' => 90 / 3, 'genset' => 10 / 3], $fleet['hsd_parts'], 1e-9);
    }

    public function test_mfo_per_24h_keeps_its_main_engine_auxiliary_and_boiler_parts(): void
    {
        $rates = FuelRates::of([
            $this->row(['fuel_mfo' => 1100, 'fuel_me_mfo' => 1000, 'fuel_ae_mfo' => 80, 'fuel_boiler_mfo' => 20]),
            $this->row(['fuel_mfo' => 500, 'fuel_me_mfo' => 500, 'hours' => 12]),
        ]);

        // 1.600 L dalam 36 jam layar = 1.066,7 L per 24 jam = M/E 1.000 + A/E 53,3 + boiler 13,3.
        $this->assertEqualsWithDelta(1600 / 36 * 24, $rates['per_24h']['mfo'], 1e-9);
        $this->assertEqualsWithDelta(['me' => 1000.0, 'ae' => 80 / 36 * 24, 'boiler' => 20 / 36 * 24], $rates['per_24h']['parts'], 1e-9);
        $this->assertEqualsWithDelta(['me' => 1000.0, 'ae' => 80 / 36 * 24, 'boiler' => 20 / 36 * 24], FuelRates::combine([$rates])['mfo_parts'], 1e-9);
    }

    public function test_main_engine_fuel_type_follows_the_larger_share(): void
    {
        $rates = FuelRates::of([$this->row(['fuel_me_mfo' => 0, 'fuel_me_hsd' => 500])]);

        $this->assertSame('hsd', FuelRates::meFuel($rates));
        $this->assertEqualsWithDelta(500 / 240, $rates['per_nm']['me_hsd'], 1e-9);
    }

    public function test_combine_sums_vessels_including_hsd_engines_in_me_per_nm(): void
    {
        $mfoEngine = FuelRates::of([$this->row(['fuel_me_mfo' => 1000, 'nm' => 400, 'fuel_hsd' => 60])]);
        $hsdEngine = FuelRates::of([$this->row(['fuel_me_mfo' => 0, 'fuel_me_hsd' => 900, 'fuel_mfo' => 0, 'fuel_hsd' => 940, 'nm' => 300])]);

        $fleet = FuelRates::combine([$mfoEngine, $hsdEngine]);

        // (1.000 L MFO + 900 L HSD) ÷ 700 NM.
        $this->assertEqualsWithDelta([1900 / 700, 1000 / 700, 900 / 700], [$fleet['me_nm'], $fleet['me_mfo'], $fleet['me_hsd']], 1e-9);
        // 600 L MFO dalam 48 jam layar; HSD mesin bantu 60 + (940 − 900) L dalam 2 hari.
        $this->assertEqualsWithDelta(300.0, $fleet['mfo_24h'], 1e-9);
        $this->assertEqualsWithDelta(50.0, $fleet['hsd_day'], 1e-9);
        $this->assertSame([2, 2], [$fleet['valid'], $fleet['reports']]);
    }

    public function test_combine_without_any_valid_report_gives_empty_numbers(): void
    {
        $this->assertSame(['me_nm' => null, 'me_mfo' => null, 'me_hsd' => null, 'mfo_24h' => null, 'mfo_parts' => ['me' => null, 'ae' => null, 'boiler' => null],
            'hsd_day' => null, 'hsd_parts' => ['ae' => null, 'boiler' => null, 'genset' => null], 'valid' => 0, 'reports' => 1],
            FuelRates::combine([FuelRates::of([$this->row(['fuel_ok' => false])])]));
    }

    private function row(array $changes): array
    {
        return array_replace(['in_period' => true, 'fuel' => 650, 'fuel_mfo' => 600, 'fuel_hsd' => 50, 'fuel_me_mfo' => 0, 'fuel_me_hsd' => 0, 'nm' => 240, 'hours' => 24,
            'fuel_ok' => true, 'hours_ok' => true, 'distance_ok' => true], $changes);
    }
}
