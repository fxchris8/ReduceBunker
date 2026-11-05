<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VesselConsumptionDaily;
use Database\Seeders\VesselSisterSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DashboardSisterAnalysisTest extends TestCase
{
    use DatabaseTransactions;

    private function adminUser(): User
    {
        $user = new User([
            'name' => 'Admin Dashboard Sister',
            'username' => 'adminDashSister',
            'role' => 'admin',
        ]);
        $user->id = 910;

        return $user;
    }

    private function regularUser(): User
    {
        $user = new User([
            'name' => 'Staff Dashboard Sister',
            'username' => 'staffDashSister',
            'role' => 'user',
        ]);
        $user->id = 911;

        return $user;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(VesselSisterSeeder::class);

        // Clear any existing test records in July-August 2026 to keep assertions deterministic
        VesselConsumptionDaily::whereBetween('report_date', ['2026-01-01', '2026-08-31'])->delete();
    }

    public function test_dashboard_renders_sister_ship_analysis_tab_and_calculates_metrics_deviations_and_ytd_trends(): void
    {
        // Tipe 1 vessels: AKA, DER, FOR, MAG
        // 1. July 2026 data for AKA (for YTD trend verification)
        VesselConsumptionDaily::create([
            'report_date' => '2026-07-15',
            'vessel_id' => 'AKA',
            'session_type' => 'sea',
            'me_mfo' => 5000,
            'me_hsd' => 0,
            'ae_mfo' => 500,
            'ae_hsd' => 300,
            'boiler_mfo' => 200,
            'boiler_hsd' => 0,
            'genset_consum_hsd' => 100,
            'steam_time' => 20,
            'steam_dist' => 200,
        ]);

        // 2. August 2026 data for AKA (Higher consumption in Tipe 1)
        VesselConsumptionDaily::create([
            'report_date' => '2026-08-10',
            'vessel_id' => 'AKA',
            'session_type' => 'sea',
            'me_mfo' => 6000,
            'me_hsd' => 0,
            'ae_mfo' => 600,
            'ae_hsd' => 400,
            'boiler_mfo' => 0,
            'boiler_hsd' => 0,
            'genset_consum_hsd' => 0,
            'steam_time' => 20,
            'steam_dist' => 200,
        ]);

        // 3. August 2026 data for DER (Lower consumption in Tipe 1)
        VesselConsumptionDaily::create([
            'report_date' => '2026-08-10',
            'vessel_id' => 'DER',
            'session_type' => 'sea',
            'me_mfo' => 4000,
            'me_hsd' => 0,
            'ae_mfo' => 400,
            'ae_hsd' => 200,
            'boiler_mfo' => 0,
            'boiler_hsd' => 0,
            'genset_consum_hsd' => 0,
            'steam_time' => 20,
            'steam_dist' => 200,
        ]);

        // 4. August 2026 data for Non Sister Ship (ODI)
        VesselConsumptionDaily::create([
            'report_date' => '2026-08-12',
            'vessel_id' => 'ODI',
            'session_type' => 'sea',
            'me_mfo' => 3000,
            'me_hsd' => 100,
            'ae_mfo' => 0,
            'ae_hsd' => 250,
            'boiler_mfo' => 0,
            'boiler_hsd' => 0,
            'genset_consum_hsd' => 0,
            'steam_time' => 15,
            'steam_dist' => 150,
        ]);

        $response = $this->actingAs($this->regularUser())
            ->get(route('dashboard', [
                'report_month' => '2026-08',
                'tab' => 'sister',
            ]));

        $response->assertOk()
            ->assertSee('Analisis Sister Ship')
            ->assertSee('Pilih Tipe Sister Ship')
            ->assertSee('Konsumsi MFO per Kapal')
            ->assertSee('Konsumsi HSD per Kapal')
            ->assertDontSee('Overview Komparasi Antar-Tipe Sister')
            ->assertViewHas('activeTab', 'sister')
            ->assertViewHas('sisterAnalysisData');

        $sisterData = $response->viewData('sisterAnalysisData');

        // KPI checks: Sister vs Non-Sister separation
        $this->assertSame(15, $sisterData['kpi']['total_sister_types']);
        $this->assertSame(1, $sisterData['kpi']['active_sister_types']);
        $this->assertSame(2, $sisterData['kpi']['active_sister_vessels']);
        // AKA MFO (6600) + DER MFO (4400) = 11000
        $this->assertEqualsWithDelta(11000.0, $sisterData['kpi']['sister_total_mfo'], 0.01);
        // AKA HSD (400) + DER HSD (200) = 600
        $this->assertEqualsWithDelta(600.0, $sisterData['kpi']['sister_total_hsd'], 0.01);
        // Non-Sister ODI MFO = 3000, HSD = 350
        $this->assertEqualsWithDelta(3000.0, $sisterData['kpi']['non_sister_total_mfo'], 0.01);
        $this->assertEqualsWithDelta(350.0, $sisterData['kpi']['non_sister_total_hsd'], 0.01);

        $typesByName = collect($sisterData['types'])->keyBy('name');
        $tipe1 = $typesByName->get('Tipe 1');
        $this->assertNotNull($tipe1);
        $this->assertSame(4, $tipe1['vessel_count']);
        $this->assertSame(2, $tipe1['active_vessel_count']);

        // Tipe 1 Totals & Averages (across 2 active vessels: AKA & DER)
        $this->assertEqualsWithDelta(11000.0, $tipe1['totals']['total_mfo'], 0.01);
        $this->assertEqualsWithDelta(5500.0, $tipe1['averages']['total_mfo'], 0.01);
        // AKA avg_l_nm = 6000/200 = 30, DER avg_l_nm = 4000/200 = 20 -> Group avg_l_nm = 25.0
        $this->assertEqualsWithDelta(25.0, $tipe1['averages']['avg_l_nm'], 0.01);
        // AKA avg_me_per_hour = 6000/20 = 300, DER avg_me_per_hour = 4000/20 = 200 -> Group avg_me_per_hour = 250.0
        $this->assertEqualsWithDelta(250.0, $tipe1['averages']['avg_me_per_hour'], 0.01);

        $vesselsByCode = collect($tipe1['vessels'])->keyBy('vessel_id');

        // AKA is +20% above Tipe 1 average for total_mfo (6600 vs 5500) and avg_l_nm (30 vs 25)
        $this->assertEqualsWithDelta(20.0, $vesselsByCode['AKA']['deviations']['total_mfo'], 0.1);
        $this->assertEqualsWithDelta(20.0, $vesselsByCode['AKA']['deviations']['avg_l_nm'], 0.1);

        // DER is -20% below Tipe 1 average for total_mfo (4400 vs 5500) and avg_l_nm (20 vs 25)
        $this->assertEqualsWithDelta(-20.0, $vesselsByCode['DER']['deviations']['total_mfo'], 0.1);
        $this->assertEqualsWithDelta(-20.0, $vesselsByCode['DER']['deviations']['avg_l_nm'], 0.1);

        // FOR has no data in August 2026 -> deviation is null
        $this->assertFalse($vesselsByCode['FOR']['has_data']);
        $this->assertNull($vesselsByCode['FOR']['deviations']['total_mfo']);

        // YTD series check: July is index 6 (7th month), August is index 7 (8th month)
        $this->assertCount(8, $sisterData['ytd_labels']);
        $this->assertEqualsWithDelta(5700.0, $vesselsByCode['AKA']['ytd']['mfo'][6], 0.01);
        $this->assertEqualsWithDelta(6600.0, $vesselsByCode['AKA']['ytd']['mfo'][7], 0.01);
        $this->assertEqualsWithDelta(5500.0, $tipe1['ytd_group']['avg']['mfo'][7], 0.01);
    }

    public function test_updating_daily_detail_returns_refreshed_sister_analysis_data(): void
    {
        VesselConsumptionDaily::create([
            'report_date' => '2026-08-10',
            'vessel_id' => 'AKA',
            'session_type' => 'sea',
            'me_mfo' => 5000,
            'me_hsd' => 0,
            'ae_mfo' => 500,
            'ae_hsd' => 200,
            'boiler_mfo' => 0,
            'boiler_hsd' => 0,
            'genset_consum_hsd' => 0,
            'steam_time' => 20,
            'steam_dist' => 200,
        ]);

        $response = $this->actingAs($this->adminUser())
            ->postJson(route('dashboard.daily-detail.update'), [
                'vessel_id' => 'AKA',
                'report_date' => '2026-08-10',
                'session_type' => 'sea',
                'report_month' => '2026-08',
                'me_mfo' => 7000,
                'me_hsd' => 0,
                'ae_mfo' => 500,
                'ae_hsd' => 200,
                'boiler_hsd' => 0,
                'boiler_mfo' => 0,
                'genset_consum_hsd' => 0,
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'sister_analysis_data' => [
                    'kpi',
                    'types',
                    'ytd_labels',
                ],
            ]);

        $this->assertEqualsWithDelta(
            7500.0,
            (float) $response->json('sister_analysis_data.kpi.sister_total_mfo'),
            0.01
        );
    }
}
