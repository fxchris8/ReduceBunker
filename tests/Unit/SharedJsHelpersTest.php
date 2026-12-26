<?php

namespace Tests\Unit;

use Tests\TestCase;

class SharedJsHelpersTest extends TestCase
{
    public function test_layout_loads_shared_app_helpers_before_page_scripts(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));
        $this->assertIsString($layout);

        $helpersPos = strpos($layout, "asset('js/app-helpers.js')");
        $stackPos = strpos($layout, "@stack('scripts')");

        $this->assertNotFalse($helpersPos, 'layouts/app.blade.php must load public/js/app-helpers.js');
        $this->assertNotFalse($stackPos, 'layouts/app.blade.php must contain @stack(\'scripts\')');
        $this->assertLessThan($stackPos, $helpersPos, 'app-helpers.js must be queued before @stack(\'scripts\')');
    }

    public function test_shared_app_helpers_exposes_expected_api_and_uses_native_show_modal(): void
    {
        $source = file_get_contents(public_path('js/app-helpers.js'));
        $this->assertIsString($source);

        $this->assertStringContainsString('window.AppHelpers = Object.freeze(', $source);
        $this->assertStringContainsString('dialog.showModal()', $source);
        $this->assertStringContainsString('dialog.close()', $source);
        $this->assertStringNotContainsString("setAttribute('open'", $source);
    }

    public function test_page_scripts_use_shared_helpers_without_redeclaring_dialog_or_dom_builders(): void
    {
        $pageScripts = [
            'vessel-sisters.js',
            'fuel-baselines.js',
            'refueling-planning.js',
            'consumption.js',
        ];

        foreach ($pageScripts as $filename) {
            $source = file_get_contents(public_path('js/'.$filename));
            $this->assertIsString($source);
            $this->assertStringContainsString('window.AppHelpers', $source, "{$filename} should consume window.AppHelpers");
            $this->assertStringNotContainsString('function openDialog(', $source, "{$filename} must not redeclare openDialog()");
            $this->assertStringNotContainsString('function closeDialog(', $source, "{$filename} must not redeclare closeDialog()");
            $this->assertStringNotContainsString('function el(', $source, "{$filename} must not redeclare el()");
        }
    }
}
