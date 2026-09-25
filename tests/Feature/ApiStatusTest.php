<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiStatusTest extends TestCase
{
    private function user(string $role = 'admin'): User
    {
        $user = new User(['name' => 'Tes', 'username' => 'tes.'.$role, 'role' => $role]);
        $user->id = $role === 'admin' ? 1 : 2;

        return $user;
    }

    public function test_api_status_online_when_spil_reachable(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/*' => Http::response(['data' => []])]);

        $this->actingAs($this->user('admin'))->getJson(route('report.analysis.api-status'))
            ->assertOk()->assertJson(['online' => true]);
    }

    public function test_api_status_offline_when_spil_unreachable(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/*' => function () {
            throw new ConnectionException('Connection timed out');
        }]);

        $this->actingAs($this->user('admin'))->getJson(route('report.analysis.api-status'))
            ->assertOk()->assertJson(['online' => false]);
    }

    public function test_api_status_visible_to_regular_users(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/*' => Http::response(['data' => []])]);

        $this->actingAs($this->user('user'))->getJson(route('report.analysis.api-status'))
            ->assertOk()->assertJson(['online' => true]);
    }
}
