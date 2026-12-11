<?php

namespace Tests\Unit;

use App\Services\EngineHealthDiagnostics;
use PHPUnit\Framework\TestCase;

class EngineHealthDiagnosticsTest extends TestCase
{
    public function test_detects_turbocharger_degradation_when_tc_and_scav_drop_and_exhaust_rises_with_stable_air_cooler(): void
    {
        $rows = [];
        for ($i = 1; $i <= 8; $i++) {
            $rows[] = $this->row(sprintf('2026-11-%02d', $i), [
                'load_me_ind' => 75.0,
                'me_tc_rpm' => 14000.0,
                'scav_air_press' => 2.00,
                'scav_air_temp' => 42.0,
                'exh_me_temp_min' => 310.0,
                'exh_me_temp_max' => 345.0,
                'me_tc_no1_temp_in' => 410.0,
                'me_tc_no1_temp_out' => 305.0,
            ]);
        }
        for ($i = 1; $i <= 7; $i++) {
            $rows[] = $this->row(sprintf('2026-12-%02d', $i), [
                'load_me_ind' => 76.0,
                'me_tc_rpm' => 12900.0,
                'scav_air_press' => 1.82,
                'scav_air_temp' => 43.0,
                'exh_me_temp_min' => 330.0,
                'exh_me_temp_max' => 368.0,
                'me_tc_no1_temp_in' => 430.0,
                'me_tc_no1_temp_out' => 335.0,
            ]);
        }

        $result = EngineHealthDiagnostics::evaluate($rows);

        $this->assertNotNull($result);
        $this->assertSame('2026-12-01', $result['periode_pengamatan']['mulai']);
        $this->assertSame('2026-12-07', $result['periode_pengamatan']['sampai']);
        $this->assertSame('turbocharger_degradation', $result['indikasi']['kode']);
        $this->assertSame('critical', $result['indikasi']['tingkat']);
        $this->assertSame('turun', $result['indikator']['tc_rpm_vs_load']['status']);
        $this->assertTrue($result['indikator']['tc_rpm_vs_load']['beban_sebanding']);
        $this->assertSame('turun', $result['indikator']['scavenge_pressure']['status']);
        $this->assertSame('naik', $result['indikator']['exhaust_temp']['status']);
        $this->assertSame('stabil', $result['indikator']['air_cooler']['status']);
        $this->assertSame(95.0, $result['indikator']['tc_no1_exhaust_temp']['delta_t_terbaru_c']);
    }

    public function test_detects_air_cooler_fouling_when_scav_temp_rises_and_press_drops_with_stable_tc_rpm(): void
    {
        $rows = [];
        for ($i = 1; $i <= 8; $i++) {
            $rows[] = $this->row(sprintf('2026-11-%02d', $i), [
                'load_me_ind' => 75.0,
                'me_tc_rpm' => 14000.0,
                'scav_air_press' => 2.00,
                'scav_air_temp' => 40.0,
                'exh_me_temp_min' => 310.0,
                'exh_me_temp_max' => 340.0,
            ]);
        }
        for ($i = 1; $i <= 7; $i++) {
            $rows[] = $this->row(sprintf('2026-12-%02d', $i), [
                'load_me_ind' => 75.0,
                'me_tc_rpm' => 13900.0,
                'scav_air_press' => 1.86,
                'scav_air_temp' => 47.0,
                'exh_me_temp_min' => 318.0,
                'exh_me_temp_max' => 352.0,
            ]);
        }

        $result = EngineHealthDiagnostics::evaluate($rows);

        $this->assertNotNull($result);
        $this->assertSame('air_cooler_fouling', $result['indikasi']['kode']);
        $this->assertSame('warning', $result['indikasi']['tingkat']);
        $this->assertSame('stabil', $result['indikator']['tc_rpm_vs_load']['status']);
        $this->assertSame('menurun', $result['indikator']['air_cooler']['status']);
        $this->assertSame('turun', $result['indikator']['scavenge_pressure']['status']);
    }

    public function test_detects_exhaust_combustion_issue_when_only_exhaust_temp_rises(): void
    {
        $rows = [];
        for ($i = 1; $i <= 8; $i++) {
            $rows[] = $this->row(sprintf('2026-11-%02d', $i), [
                'load_me_ind' => 74.0,
                'me_tc_rpm' => 13800.0,
                'scav_air_press' => 1.95,
                'scav_air_temp' => 41.0,
                'exh_me_temp_min' => 310.0,
                'exh_me_temp_max' => 340.0,
            ]);
        }
        for ($i = 1; $i <= 7; $i++) {
            $rows[] = $this->row(sprintf('2026-12-%02d', $i), [
                'load_me_ind' => 74.0,
                'me_tc_rpm' => 13750.0,
                'scav_air_press' => 1.94,
                'scav_air_temp' => 41.5,
                'exh_me_temp_min' => 310.0,
                'exh_me_temp_max' => 365.0,
            ]);
        }

        $result = EngineHealthDiagnostics::evaluate($rows);

        $this->assertNotNull($result);
        $this->assertSame('exhaust_combustion_issue', $result['indikasi']['kode']);
        $this->assertSame('warning', $result['indikasi']['tingkat']);
        $this->assertSame('naik', $result['indikator']['exhaust_temp']['status']);
    }

    public function test_returns_normal_when_all_engine_signals_are_stable_and_null_when_insufficient_reports(): void
    {
        $few = [];
        for ($i = 1; $i <= 6; $i++) {
            $few[] = $this->row(sprintf('2026-12-%02d', $i), ['load_me_ind' => 75.0, 'me_tc_rpm' => 14000.0]);
        }
        $this->assertNull(EngineHealthDiagnostics::evaluate($few));

        $stable = [];
        for ($i = 1; $i <= 14; $i++) {
            $stable[] = $this->row(sprintf('2026-11-%02d', $i), [
                'load_me_ind' => 75.0,
                'me_tc_rpm' => 14000.0,
                'scav_air_press' => 2.00,
                'scav_air_temp' => 41.0,
                'exh_me_temp_min' => 310.0,
                'exh_me_temp_max' => 340.0,
            ]);
        }

        $result = EngineHealthDiagnostics::evaluate($stable);

        $this->assertNotNull($result);
        $this->assertSame('normal', $result['indikasi']['kode']);
        $this->assertSame('normal', $result['indikasi']['tingkat']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function row(string $date, array $overrides): array
    {
        return array_merge([
            'id' => crc32($date),
            'date' => $date,
            'in_period' => true,
            'load_me_ind' => null,
            'me_tc_rpm' => null,
            'me_tc_no2_rpm' => null,
            'scav_air_press' => null,
            'scav_air_temp' => null,
            'exh_me_temp_min' => null,
            'exh_me_temp_max' => null,
            'me_tc_no1_temp_in' => null,
            'me_tc_no1_temp_out' => null,
            'me_tc_no2_temp_in' => null,
            'me_tc_no2_temp_out' => null,
        ], $overrides);
    }
}
