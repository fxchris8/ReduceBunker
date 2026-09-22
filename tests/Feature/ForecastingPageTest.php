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
        $response->assertSee('Voyage & Fuel Forecast', false);
        $response->assertSee('Hitung forecast');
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
            'rob_mfo' => 5000,
            'rob_hsd' => 1000,
        ]);

        $response->assertStatus(200);
        $response->assertSee('Durasi (jam)');
        $response->assertSee('Rekomendasi pembelian MFO');
    }
}
