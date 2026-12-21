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

        // Monthly Summary YTD Chart Data checks (vessel counts & metrics per month)
        $ytdChartData = $response->viewData('ytdChartData');
        $this->assertCount(8, $ytdChartData['labels']);
        $this->assertSame(0, $ytdChartData['vessel_counts'][0]);
        $this->assertSame(1, $ytdChartData['vessel_counts'][6]); // July: AKA
        $this->assertSame(3, $ytdChartData['vessel_counts'][7]); // August: AKA, DER, ODI

        $this->assertEqualsWithDelta(5700.0, $ytdChartData['metrics']['mfo'][6], 0.01);
        $this->assertEqualsWithDelta(14000.0, $ytdChartData['metrics']['mfo'][7], 0.01);
        $this->assertEqualsWithDelta(950.0, $ytdChartData['metrics']['hsd'][7], 0.01);
        $this->assertEqualsWithDelta(13000.0, $ytdChartData['metrics']['me_mfo'][7], 0.01);
        $this->assertEqualsWithDelta(1000.0, $ytdChartData['metrics']['ae_mfo'][7], 0.01);
        $this->assertEqualsWithDelta(200.0, $ytdChartData['metrics']['boiler_mfo'][6], 0.01);
        $this->assertEqualsWithDelta(100.0, $ytdChartData['metrics']['genset_consum_hsd'][6], 0.01);
        $this->assertEqualsWithDelta(250.0, $ytdChartData['metrics']['avg_me_per_hour'][6], 0.01);
        $this->assertEqualsWithDelta(900.0, $ytdChartData['metrics']['avg_ae_per_day'][6], 0.01);
        $this->assertEqualsWithDelta(25.0, $ytdChartData['metrics']['avg_l_nm'][6], 0.01);

        // Top vessel data includes full vessel_name
        $topVesselData = $response->viewData('topVesselData');
        $this->assertSame('AKA', $topVesselData['mfo'][0]['vessel_id']);
        $this->assertSame('AKASHIA', $topVesselData['mfo'][0]['vessel_name']);
    }

    public function test_ongoing_month_sets_partial_flag_cutoff_label_and_projection(): void
    {
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 11, 17, 14, 0, 0, 'Asia/Jakarta'));

        try {
            VesselConsumptionDaily::whereBetween('report_date', ['2026-11-01', '2026-11-30'])->delete();
            VesselConsumptionDaily::create([
                'report_date' => '2026-11-15',
                'vessel_id' => 'AKA',
                'session_type' => 'sea',
                'me_mfo' => 3000,
                'me_hsd' => 0,
                'ae_mfo' => 0,
                'ae_hsd' => 300,
                'boiler_mfo' => 0,
                'boiler_hsd' => 0,
                'genset_consum_hsd' => 0,
                'steam_time' => 15,
                'steam_dist' => 150,
            ]);

            $response = $this->actingAs($this->regularUser())
                ->get(route('dashboard', ['report_month' => '2026-11']));

            $response->assertOk()->assertViewHas('ytdChartData');

            $ytdChartData = $response->viewData('ytdChartData');
            $novIdx = 10; // November (0-indexed)
            $this->assertTrue($ytdChartData['partial_flags'][$novIdx]);
            $this->assertSame('s/d 15 Nov', $ytdChartData['cutoff_labels'][$novIdx]);
            // 3000 * (30 / 15) = 6000
            $this->assertEqualsWithDelta(6000.0, $ytdChartData['projected_metrics']['mfo'][$novIdx], 0.01);
            $this->assertNull($ytdChartData['projected_metrics']['avg_l_nm'][$novIdx]);
        } finally {
            \Carbon\Carbon::setTestNow();
        }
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
                'ytd_chart_data' => [
                    'year',
                    'labels',
                    'vessel_counts',
                    'metrics',
                ],
                'sister_analysis_data' => [
                    'kpi',
                    'types',
                    'ytd_labels',
                ],
            ]);

        $this->assertSame(1, $response->json('ytd_chart_data.vessel_counts.7'));
        $this->assertEqualsWithDelta(
            7500.0,
            (float) $response->json('ytd_chart_data.metrics.mfo.7'),
            0.01
        );
        $this->assertEqualsWithDelta(
            7500.0,
            (float) $response->json('sister_analysis_data.kpi.sister_total_mfo'),
            0.01
        );
    }

    public function test_sister_analysis_calculates_engine_telemetry_medians_outliers_deviations_and_ytd_series(): void
    {
        // Tipe 1 (Single-TC): AKA July 2026 (for YTD trend verification)
        VesselConsumptionDaily::create([
            'report_date' => '2026-07-15',
            'vessel_id' => 'AKA',
            'session_type' => 'sea',
            'me_mfo' => 5000,
            'steam_time' => 20,
            'steam_dist' => 200,
            'me_tc_rpm' => 12000,
            'scav_air_press' => 1.20,
            'exh_me_temp_unit_min_max' => '370/400',
        ]);

        // Tipe 1: AKA August 2026 (3 sea days incl. outliers + 1 port day that must be ignored)
        VesselConsumptionDaily::create([
            'report_date' => '2026-08-05',
            'vessel_id' => 'AKA',
            'session_type' => 'sea',
            'me_mfo' => 5000,
            'steam_time' => 20,
            'steam_dist' => 200,
            'me_tc_rpm' => 11800,
            'scav_air_press' => 1.40,
            'exh_me_temp_unit_min_max' => '380/410',
        ]);

        VesselConsumptionDaily::create([
            'report_date' => '2026-08-06',
            'vessel_id' => 'AKA',
            'session_type' => 'sea',
            'me_mfo' => 5000,
            'steam_time' => 20,
            'steam_dist' => 200,
            'me_tc_rpm' => 12200,
            'scav_air_press' => 1.60,
            'exh_me_temp_unit_min_max' => '390-430',
        ]);

        VesselConsumptionDaily::create([
            'report_date' => '2026-08-07',
            'vessel_id' => 'AKA',
            'session_type' => 'sea',
            'me_mfo' => 5000,
            'steam_time' => 20,
            'steam_dist' => 200,
            'me_tc_rpm' => 16104396,
            'scav_air_press' => 14000,
            'exh_me_temp_unit_min_max' => '400/450',
        ]);

        VesselConsumptionDaily::create([
            'report_date' => '2026-08-08',
            'vessel_id' => 'AKA',
            'session_type' => 'port',
            'ae_hsd' => 300,
            'me_tc_rpm' => 9999,
            'scav_air_press' => 5.00,
            'exh_me_temp_unit_min_max' => '500/600',
        ]);

        // Tipe 1: DER August 2026 (single numeric exhaust temp)
        VesselConsumptionDaily::create([
            'report_date' => '2026-08-05',
            'vessel_id' => 'DER',
            'session_type' => 'sea',
            'me_mfo' => 4000,
            'steam_time' => 20,
            'steam_dist' => 200,
            'me_tc_rpm' => 10200,
            'scav_air_press' => 1.00,
            'exh_me_temp_unit_min_max' => '390',
        ]);

        // Tipe 2 (Twin-TC): ASN & ASR August 2026
        VesselConsumptionDaily::create([
            'report_date' => '2026-08-10',
            'vessel_id' => 'ASN',
            'session_type' => 'sea',
            'me_mfo' => 5000,
            'steam_time' => 20,
            'steam_dist' => 200,
            'me_tc_rpm' => 11600,
            'me_tc_no2_rpm' => 11800,
            'scav_air_press' => 0.50,
            'exh_me_temp_unit_min_max' => '360/390',
        ]);

        VesselConsumptionDaily::create([
            'report_date' => '2026-08-10',
            'vessel_id' => 'ASR',
            'session_type' => 'sea',
            'me_mfo' => 5500,
            'steam_time' => 20,
            'steam_dist' => 200,
            'me_tc_rpm' => 15800,
            'me_tc_no2_rpm' => 15200,
            'scav_air_press' => 0.60,
            'exh_me_temp_unit_min_max' => '370/410',
        ]);

        $response = $this->actingAs($this->regularUser())
            ->get(route('dashboard', [
                'report_month' => '2026-08',
                'tab' => 'sister',
            ]));

        $response->assertOk()
            ->assertSee('Performa Mesin Utama &amp; Turbocharger', false)
            ->assertSee('T/C RPM')
            ->assertSee('Scavenge Air Pressure')
            ->assertSee('M/E Exhaust Temp')
            ->assertSee('id="sisterTypeTcRpmChart"', false)
            ->assertSee('id="sisterTypeScavPressChart"', false)
            ->assertSee('id="sisterTypeExhaustTempChart"', false);

        $sisterData = $response->viewData('sisterAnalysisData');
        $typesByName = collect($sisterData['types'])->keyBy('name');

        // Verify Tipe 1 (Single-TC)
        $tipe1 = $typesByName->get('Tipe 1');
        $this->assertNotNull($tipe1);
        $this->assertFalse($tipe1['has_tc2']);
        $this->assertTrue($tipe1['has_engine_telemetry']);

        $this->assertEqualsWithDelta(11200.0, $tipe1['averages']['tc1_rpm'], 0.01);
        $this->assertNull($tipe1['averages']['tc2_rpm']);
        $this->assertEqualsWithDelta(1.25, $tipe1['averages']['scav_air_press'], 0.001);
        $this->assertEqualsWithDelta(390.0, $tipe1['averages']['exh_me_temp_min'], 0.01);
        $this->assertEqualsWithDelta(410.0, $tipe1['averages']['exh_me_temp_max'], 0.01);

        $tipe1Vessels = collect($tipe1['vessels'])->keyBy('vessel_id');

        // AKA medians (resistant to 16M RPM typo, >10 bar typo, and port session)
        $this->assertEqualsWithDelta(12200.0, $tipe1Vessels['AKA']['metrics']['tc1_rpm'], 0.01);
        $this->assertNull($tipe1Vessels['AKA']['metrics']['tc2_rpm']);
        $this->assertEqualsWithDelta(1.50, $tipe1Vessels['AKA']['metrics']['scav_air_press'], 0.001);
        $this->assertEqualsWithDelta(390.0, $tipe1Vessels['AKA']['metrics']['exh_me_temp_min'], 0.01);
        $this->assertEqualsWithDelta(430.0, $tipe1Vessels['AKA']['metrics']['exh_me_temp_max'], 0.01);
        $this->assertEqualsWithDelta(40.0, $tipe1Vessels['AKA']['metrics']['exh_me_temp_spread'], 0.01);

        // AKA deviations vs Tipe 1 benchmark
        $this->assertEqualsWithDelta(8.9, $tipe1Vessels['AKA']['deviations']['tc1_rpm'], 0.1);
        $this->assertEqualsWithDelta(20.0, $tipe1Vessels['AKA']['deviations']['scav_air_press'], 0.1);
        $this->assertEqualsWithDelta(4.9, $tipe1Vessels['AKA']['deviations']['exh_me_temp_max'], 0.1);

        // DER single-number exhaust temp
        $this->assertEqualsWithDelta(10200.0, $tipe1Vessels['DER']['metrics']['tc1_rpm'], 0.01);
        $this->assertEqualsWithDelta(390.0, $tipe1Vessels['DER']['metrics']['exh_me_temp_min'], 0.01);
        $this->assertEqualsWithDelta(390.0, $tipe1Vessels['DER']['metrics']['exh_me_temp_max'], 0.01);
        $this->assertEqualsWithDelta(0.0, $tipe1Vessels['DER']['metrics']['exh_me_temp_spread'], 0.01);

        // FOR without telemetry -> nulls
        $this->assertNull($tipe1Vessels['FOR']['metrics']['tc1_rpm']);
        $this->assertNull($tipe1Vessels['FOR']['metrics']['scav_air_press']);
        $this->assertNull($tipe1Vessels['FOR']['metrics']['exh_me_temp_max']);
        $this->assertNull($tipe1Vessels['FOR']['deviations']['tc1_rpm']);

        // YTD series preserves null for months without telemetry (no artificial zero dip)
        $this->assertNull($tipe1Vessels['AKA']['ytd']['tc1_rpm'][0]);
        $this->assertEqualsWithDelta(12000.0, $tipe1Vessels['AKA']['ytd']['tc1_rpm'][6], 0.01);
        $this->assertEqualsWithDelta(12200.0, $tipe1Vessels['AKA']['ytd']['tc1_rpm'][7], 0.01);
        $this->assertNull($tipe1['ytd_group']['avg']['tc1_rpm'][0]);
        $this->assertEqualsWithDelta(12000.0, $tipe1['ytd_group']['avg']['tc1_rpm'][6], 0.01);
        $this->assertEqualsWithDelta(11200.0, $tipe1['ytd_group']['avg']['tc1_rpm'][7], 0.01);
        $this->assertNull($tipe1['ytd_group']['total']['tc1_rpm'][7]);

        // Verify Tipe 2 (Twin-TC)
        $tipe2 = $typesByName->get('Tipe 2');
        $this->assertNotNull($tipe2);
        $this->assertTrue($tipe2['has_tc2']);
        $this->assertTrue($tipe2['has_engine_telemetry']);
        $this->assertEqualsWithDelta(13700.0, $tipe2['averages']['tc1_rpm'], 0.01);
        $this->assertEqualsWithDelta(13500.0, $tipe2['averages']['tc2_rpm'], 0.01);

        $tipe2Vessels = collect($tipe2['vessels'])->keyBy('vessel_id');
        $this->assertEqualsWithDelta(-12.6, $tipe2Vessels['ASN']['deviations']['tc2_rpm'], 0.1);
        $this->assertEqualsWithDelta(12.6, $tipe2Vessels['ASR']['deviations']['tc2_rpm'], 0.1);
    }
}
