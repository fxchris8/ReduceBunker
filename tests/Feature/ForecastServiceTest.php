<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ForecastService;
use Illuminate\Support\Facades\Http;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class ForecastServiceTest extends TestCase
{
    use SeedsMaritimeFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearMaritimeFixtures();
        $this->seedForecastFixtures();
    }

    protected function tearDown(): void
    {
        $this->clearMaritimeFixtures();
        parent::tearDown();
    }

    private function seedForecastFixtures(): void
    {

        foreach ([
            ['2026-01-10', '2026-01-12', 'HAY-forecast-jan'],
            ['2026-03-10', '2026-03-12', 'HAY-forecast-mar'],
            ['2026-05-10', '2026-05-12', 'HAY-forecast-may'],
        ] as [$departed, $arrived, $sourceKey]) {
            $this->fixtureVoyage([
                'source_key' => $sourceKey,
                'vessel_id' => 'HAY',
                'departure_port' => 'MERAUKE',
                'destination' => 'TIMIKA',
                'departure_at' => $departed.' 08:00:00',
                'arrival_at' => $arrived.' 08:00:00',
                'arrival_payload' => [
                    'M/E MFO CONSUMPTION AT SEA' => '700',
                    'A/E MFO CONSUMPTION AT SEA' => '300',
                    'BOILER HSD CONSUMPTION AT SEA' => '500',
                ],
                'departure_payload' => [],
            ]);
        }

        $this->fixtureVoyage([
            'source_key' => 'RET-forecast-past',
            'vessel_id' => 'RET',
            'departure_port' => 'BANJARMASIN',
            'destination' => 'SURABAYA',
            'departure_at' => '2026-02-01 08:00:00',
            'arrival_at' => '2026-02-03 08:00:00',
            'arrival_payload' => [
                'M/E MFO CONSUMPTION AT SEA' => '700',
                'A/E MFO CONSUMPTION AT SEA' => '300',
                'BOILER HSD CONSUMPTION AT SEA' => '500',
            ],
            'departure_payload' => [],
        ]);
        // Tanggal relatif: voyage ini hanya boleh terbuang selama masih di masa depan.
        $this->fixtureVoyage([
            'source_key' => 'RET-forecast-future',
            'vessel_id' => 'RET',
            'departure_port' => 'BANJARMASIN',
            'destination' => 'SURABAYA',
            'departure_at' => now()->addDay()->toDateTimeString(),
            'arrival_at' => now()->addDays(3)->toDateTimeString(),
            'arrival_payload' => [
                'M/E MFO CONSUMPTION AT SEA' => '700',
                'A/E MFO CONSUMPTION AT SEA' => '300',
                'BOILER HSD CONSUMPTION AT SEA' => '500',
            ],
            'departure_payload' => [],
        ]);
    }
    public function test_it_sends_normalized_prediction_payload_to_forecast_service(): void
    {
        config(['services.forecast.url' => 'http://forecast:8000']);
        Http::fake([
            'http://forecast:8000/predict' => Http::response([
                'duration_hours' => ['p10' => 20, 'p50' => 24, 'p90' => 30],
                'total_mfo' => ['p10' => 100, 'p50' => 120, 'p90' => 150],
                'total_hsd' => ['p10' => 20, 'p50' => 25, 'p90' => 30],
            ]),
        ]);

        $result = app(ForecastService::class)->predict([
            'vessel_id' => 'KM TEST',
            'departure_port' => 'MAKASSAR',
            'destination' => 'TIMIKA',
            'distance_nm' => 1087,
            'month' => 9,
        ]);

        $this->assertSame(150, $result['total_mfo']['p90']);
        Http::assertSent(fn ($request) => $request->url() === 'http://forecast:8000/predict'
            && $request['departure_port'] === 'MAKASSAR'
            && $request['destination'] === 'TIMIKA');
    }

    public function test_forecast_result_shows_historical_engine_reference(): void
    {
        config(['services.forecast.url' => 'http://forecast:8000']);
        Http::fake([
            'http://forecast:8000/predict' => Http::response([
                'basis' => 'kapal + rute', 'basis_samples' => 5, 'distance_warning' => false,
                'typical_distance_nm' => 500, 'purchase_ready' => false,
                'duration_hours' => ['p10' => 20, 'p50' => 24, 'p90' => 30],
                'total_mfo' => ['p10' => 100, 'p50' => 120, 'p90' => 150],
                'total_hsd' => ['p10' => 20, 'p50' => 25, 'p90' => 30],
                'metadata' => [
                    'validation_rows' => 10, 'validated_from' => '2026-01-01', 'validated_until' => '2026-02-01',
                    'metrics' => [
                        'total_mfo' => ['wape' => 50.0, 'p10_p90_coverage' => 80.0, 'p90_upper_coverage' => 85.0],
                        'total_hsd' => ['wape' => 40.0, 'p10_p90_coverage' => 82.0, 'p90_upper_coverage' => 88.0],
                        'duration_hours' => ['wape' => 45.0],
                    ],
                    'source_counts' => ['excel' => 10],
                ],
            ]),
            'http://forecast:8000/predict-daily' => Http::response([
                'mfo' => ['p10' => 1, 'p50' => 2, 'p90' => 3],
                'hsd' => ['p10' => 1, 'p50' => 2, 'p90' => 3],
            ]),
        ]);
        $user = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        $this->actingAs($user)->post('/forecasting', [
            'vessel_id' => 'HAY', 'departure_port' => 'MERAUKE', 'destination' => 'TIMIKA',
            'distance_nm' => 500, 'planned_speed' => 12,
        ])->assertOk()->assertSee('Acuan historis')->assertSee('rata-rata');
    }

    public function test_forecast_engine_reference_excludes_future_voyages(): void
    {
        config(['services.forecast.url' => 'http://forecast:8000']);
        Http::fake([
            'http://forecast:8000/predict' => Http::response([
                'basis' => 'kapal + rute', 'basis_samples' => 5, 'distance_warning' => false,
                'typical_distance_nm' => 500, 'purchase_ready' => false,
                'duration_hours' => ['p10' => 20, 'p50' => 24, 'p90' => 30],
                'total_mfo' => ['p10' => 100, 'p50' => 120, 'p90' => 150],
                'total_hsd' => ['p10' => 20, 'p50' => 25, 'p90' => 30],
                'metadata' => [
                    'validation_rows' => 10, 'validated_from' => '2026-01-01', 'validated_until' => '2026-02-01',
                    'metrics' => [
                        'total_mfo' => ['wape' => 50.0, 'p10_p90_coverage' => 80.0, 'p90_upper_coverage' => 85.0],
                        'total_hsd' => ['wape' => 40.0, 'p10_p90_coverage' => 82.0, 'p90_upper_coverage' => 88.0],
                        'duration_hours' => ['wape' => 45.0],
                    ],
                    'source_counts' => ['excel' => 10],
                ],
            ]),
        ]);
        $user = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        // RET BANJARMASIN→SURABAYA: 2 voyage berpayload, 1 di antaranya future → acuan memakai 1.
        $this->actingAs($user)->post('/forecasting', [
            'vessel_id' => 'RET', 'departure_port' => 'BANJARMASIN', 'destination' => 'SURABAYA',
            'distance_nm' => 500, 'planned_speed' => 12,
        ])->assertOk()->assertSee('1 voyage');
    }

    public function test_forecast_engine_reference_shown_when_daily_predict_fails(): void
    {
        config(['services.forecast.url' => 'http://forecast:8000']);
        Http::fake([
            'http://forecast:8000/predict' => Http::response([
                'basis' => 'kapal + rute', 'basis_samples' => 5, 'distance_warning' => false,
                'typical_distance_nm' => 500, 'purchase_ready' => false,
                'duration_hours' => ['p10' => 20, 'p50' => 24, 'p90' => 30],
                'total_mfo' => ['p10' => 100, 'p50' => 120, 'p90' => 150],
                'total_hsd' => ['p10' => 20, 'p50' => 25, 'p90' => 30],
                'metadata' => [
                    'validation_rows' => 10, 'validated_from' => '2026-01-01', 'validated_until' => '2026-02-01',
                    'metrics' => [
                        'total_mfo' => ['wape' => 50.0, 'p10_p90_coverage' => 80.0, 'p90_upper_coverage' => 85.0],
                        'total_hsd' => ['wape' => 40.0, 'p10_p90_coverage' => 82.0, 'p90_upper_coverage' => 88.0],
                        'duration_hours' => ['wape' => 45.0],
                    ],
                    'source_counts' => ['excel' => 10],
                ],
            ]),
        ]);
        $user = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        // predict-daily tidak di-fake (gagal) → referensi historis yang independen tetap tampil.
        $this->actingAs($user)->post('/forecasting', [
            'vessel_id' => 'HAY', 'departure_port' => 'MERAUKE', 'destination' => 'TIMIKA',
            'distance_nm' => 500, 'planned_speed' => 12,
        ])->assertOk()->assertSee('Acuan historis');
    }
}
