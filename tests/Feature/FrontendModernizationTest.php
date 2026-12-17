<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class FrontendModernizationTest extends TestCase
{
    use DatabaseTransactions;

    private function regularUser(): User
    {
        $user = new User([
            'name' => 'Staff Frontend Test',
            'username' => 'staffFrontendTest',
            'role' => 'user',
        ]);
        $user->id = 920;

        return $user;
    }

    public function test_dashboard_renders_modern_popover_month_picker_external_js_and_sri_assets(): void
    {
        $response = $this->actingAs($this->regularUser())
            ->get(route('dashboard', ['report_month' => '2026-08']))
            ->assertOk();

        $response->assertSee('id="report_month" name="report_month" value="2026-08"', false)
            ->assertSee('id="report_month_trigger"', false)
            ->assertSee('popovertarget="dashboard-month-picker"', false)
            ->assertSee('id="dashboard-month-picker"', false)
            ->assertSee('popover="auto"', false)
            ->assertSee('window.__DASHBOARD_CONFIG__ =', false)
            ->assertSee('chart.js@4.4.7/dist/chart.umd.min.js', false)
            ->assertSee('integrity="sha384-vsrfeLOOY6KuIYKDlmVH5UiBmgIdB1oEf7p01YgWHuqmOHfZr374+odEv96n9tNC"', false)
            ->assertSee('/js/dashboard.js?v=', false)
            ->assertSee('name="referrer" content="strict-origin-when-cross-origin"', false)
            ->assertSee('id="app-sidebar"', false)
            ->assertSee('id="sidebarToggleBtn"', false)
            ->assertSee('id="main-content"', false)
            ->assertDontSee('jquery-3.6.0.min.js', false)
            ->assertDontSee('beforeunload', false)
            ->assertDontSee('handleModalScroll', false);

        $html = $response->getContent();
        $chartPos = strpos($html, 'chart.js@4.4.7/dist/chart.umd.min.js');
        $dashboardJsPos = strpos($html, '/js/dashboard.js?v=');
        $alpinePos = strpos($html, 'alpinejs@3.14.8/dist/cdn.min.js');

        $this->assertNotFalse($chartPos);
        $this->assertNotFalse($dashboardJsPos);
        $this->assertNotFalse($alpinePos);
        $this->assertLessThan($dashboardJsPos, $chartPos, 'Chart.js must load before dashboard.js');
        $this->assertLessThan($alpinePos, $dashboardJsPos, 'dashboard.js must load before Alpine.js starts');
    }

    public function test_report_analysis_pages_render_native_dialogs_popovers_and_accordions(): void
    {
        $this->actingAs($this->regularUser())
            ->get('/report-analysis')
            ->assertOk()
            ->assertSee('<dialog id="analysisGuideModal"', false)
            ->assertSee('closedby="any"', false)
            ->assertSee('command="show-modal"', false)
            ->assertSee('commandfor="analysisGuideModal"', false)
            ->assertSee('command="close"', false);

        $this->actingAs($this->regularUser())
            ->get('/report-analysis/checks')
            ->assertOk()
            ->assertSee('<dialog id="checksGuideModal"', false)
            ->assertSee('closedby="any"', false)
            ->assertSee('modern-accordion', false)
            ->assertSee('/js/report-analysis.js?v=', false);

        $this->actingAs($this->regularUser())
            ->get('/report-analysis/data')
            ->assertOk()
            ->assertSee('<dialog id="dataGuideModal"', false)
            ->assertSee('closedby="any"', false)
            ->assertSee('/js/report-analysis.js?v=', false);
    }

    public function test_standardized_modules_load_external_deferred_scripts_without_inline_handlers(): void
    {
        $routes = [
            route('fuel-baseline.index') => '/js/fuel-baselines.js?v=',
            route('vessel-sisters.index') => '/js/vessel-sisters.js?v=',
            route('refueling-planning.index') => '/js/refueling-planning.js?v=',
            route('baseline-analysis.index') => '/js/baseline-analysis.js?v=',
        ];

        foreach ($routes as $url => $expectedScript) {
            $this->actingAs($this->regularUser())
                ->get($url)
                ->assertOk()
                ->assertSee($expectedScript, false)
                ->assertDontSee('onclick=', false)
                ->assertDontSee('onchange=', false)
                ->assertDontSee('onsubmit=', false);
        }

        $baselineIndex = $this->actingAs($this->regularUser())
            ->get(route('baseline-analysis.index'))
            ->assertOk()
            ->assertSee('id="loader" class="fixed inset-0 z-50 flex hidden flex-col items-center justify-center', false)
            ->assertSee('border-t-brand-600', false)
            ->assertDontSee('border-t-sky-600', false);

        if (preg_match('#href="([^"]*baseline-analysis/[^"]+)"#', $baselineIndex->getContent(), $detailMatch)) {
            $detailHtml = $this->actingAs($this->regularUser())
                ->get(html_entity_decode($detailMatch[1], ENT_QUOTES))
                ->assertOk()
                ->assertSee('id="baseline-detail-config"', false)
                ->assertSee('/js/baseline-analysis.js?v=', false)
                ->getContent();

            $this->assertDoesNotMatchRegularExpression('/"(?:x|y)(?:Min|Max)":"[^"]+"/', $detailHtml);
        }

        foreach (glob(public_path('js/*.js')) ?: [] as $jsFile) {
            $source = (string) file_get_contents($jsFile);
            $this->assertDoesNotMatchRegularExpression(
                '/Array\.from\([^)]*childNodes\s*,/',
                $source,
                basename($jsFile).' must snapshot childNodes before calling adoptNode'
            );
        }
    }

    public function test_login_page_uses_shared_tailwind_stylesheet_without_inline_styles(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('/css/tailwind.css?v=', false)
            ->assertSee('bg-brand-600', false)
            ->assertDontSee('<style>', false);
    }

    public function test_report_analysis_info_component_generates_unique_popover_ids(): void
    {
        $html = Blade::render(
            '<x-report-analysis.info label="pertama" text="Isi pertama" />'
            .'<x-report-analysis.info label="dilewati" text="Isi dilewati" />'
        );

        preg_match_all('/popovertarget="([^"]+)"/', $html, $targets);
        preg_match_all('/id="(maritime-info-[^"]+)"/', $html, $ids);

        $this->assertCount(2, $targets[1]);
        $this->assertSame($targets[1], $ids[1]);
        $this->assertCount(2, array_unique($ids[1]), 'Every info popover must have a unique ID');
    }
}
