<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\RateLimiter;

class AuthTest extends ApiTestCase
{
    public function test_login_returns_token_user_and_tenants_with_roles(): void
    {
        $acme = $this->makeTenant('acme');
        $globex = $this->makeTenant('globex');
        $user = $this->makeUser($acme, 'admin', ['email' => 'admin@company.com', 'password' => 'admin123', 'name' => 'Ada Admin']);
        $user->tenants()->attach($globex, ['role' => 'member', 'is_default' => false]);

        $response = $this->postJson('/api/auth/login', ['email' => ' Admin@Company.com ', 'password' => 'admin123']);

        $response->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'initials'], 'tenants' => [['code', 'name', 'brand_color', 'role', 'permissions', 'is_default']]])
            ->assertJsonPath('user.initials', 'AA')
            ->assertJsonCount(2, 'tenants');

        $tenants = collect($response->json('tenants'))->keyBy('code');
        $this->assertSame('admin', $tenants['acme']['role']);
        $this->assertTrue($tenants['acme']['is_default']);
        $this->assertSame(['employees.view'], $tenants['globex']['permissions']);
    }

    public function test_wrong_password_is_a_422_with_a_friendly_message(): void
    {
        $acme = $this->makeTenant('acme');
        $this->makeUser($acme, 'admin', ['email' => 'admin@company.com', 'password' => 'admin123']);

        $this->postJson('/api/auth/login', ['email' => 'admin@company.com', 'password' => 'nope'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Incorrect email or password. Please try again.');
    }

    public function test_login_is_throttled_with_retry_after(): void
    {
        RateLimiter::clear('login:x@company.com|127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'x@company.com', 'password' => 'bad'])->assertStatus(422);
        }

        $this->postJson('/api/auth/login', ['email' => 'x@company.com', 'password' => 'bad'])
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }

    public function test_user_without_any_tenant_cannot_sign_in(): void
    {
        \App\Models\User::factory()->create(['email' => 'lonely@company.com', 'password' => 'admin123']);

        $this->postJson('/api/auth/login', ['email' => 'lonely@company.com', 'password' => 'admin123'])
            ->assertStatus(403);
    }

    public function test_logout_revokes_the_token(): void
    {
        $acme = $this->makeTenant('acme');
        $this->makeUser($acme, 'admin', ['email' => 'admin@company.com', 'password' => 'admin123']);
        $token = $this->postJson('/api/auth/login', ['email' => 'admin@company.com', 'password' => 'admin123'])->json('token');

        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_api_requires_authentication(): void
    {
        $this->getJson('/api/employees', ['X-Tenant' => 'acme'])->assertUnauthorized();
    }
}
