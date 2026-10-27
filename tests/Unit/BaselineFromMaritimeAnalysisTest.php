<?php

namespace Tests\Unit;

use App\Services\AtSeaAssessment;
use App\Services\BaselineFromMaritimeAnalysis;
use App\Services\VesselPassages;
use PHPUnit\Framework\TestCase;

class BaselineFromMaritimeAnalysisTest extends TestCase
{
    private BaselineFromMaritimeAnalysis $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new BaselineFromMaritimeAnalysis($this->createMock(VesselPassages::class));
    }

    public function test_extracts_metrics_for_mfo_vessel(): void
    {
        $headline = [
            'speed' => 9.94,
            'rates' => [
                'per_nm' => [
                    'me' => 32.4,
                    'total' => 35.2,
                    'me_mfo_l' => 20000.0,
                    'me_hsd_l' => 500.0,
                ],
                'per_24h' => [
                    'hours' => 100.0,
                    'parts' => [
                        'me' => 6000.0, // 6000 / 24 = 250 L/h
                        'ae' => 240.0,  // 240 / 24 = 10 L/h
                    ],
                ],
                'per_day' => [
                    'parts' => [
                        'ae' => 1200.0, // 1200 / 24 = 50 L/h
                    ],
                ],
            ],
        ];

        $metrics = $this->service->extractMetrics($headline);

        $this->assertSame(10, $metrics['speed']);
        $this->assertSame(32, $metrics['blNm']);
        $this->assertSame(250, $metrics['mePerHour']);
        // AE: (1200 + 240) / 24 = 1440 / 24 = 60
        $this->assertSame(60, $metrics['aePerHour']);
        $this->assertSame('MFO', $metrics['meFuelType']);
        $this->assertSame('HSD', $metrics['aeFuelType']);
    }

    public function test_extracts_metrics_for_hsd_vessel(): void
    {
        $headline = [
            'speed' => 11.8,
            'rates' => [
                'per_nm' => [
                    'me' => 24.6,
                    'total' => 26.1,
                    'me_mfo_l' => 0.0,
                    'me_hsd_l' => 10000.0,
                ],
                'per_24h' => [
                    'hours' => 50.0,
                    'parts' => [
                        'me' => 0.0,
                        'ae' => 0.0,
                    ],
                ],
                'per_day' => [
                    'parts' => [
                        'ae' => 960.0, // 960 / 24 = 40 L/h
                    ],
                ],
            ],
        ];

        $rows = [
            [
                'fuel_ok' => true,
                'hours_ok' => true,
                'hours' => 50.0,
                'fuel_me_mfo' => 0.0,
                'fuel_me_hsd' => 10000.0, // 10000 / 50 = 200 L/h
                'fuel_ae_mfo' => 0.0,
                'fuel_ae_hsd' => 2000.0,
            ],
        ];

        $metrics = $this->service->extractMetrics($headline, $rows);

        $this->assertSame(12, $metrics['speed']);
        $this->assertSame(25, $metrics['blNm']);
        $this->assertSame(200, $metrics['mePerHour']);
        $this->assertSame(40, $metrics['aePerHour']);
        $this->assertSame('HSD', $metrics['meFuelType']);
        $this->assertSame('HSD', $metrics['aeFuelType']);
    }

    public function test_handles_empty_or_zero_values_safely(): void
    {
        $headline = [
            'speed' => null,
            'rates' => [
                'per_nm' => ['me' => null, 'total' => null, 'me_mfo_l' => 0.0, 'me_hsd_l' => 0.0],
                'per_24h' => ['hours' => 0.0, 'parts' => ['me' => 0.0, 'ae' => 0.0]],
                'per_day' => ['parts' => ['ae' => 0.0]],
            ],
        ];

        $metrics = $this->service->extractMetrics($headline, []);

        $this->assertNull($metrics['speed']);
        $this->assertNull($metrics['blNm']);
        $this->assertNull($metrics['mePerHour']);
        $this->assertNull($metrics['aePerHour']);
    }
}
