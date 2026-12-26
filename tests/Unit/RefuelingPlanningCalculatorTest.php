<?php

namespace Tests\Unit;

use App\Services\RefuelingPlanningCalculator;
use App\Services\RefuelingPlanningMetrics;
use App\Services\VesselPassages;
use PHPUnit\Framework\TestCase;

class RefuelingPlanningCalculatorTest extends TestCase
{
    private RefuelingPlanningMetrics $metrics;

    private RefuelingPlanningCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->metrics = new RefuelingPlanningMetrics($this->createMock(VesselPassages::class));
        $this->calculator = new RefuelingPlanningCalculator($this->metrics);
    }

    public function test_leg_rate_priority_prefers_route_history_with_min_two_reports_then_vessel_avg_then_baseline(): void
    {
        $profile = [
            'vessel_id' => 'MHI',
            'vessel_name' => 'KM. HIJAU',
            'me_fuel_type' => 'MFO',
            'ae_fuel_type' => 'HSD',
            'overall' => [
                'speed' => 10.0,
                'me_l_nm' => 30.0,
                'mfo_per_day' => 7200.0,
                'mfo_aux_per_day' => 0.0,
                'hsd_per_day' => 1200.0,
                'sea_days' => 40,
            ],
            'routes' => [
                'SURABAYA|MAKASSAR' => [
                    'origin' => 'SURABAYA',
                    'destination' => 'MAKASSAR',
                    'passages' => 3,
                    'sea_days' => 9,
                    'speed' => 11.0,
                    'me_l_nm' => 28.0,
                    'me_reports' => 4,
                    'mfo_aux_per_day' => 0.0,
                    'mfo_hours' => 96.0,
                    'hsd_per_day' => 1100.0,
                    'hsd_reports' => 4,
                ],
                'MAKASSAR|BALIKPAPAN' => [
                    'origin' => 'MAKASSAR',
                    'destination' => 'BALIKPAPAN',
                    'passages' => 1,
                    'sea_days' => 1,
                    'speed' => 9.0,
                    'me_l_nm' => 45.0,
                    'me_reports' => 1,
                    'mfo_aux_per_day' => 0.0,
                    'mfo_hours' => 24.0,
                    'hsd_per_day' => 2000.0,
                    'hsd_reports' => 1,
                ],
            ],
            'baseline' => [
                'speed' => 12.0,
                'me_l_nm' => 25.0,
                'me_per_day' => 4800.0,
                'ae_per_day' => 1000.0,
                'me_fuel_type' => 'MFO',
                'ae_fuel_type' => 'HSD',
                'ss_multiplier_me' => 2.0,
                'ss_multiplier_ae' => 2.0,
            ],
            'ss_multiplier_me' => 2.0,
            'ss_multiplier_ae' => 2.0,
        ];

        $routeRate = $this->metrics->resolveLegRate($profile, 'SURABAYA', 'MAKASSAR');
        $this->assertTrue($routeRate['available']);
        $this->assertSame('route_history', $routeRate['source']);
        $this->assertSame(28.0, $routeRate['me_l_nm']);
        $this->assertSame(11.0, $routeRate['speed']);
        $this->assertSame(1100.0, $routeRate['hsd_per_day']);

        $insufficientRouteRate = $this->metrics->resolveLegRate($profile, 'MAKASSAR', 'BALIKPAPAN');
        $this->assertTrue($insufficientRouteRate['available']);
        $this->assertSame('vessel_avg', $insufficientRouteRate['source']);
        $this->assertSame(30.0, $insufficientRouteRate['me_l_nm']);
        $this->assertSame(10.0, $insufficientRouteRate['speed']);
        $this->assertSame(1200.0, $insufficientRouteRate['hsd_per_day']);

        $baselineOnlyProfile = [
            'vessel_id' => 'NEW',
            'vessel_name' => 'KM. BARU',
            'me_fuel_type' => 'MFO',
            'ae_fuel_type' => 'HSD',
            'overall' => null,
            'routes' => [],
            'baseline' => $profile['baseline'],
            'ss_multiplier_me' => 2.0,
            'ss_multiplier_ae' => 2.0,
        ];

        $baselineRate = $this->metrics->resolveLegRate($baselineOnlyProfile, 'SURABAYA', 'MAKASSAR');
        $this->assertTrue($baselineRate['available']);
        $this->assertSame('fuel_baseline', $baselineRate['source']);
        $this->assertSame(25.0, $baselineRate['me_l_nm']);
        $this->assertSame(12.0, $baselineRate['speed']);
        $this->assertSame(1000.0, $baselineRate['hsd_per_day']);

        $unavailable = $this->metrics->resolveLegRate(null, 'SURABAYA', 'MAKASSAR');
        $this->assertFalse($unavailable['available']);
        $this->assertSame('unavailable', $unavailable['source']);
    }

    public function test_hybrid_two_phase_calculation_and_sequential_tanker_allocation(): void
    {
        $portIdMap = [
            'JAKARTA' => 'IDJKT',
            'SURABAYA' => 'IDSUB',
            'MAKASSAR' => 'IDMAK',
            'BALIKPAPAN' => 'IDBPN',
        ];
        $portNameMap = [
            'IDJKT' => 'JAKARTA',
            'IDSUB' => 'SURABAYA',
            'IDMAK' => 'MAKASSAR',
            'IDBPN' => 'BALIKPAPAN',
        ];
        $jarakMap = [
            'IDSUB' => ['IDMAK' => 480.0],
            'IDMAK' => ['IDBPN' => 240.0],
            'IDBPN' => ['IDSUB' => 480.0],
        ];

        $metricsBundle = [
            'period' => [
                'preset' => '6m',
                'label' => '6 Bulan Terakhir',
                'start_date' => '2026-06-25',
                'end_date' => '2026-12-24',
            ],
            'vessels' => [
                'MHI' => [
                    'vessel_id' => 'MHI',
                    'vessel_name' => 'KM. HIJAU',
                    'me_fuel_type' => 'MFO',
                    'ae_fuel_type' => 'HSD',
                    'overall' => [
                        'speed' => 10.0,
                        'me_l_nm' => 30.0,
                        'mfo_per_day' => 7200.0,
                        'mfo_aux_per_day' => 0.0,
                        'hsd_per_day' => 1200.0,
                        'sea_days' => 50,
                    ],
                    'routes' => [
                        'SURABAYA|MAKASSAR' => [
                            'origin' => 'SURABAYA',
                            'destination' => 'MAKASSAR',
                            'passages' => 4,
                            'sea_days' => 8,
                            'speed' => 10.0,
                            'me_l_nm' => 25.0,
                            'me_reports' => 4,
                            'mfo_aux_per_day' => 0.0,
                            'mfo_hours' => 96.0,
                            'hsd_per_day' => 1000.0,
                            'hsd_reports' => 4,
                        ],
                    ],
                    'baseline' => null,
                    'ss_multiplier_me' => 2.0,
                    'ss_multiplier_ae' => 2.0,
                ],
                'HSD1' => [
                    'vessel_id' => 'HSD1',
                    'vessel_name' => 'KM. HSD ONLY',
                    'me_fuel_type' => 'HSD',
                    'ae_fuel_type' => 'HSD',
                    'overall' => [
                        'speed' => 10.0,
                        'me_l_nm' => 20.0,
                        'mfo_per_day' => 0.0,
                        'mfo_aux_per_day' => 0.0,
                        'hsd_per_day' => 1000.0,
                        'me_hsd_per_day' => 4800.0,
                        'sea_days' => 30,
                    ],
                    'routes' => [],
                    'baseline' => null,
                    'ss_multiplier_me' => 2.0,
                    'ss_multiplier_ae' => 2.0,
                ],
            ],
        ];

        $dvsReports = [
            [
                'vesselid' => 'MHI',
                'voyage' => 'V01',
                'from_port' => 'IDBPN',
                'sailing_route' => 'IDSUB.IDMAK.IDBPN',
                'eta' => '25/12/2026 06:00',
                'etb' => '25/12/2026 08:00',
                'etd' => '26/12/2026 08:00',
            ],
            [
                'vesselid' => 'HSD1',
                'voyage' => 'V02',
                'from_port' => 'IDSUB',
                'sailing_route' => 'IDSUB.IDMAK',
                'eta' => '25/12/2026 10:00',
                'etb' => '25/12/2026 12:00',
                'etd' => '26/12/2026 12:00',
            ],
        ];

        $noonByVessel = [
            'MHI' => [
                'rob_mfo' => 25000,
                'rob_hsd' => 5000,
                'distance_to_go' => 240,
                'departure' => 'BALIKPAPAN',
                'destination' => 'SURABAYA',
                'pos' => '',
            ],
            'HSD1' => [
                'rob_mfo' => 0,
                'rob_hsd' => 10000,
                'distance_to_go' => null,
                'departure' => null,
                'destination' => null,
                'pos' => 'SURABAYA',
            ],
        ];

        // Tanker starts with 10,000 L MFO (less than MHI needs -> triggers Pertamina) and 50,000 L HSD
        $result = $this->calculator->buildPlan(
            $dvsReports,
            $noonByVessel,
            $portIdMap,
            $portNameMap,
            $jarakMap,
            $metricsBundle,
            10000.0,
            50000.0,
            '24/12/2026',
        );

        $this->assertCount(2, $result['reports']);

        // --- Vessel 1: MHI (ME=MFO, AE=HSD) ---
        // Current leg: IDBPN -> IDSUB, DTG 240 NM, vessel_avg (30 L/NM, 10 kn = 1 day, 1200 HSD/day)
        // Current consumption: MFO = 240 * 30 = 7200, HSD = 1 * 1200 = 1200
        // ROB Arrival: MFO = 25000 - 7200 = 17800 (rounded floor 1000 = 17000), HSD = 5000 - 1200 = 3800 (rounded = 3000)
        $mhi = $result['reports'][0];
        $this->assertSame(17800.0, $mhi['rob_mfo_arrival']);
        $this->assertSame(3800.0, $mhi['rob_hsd_arrival']);
        $this->assertSame('mixed', $mhi['metric_source']);

        // Next legs:
        // Leg 1 IDSUB -> IDMAK (480 NM): route_history (25 L/NM, 10 kn = 2 days, 1000 HSD/day) => MFO 12000, HSD 2000
        // Leg 2 IDMAK -> IDBPN (240 NM): vessel_avg (30 L/NM, 10 kn = 1 day, 1200 HSD/day) => MFO 7200, HSD 1200
        // Total Next: MFO 19200 -> ceil 1000 = 20000; HSD 3200 -> ceil 1000 = 4000
        // Safety Stock: MFO = 7200 * 2 = 14400; HSD = 1200 * 2 = 2400
        // ROB after next without refuel: MFO = 17000 - 20000 = -3000 -> needs ceil((14400 - (-3000))/1000)*1000 = 18000
        // HSD = 3000 - 4000 = -1000 -> needs ceil((2400 - (-1000))/1000)*1000 = 4000
        $this->assertSame(20000.0, $mhi['kebutuhan_mfo']);
        $this->assertSame(4000.0, $mhi['kebutuhan_hsd']);
        $this->assertSame(14400.0, $mhi['safety_stock_mfo']);
        $this->assertSame(2400.0, $mhi['safety_stock_hsd']);
        $this->assertSame(18000.0, $mhi['isi_bbm_mfo']);
        $this->assertSame(4000.0, $mhi['isi_bbm_hsd']);

        // Tanker allocation: MFO had 10000 -> 10000 from tanker + 8000 Pertamina, remaining 0
        // HSD had 50000 -> 4000 from tanker + 0 Pertamina, remaining 46000
        $this->assertSame(10000.0, $mhi['detail']['tanker']['dari_tanker_mfo']);
        $this->assertSame(8000.0, $mhi['detail']['tanker']['beli_pertamina_mfo']);
        $this->assertSame(0.0, $mhi['detail']['tanker']['tanker_mfo_after']);
        $this->assertSame(4000.0, $mhi['detail']['tanker']['dari_tanker_hsd']);
        $this->assertSame(0.0, $mhi['detail']['tanker']['beli_pertamina_hsd']);
        $this->assertSame(46000.0, $mhi['detail']['tanker']['tanker_hsd_after']);

        // Next legs detail has running ROB projection
        $nextLegs = $mhi['detail']['next_phase']['legs'];
        $this->assertCount(2, $nextLegs);
        $this->assertSame('route_history', $nextLegs[0]['source']);
        $this->assertSame('vessel_avg', $nextLegs[1]['source']);
        $this->assertSame(12000.0, $nextLegs[0]['fuel_mfo']);
        $this->assertSame(2000.0, $nextLegs[0]['fuel_hsd']);
        // Start next ROB MFO = 17800 + 18000 = 35800 -> after leg 1 = 23800 -> after leg 2 = 16600
        $this->assertSame(23800.0, $nextLegs[0]['rob_mfo_after']);
        $this->assertSame(16600.0, $nextLegs[1]['rob_mfo_after']);

        // --- Vessel 2: HSD1 (ME=HSD, AE=HSD, AT PORT at IDSUB) ---
        // Current: AT PORT at IDSUB -> 0 NM, ROB Arrival HSD = 10000
        // Next: IDSUB -> IDMAK (480 NM, 10 kn = 2 days): ME HSD = 480 * 20 = 9600, AE HSD = 2 * 1000 = 2000 => Total HSD = 11600 -> ceil 12000; MFO = 0
        // Safety Stock: HSD = (4800 * 2) + (1000 * 2) = 11600; MFO = 0
        // ROB after next: HSD = 10000 - 12000 = -2000 -> Isi HSD = ceil((11600 - (-2000))/1000)*1000 = 14000; Isi MFO = 0
        $hsd1 = $result['reports'][1];
        $this->assertSame(0.0, $hsd1['distance_current']);
        $this->assertSame(0.0, $hsd1['kebutuhan_mfo']);
        $this->assertSame(12000.0, $hsd1['kebutuhan_hsd']);
        $this->assertSame(0.0, $hsd1['isi_bbm_mfo']);
        $this->assertSame(14000.0, $hsd1['isi_bbm_hsd']);
        $this->assertSame(32000.0, $hsd1['detail']['tanker']['tanker_hsd_after']);

        // Summary KPI verification
        $summary = $result['summary'];
        $this->assertSame(2, $summary['total_vessels']);
        $this->assertSame(2, $summary['vessels_needing_refuel']);
        $this->assertSame(18000.0, $summary['total_isi_mfo']);
        $this->assertSame(18000.0, $summary['total_isi_hsd']);
        $this->assertSame(8000.0, $summary['total_beli_pertamina_mfo']);
        $this->assertSame(0.0, $summary['total_beli_pertamina_hsd']);
        $this->assertSame(0.0, $summary['remaining_tanker_mfo']);
        $this->assertSame(32000.0, $summary['remaining_tanker_hsd']);
    }

    public function test_missing_metrics_and_missing_distance_do_not_corrupt_tanker_balance(): void
    {
        $result = $this->calculator->buildPlan(
            [
                [
                    'vesselid' => 'UNK',
                    'voyage' => 'V99',
                    'from_port' => 'IDSUB',
                    'sailing_route' => 'IDSUB.IDMAK',
                    'eta' => '25/12/2026 06:00',
                    'etb' => '25/12/2026 08:00',
                    'etd' => '26/12/2026 08:00',
                ],
            ],
            [],
            ['SURABAYA' => 'IDSUB', 'MAKASSAR' => 'IDMAK'],
            ['IDSUB' => 'SURABAYA', 'IDMAK' => 'MAKASSAR'],
            ['IDSUB' => ['IDMAK' => 480.0]],
            ['period' => [], 'vessels' => []],
            50000.0,
            20000.0,
            '24/12/2026',
        );

        $row = $result['reports'][0];
        $this->assertFalse($row['metrics_available']);
        $this->assertNull($row['isi_bbm_mfo']);
        $this->assertSame('Data performa & baseline tidak ditemukan', $row['keterangan']);
        $this->assertSame(50000.0, $result['summary']['remaining_tanker_mfo']);
        $this->assertSame(20000.0, $result['summary']['remaining_tanker_hsd']);
        $this->assertSame(1, $result['summary']['vessels_missing_metrics']);
    }

    public function test_avoids_duplicate_trailing_port_and_clamps_negative_arrival_rob_for_next_projection(): void
    {
        $result = $this->calculator->buildPlan(
            [
                [
                    'vesselid' => 'ASR',
                    'voyage' => '28/2026',
                    'from_port' => 'IDJKT.IDBPN.IDJKT',
                    'sailing_route' => 'IDJKT-IDBPN-IDJKT',
                    'eta' => '26/12/2026 06:00',
                    'etb' => '26/12/2026 08:00',
                    'etd' => '27/12/2026 08:00',
                ],
            ],
            [
                'ASR' => [
                    'rob_mfo' => 1000,
                    'rob_hsd' => 5000,
                    'distance_to_go' => 200,
                    'departure' => 'BALIKPAPAN',
                    'destination' => 'JAKARTA',
                    'pos' => '',
                ],
            ],
            ['JAKARTA' => 'IDJKT', 'BALIKPAPAN' => 'IDBPN'],
            ['IDJKT' => 'JAKARTA', 'IDBPN' => 'BALIKPAPAN'],
            ['IDJKT' => ['IDBPN' => 240.0], 'IDBPN' => ['IDJKT' => 240.0]],
            [
                'period' => [],
                'vessels' => [
                    'ASR' => [
                        'vessel_id' => 'ASR',
                        'vessel_name' => 'ARMADA SERASI',
                        'me_fuel_type' => 'MFO',
                        'ae_fuel_type' => 'HSD',
                        'overall' => [
                            'speed' => 10.0,
                            'me_l_nm' => 30.0,
                            'mfo_per_day' => 7200.0,
                            'mfo_aux_per_day' => 0.0,
                            'hsd_per_day' => 1000.0,
                        ],
                        'routes' => [],
                        'baseline' => null,
                        'ss_multiplier_me' => 2.0,
                        'ss_multiplier_ae' => 2.0,
                    ],
                ],
            ],
            100000.0,
            50000.0,
            '25/12/2026',
        );

        $row = $result['reports'][0];
        $this->assertSame('IDJKT.IDBPN.IDJKT', $row['current_route']);
        $this->assertLessThan(0, $row['rob_mfo_arrival']);
        $this->assertTrue($row['is_negative_rob']);
        // ROB Awal Next should start at max(0, rob_arrival) + isi_bbm, never subtracting negative arrival
        $this->assertSame($row['isi_bbm_mfo'], $row['detail']['next_phase']['rob_mfo_start']);
        $lastNextLeg = end($row['detail']['next_phase']['legs']);
        $this->assertGreaterThanOrEqual($row['safety_stock_mfo'], $lastNextLeg['rob_mfo_after']);
    }
}
