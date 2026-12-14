<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_token_and_user_role(): void
    {
        User::factory()->admin()->create(['email' => 'admin-login@example.com']);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin-login@example.com',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', UserRole::Admin->value)
            ->assertJsonStructure(['data' => ['token', 'token_type', 'user' => ['id', 'name', 'email', 'role']]]);
    }

    public function test_login_with_wrong_password_returns_401(): void
    {
        User::factory()->create(['email' => 'kasir-login@example.com']);

        $this->postJson('/api/auth/login', [
            'email' => 'kasir-login@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized()->assertJsonPath('success', false);
    }

    public function test_unauthenticated_request_returns_401(): void
    {
        $this->getJson('/api/products')->assertUnauthorized();
    }

    public function test_kasir_cannot_access_admin_report(): void
    {
        $kasir = User::factory()->kasir()->create();

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/reports/sales')
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $user = User::factory()->create(['email' => 'logout@example.com']);

        $token = $this->postJson('/api/auth/login', [
            'email' => 'logout@example.com',
            'password' => 'password',
        ])->json('data.token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        // Simulate a fresh request lifecycle: the test app reuses the auth guard.
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_password_is_stored_hashed(): void
    {
        $user = User::factory()->create();

        $this->assertNotSame('password', $user->password);
        $this->assertTrue(Hash::check('password', $user->password));
    }
}
