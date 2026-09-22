<?php

namespace Tests\Feature;

use App\Services\ForecastService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ForecastServiceTest extends TestCase
{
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
}
