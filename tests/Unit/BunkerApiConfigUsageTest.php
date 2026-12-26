<?php

namespace Tests\Unit;

use App\Http\Controllers\PlanningController;
use App\Services\RefuelingPlanningCalculator;
use App\Services\RefuelingPlanningExport;
use App\Services\RefuelingPlanningMetrics;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class BunkerApiConfigUsageTest extends TestCase
{
    public function test_planning_controller_uses_configured_bunker_api_base_url_and_trims_trailing_slash(): void
    {
        Cache::flush();
        config(['services.bunker_api.base_url' => 'https://bunker-custom.test///']);

        Http::fake([
            'https://bunker-custom.test/get-data-dvs*' => Http::response([
                'data' => [
                    ['vesselid' => 'HSA', 'etb' => '26/12/2026 08:00'],
                ],
            ], 200),
        ]);

        $controller = new PlanningController(
            $this->createMock(RefuelingPlanningMetrics::class),
            $this->createMock(RefuelingPlanningCalculator::class),
            $this->createMock(RefuelingPlanningExport::class),
        );

        $method = new ReflectionMethod($controller, 'fetchPlanningApiData');
        $result = $method->invoke($controller, '/get-data-dvs', ['tanggal_awal' => '26/12/2026'], 'DVS', 60);

        $this->assertCount(1, $result);
        $this->assertSame('HSA', $result[0]['vesselid']);

        Http::assertSent(static function (Request $request): bool {
            return $request->url() === 'https://bunker-custom.test/get-data-dvs';
        });
    }

    public function test_planning_controller_throws_runtime_exception_when_configured_api_fails(): void
    {
        Cache::flush();
        config(['services.bunker_api.base_url' => 'https://bunker-custom.test']);

        Http::fake([
            'https://bunker-custom.test/get-data-dvs*' => Http::response(['message' => 'error'], 503),
        ]);

        $controller = new PlanningController(
            $this->createMock(RefuelingPlanningMetrics::class),
            $this->createMock(RefuelingPlanningCalculator::class),
            $this->createMock(RefuelingPlanningExport::class),
        );

        $method = new ReflectionMethod($controller, 'fetchPlanningApiData');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gagal ambil data API DVS (status: 503)');

        $method->invoke($controller, '/get-data-dvs', ['tanggal_awal' => '27/12/2026'], 'DVS', 60);
    }

    public function test_controllers_do_not_hardcode_ramiris_base_url(): void
    {
        $controllers = [
            app_path('Http/Controllers/FuelBaselineController.php'),
            app_path('Http/Controllers/ConsumptionController.php'),
            app_path('Http/Controllers/PlanningController.php'),
        ];

        foreach ($controllers as $path) {
            $contents = file_get_contents($path);
            $this->assertIsString($contents);
            $this->assertStringNotContainsString('ramiris.spil.co.id', $contents, "Hardcoded URL found in {$path}");
            $this->assertStringContainsString("config('services.bunker_api.base_url')", $contents, "Missing config lookup in {$path}");
        }
    }
}
