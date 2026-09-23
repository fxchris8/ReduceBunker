<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class ForecastingPageTest extends TestCase
{
    public function test_forecasting_page_loads_for_authenticated_user(): void
    {
        $user = new User([
            'name' => 'Admin User',
            'username' => 'admin.user',
            'role' => 'admin',
        ]);
        $user->id = 1;

        $response = $this->actingAs($user)->get('/forecasting');

        $response->assertStatus(200);
        $response->assertSee('Forecast Voyage dan BBM', false);
        $response->assertSee('Hitung forecast');
        $response->assertDontSee('Maksimal Error');
    }

    public function test_forecasting_prediction_works(): void
    {
        $user = new User([
            'name' => 'Admin User',
            'username' => 'admin.user',
            'role' => 'admin',
        ]);
        $user->id = 1;

        $response = $this->actingAs($user)->post('/forecasting', [
            'vessel_id' => 'RET',
            'departure_port' => 'JAKARTA',
            'destination' => 'PERAWANG',
            'distance_nm' => 693.3,
            'planned_speed' => 11,
            'planned_month' => 11,
            'rob_mfo' => 5000,
            'rob_hsd' => 1000,
        ]);

        $response->assertStatus(200);
        $response->assertSee('Durasi (jam)');
        $response->assertSee('Kekurangan ROB terhadap skenario P90 MFO');
        $response->assertSee('Belum layak sebagai dasar pembelian otomatis');
        $response->assertSee('Galat total relatif / WAPE');
        $response->assertSee('Pemeriksaan silang dari laporan At Sea');
        $response->assertSee('Untuk rencana bulan November');
    }

    public function test_missing_rob_does_not_become_zero_balance(): void
    {
        $user = new User(['name' => 'Admin User', 'username' => 'admin.user', 'role' => 'admin']);
        $user->id = 1;

        $response = $this->actingAs($user)->post('/forecasting', [
            'vessel_id' => 'RET', 'departure_port' => 'JAKARTA', 'destination' => 'PERAWANG',
            'distance_nm' => 693.3, 'planned_speed' => 11,
        ]);

        $response->assertOk()->assertSee('Kosong tidak dianggap 0 L.')
            ->assertDontSee('Kekurangan ROB terhadap skenario P90 MFO');
    }

    public function test_daily_prediction_discloses_all_report_accuracy(): void
    {
        $user = new User(['name' => 'Admin User', 'username' => 'admin.user', 'role' => 'admin']);
        $user->id = 1;

        $response = $this->actingAs($user)->post('/forecasting', [
            'form' => 'daily', 'vessel_id' => 'RET', 'ship_speed' => 11, 'steam_time' => 24,
            'planned_month' => 11,
        ]);

        $response->assertOk()->assertSee('laporan, termasuk')
            ->assertSee('Cakupan batas atas P90 pada semua laporan')
            ->assertSee('Rencana bulan November');
    }
}
