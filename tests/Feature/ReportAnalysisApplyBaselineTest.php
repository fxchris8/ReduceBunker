<?php

namespace Tests\Feature;

use App\Models\FuelBaseline;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportAnalysisApplyBaselineTest extends TestCase
{
    private function adminUser(): User
    {
        $user = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        return $user;
    }

    private function regularUser(): User
    {
        $user = new User(['name' => 'Staff User', 'username' => 'staffUser', 'role' => 'user']);
        $user->id = 2;

        return $user;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Ensure vessel fixture exists in vessels table
        Vessel::updateOrCreate(
            ['vessel_id' => 'TST'],
            ['vessel_name' => 'TEST VESSEL', 'vc_main_power' => 1000]
        );
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->post(route('report.analysis.apply-baseline'), [
            'vessel_id' => 'TST',
        ]);

        $response->assertRedirect(route('login'));
    }

    public function test_non_admin_user_is_forbidden(): void
    {
        $response = $this->actingAs($this->regularUser())->post(route('report.analysis.apply-baseline'), [
            'vessel_id' => 'TST',
            'static_bl_me' => 300,
            'static_bl_ae' => 60,
            'bl_l_nm' => 35,
            'speed' => 11,
        ]);

        $response->assertForbidden();
    }

    public function test_validation_fails_for_missing_or_invalid_vessel(): void
    {
        $response = $this->actingAs($this->adminUser())->post(route('report.analysis.apply-baseline'), [
            'vessel_id' => 'UNKNOWN_VESSEL',
        ]);

        $response->assertSessionHasErrors('vessel_id');
    }

    public function test_admin_can_update_existing_fuel_baseline(): void
    {
        FuelBaseline::updateOrCreate(
            ['vessel_id' => 'TST'],
            [
                'static_bl_me' => 500,
                'static_bl_ae' => 100,
                'dynamic_bl_me' => 450,
                'bl_l_nm' => 45,
                'speed' => 10,
                'me_fuel_type' => 'HSD',
                'ae_fuel_type' => 'HSD',
                'density' => 850,
                'ss_multiplier_me' => 2,
                'ss_multiplier_ae' => 2,
            ]
        );

        $response = $this->actingAs($this->adminUser())->post(route('report.analysis.apply-baseline'), [
            'vessel_id' => 'TST',
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
            'static_bl_me' => 280,
            'static_bl_ae' => 55,
            'bl_l_nm' => 32,
            'speed' => 12,
            'me_fuel_type' => 'MFO',
            'ae_fuel_type' => 'HSD',
        ]);

        $response->assertRedirect(route('report.analysis', [
            'vessel_id' => 'TST',
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
        ]));
        $response->assertSessionHas('success');

        $updated = FuelBaseline::where('vessel_id', 'TST')->first();
        $this->assertNotNull($updated);
        $this->assertSame(280, $updated->static_bl_me);
        $this->assertSame(55, $updated->static_bl_ae);
        $this->assertSame(32, $updated->bl_l_nm);
        $this->assertSame(12, $updated->speed);
        $this->assertSame('MFO', $updated->me_fuel_type);
        $this->assertSame('HSD', $updated->ae_fuel_type);

        // Multipliers, density, and dynamic baseline remain untouched
        $this->assertSame(850, $updated->density);
        $this->assertSame(2, $updated->ss_multiplier_me);
        $this->assertSame(450, $updated->dynamic_bl_me);

        // Accessor consistency
        $this->assertEquals(280 * 2 * 24, $updated->ss_me);
        $this->assertEquals(55 * 2 * 24, $updated->ss_ae);
    }

    public function test_admin_creates_new_baseline_when_vessel_not_in_fuel_baselines(): void
    {
        FuelBaseline::where('vessel_id', 'TST')->delete();

        $response = $this->actingAs($this->adminUser())->post(route('report.analysis.apply-baseline'), [
            'vessel_id' => 'TST',
            'static_bl_me' => 320,
            'static_bl_ae' => 70,
            'bl_l_nm' => 40,
            'speed' => 11,
            'me_fuel_type' => 'MFO',
            'ae_fuel_type' => 'HSD',
        ]);

        $response->assertSessionHas('success');

        $created = FuelBaseline::where('vessel_id', 'TST')->first();
        $this->assertNotNull($created);
        $this->assertSame(320, $created->static_bl_me);
        $this->assertSame(70, $created->static_bl_ae);
        $this->assertSame(40, $created->bl_l_nm);
        $this->assertSame(11, $created->speed);
        $this->assertSame('MFO', $created->me_fuel_type);
        $this->assertSame('HSD', $created->ae_fuel_type);
        $this->assertSame(991, $created->density);
        $this->assertSame(0, $created->dynamic_bl_me);
    }

    public function test_button_and_modal_rendered_in_view_for_admin(): void
    {
        // Seed an at-sea report for TST
        DB::table('vessel_consumption_daily')->updateOrInsert(
            ['vessel_id' => 'TST', 'report_date' => '2026-05-01', 'session_type' => 'sea'],
            [
                'ship_speed' => 10.0,
                'steam_time' => 24.0,
                'steam_dist' => 240.0,
                'me_mfo' => 6000.0,
                'me_hsd' => 0.0,
                'ae_mfo' => 0.0,
                'ae_hsd' => 1200.0,
                'boiler_mfo' => 0.0,
                'boiler_hsd' => 0.0,
                'genset_consum_hsd' => 0.0,
                'total_rf' => 0,
            ]
        );

        $responseAdmin = $this->actingAs($this->adminUser())
            ->get(route('report.analysis', ['vessel_id' => 'TST', 'start_date' => '2026-05-01', 'end_date' => '2026-05-02']));

        $responseAdmin->assertOk();
        $responseAdmin->assertSee('Terapkan ke Baseline Management');
        $responseAdmin->assertSee('id="applyBaselineModal"', false);

        $responseUser = $this->actingAs($this->regularUser())
            ->get(route('report.analysis', ['vessel_id' => 'TST', 'start_date' => '2026-05-01', 'end_date' => '2026-05-02']));

        $responseUser->assertOk();
        $responseUser->assertDontSee('Terapkan ke Baseline Management');
        $responseUser->assertDontSee('id="applyBaselineModal"', false);
    }
}
