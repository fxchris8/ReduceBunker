<?php

namespace Tests\Feature;

use App\Models\User;
// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_guests_are_redirected_to_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/login');
    }

    public function test_login_page_is_available(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('Login dengan SSO');
    }

    public function test_portal_launch_reauthenticates_even_with_existing_local_user(): void
    {
        config([
            'services.sso.base_url' => 'http://sso-backend:5000',
            'services.sso.frontend_url' => 'http://localhost:5173',
            'services.sso.client_id' => 'client-test',
            'services.sso.client_secret' => 'secret-test',
            'services.sso.callback_url' => 'http://localhost:8080/auth/callback',
        ]);
        $user = new User(['name' => 'Old User', 'username' => 'old.user', 'role' => 'user']);
        $user->id = 999;

        $response = $this->actingAs($user)->get('/auth/sso?client_id=client-test');

        $response->assertRedirectContains('http://localhost:5173/login?');
        $response->assertRedirectContains('client_id=client-test');
    }
}
