<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class ReportAnalysisTest extends TestCase
{
    private function getTestUser(): User
    {
        $user = new User([
            'name' => 'Admin Bunker',
            'username' => 'adminBunker',
            'role' => 'admin',
        ]);
        $user->id = 1;
        return $user;
    }

    public function test_report_analysis_page_loads_for_authenticated_user(): void
    {
        $user = $this->getTestUser();

        $response = $this->actingAs($user)->get('/report-analysis');

        $response->assertStatus(200);
        $response->assertSee('Maritime Report Analysis', false);
        $response->assertSee('SPIL RETNO', false);
        $response->assertSee('Total BBM MFO', false);
        $response->assertSee('Total Solar HSD', false);
        $response->assertSee('Executive Insights & Rekomendasi', false);
        $response->assertSee('Potensi Penghematan Tahunan', false);
        $response->assertSee('Sister Ship Anomaly Detection', false);
    }

    public function test_report_analysis_vessel_filtering(): void
    {
        $user = $this->getTestUser();

        $response = $this->actingAs($user)->get('/report-analysis?vessel_id=LUZ&start_date=2025-09-01&end_date=2026-09-22');

        $response->assertStatus(200);
        $response->assertSee('LUZON', false);
        $response->assertSee('Siklus Pelayaran', false);
    }

    public function test_report_analysis_boundary_clipping_handles_cut_off_start(): void
    {
        $user = $this->getTestUser();

        // Testing the specific user scenario: filtering 2025-09-22 to 2026-09-22
        // where voyage starting on 21st is clipped
        $response = $this->actingAs($user)->get('/report-analysis?vessel_id=RET&start_date=2025-09-22&end_date=2026-09-22');

        $response->assertStatus(200);
        $response->assertSee('Penyesuaian Batas Tanggal (Boundary Clipping)', false);
        $response->assertSee('Permintaan', false);
        $response->assertSee('Efektif', false);
    }

    public function test_report_analysis_fleet_overview_all(): void
    {
        $user = $this->getTestUser();

        $response = $this->actingAs($user)->get('/report-analysis?vessel_id=ALL&start_date=2025-09-01&end_date=2026-09-22');

        $response->assertStatus(200);
        $response->assertSee('Seluruh Armada (Fleet Overview - 61 Kapal)', false);
    }

    public function test_report_analysis_reload_endpoint(): void
    {
        $user = $this->getTestUser();

        $response = $this->actingAs($user)->post('/report-analysis/reload');

        $response->assertRedirect('/report-analysis');
        $response->assertSessionHas('success');
    }
}
