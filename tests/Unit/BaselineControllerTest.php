<?php

namespace Tests\Unit;

use App\Http\Controllers\BaselineController;
use App\Http\Controllers\ConsumptionController;
use Illuminate\Support\Collection;
use ReflectionMethod;
use Tests\TestCase;

class BaselineControllerTest extends TestCase
{
    public function test_baseline_controller_has_no_top_level_set_time_limit_side_effect(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/BaselineController.php'));
        $this->assertIsString($source);

        $classPos = strpos($source, 'class BaselineController');
        $this->assertNotFalse($classPos);

        $header = substr($source, 0, $classPos);
        $this->assertStringNotContainsString('set_time_limit', $header);
    }

    public function test_polyfit_quadratic_computes_exact_coefficients(): void
    {
        $controller = new BaselineController;
        $method = new ReflectionMethod($controller, 'polyfitQuadratic');

        $x = [1, 2, 3, 4];
        $y = [10, 19, 32, 49]; // y = 2x^2 + 3x + 5

        $coeff = $method->invoke($controller, $x, $y);

        $this->assertEqualsWithDelta(2.0, $coeff[0], 1e-9);
        $this->assertEqualsWithDelta(3.0, $coeff[1], 1e-9);
        $this->assertEqualsWithDelta(5.0, $coeff[2], 1e-9);
    }

    public function test_polyfit_quadratic_returns_zero_coefficients_when_fewer_than_three_points(): void
    {
        $controller = new BaselineController;
        $method = new ReflectionMethod($controller, 'polyfitQuadratic');

        $this->assertSame([0, 0, 0], $method->invoke($controller, [1, 2], [5, 10]));
    }

    public function test_consumption_controller_reorder_report_has_explicit_public_visibility(): void
    {
        $method = new ReflectionMethod(ConsumptionController::class, 'reorderReport');
        $this->assertTrue($method->isPublic());

        $controller = new ConsumptionController;
        $ordered = $controller->reorderReport([
            'vesselid' => 'HSA',
            'steam_dist' => '100',
            'me_mfo' => '500',
            'me_hsd' => '0',
        ], new Collection);

        $this->assertSame('HSA', $ordered['Vessel ID']);
        $this->assertSame(5.0, $ordered['L/NM']);
    }
}
