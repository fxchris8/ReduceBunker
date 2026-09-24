<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SsoSessionTest extends TestCase
{
    public function test_sso_connection_failure_redirects_to_login_instead_of_500(): void
    {
        config(['services.sso.base_url' => 'http://sso.test',
            'services.sso.client_id' => 'client_test', 'services.sso.client_secret' => 'secret_test']);
        Http::fake(['http://sso.test/*' => function () {
            throw new ConnectionException('Connection refused');
        }]);
        $user = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        $this->actingAs($user)->withSession([
            'is_sso_authenticated' => true,
            'sso_token_expires_at' => now()->subHour()->toIso8601String(),
            'sso_refresh_token' => 'refresh_test',
        ])->get('/report-analysis')
            ->assertRedirect(route('login', ['sso_error' => 'Sesi SSO berakhir. Silakan login kembali.']));
    }
}
