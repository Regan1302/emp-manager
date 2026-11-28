<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Tenant;
use App\Services\DemoWorkspace;

class RegisterTest extends ApiTestCase
{
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Riya Sharma',
            'email' => ' Riya@Startup.com ',
            'password' => 'secret123',
            'organisation' => 'Startup Labs',
            'device_name' => 'test',
        ] + $overrides;
    }

    public function test_sign_up_creates_an_admin_of_a_new_organisation_and_signs_in(): void
    {
        $response = $this->postJson('/api/auth/register', $this->payload())
            ->assertCreated()
            ->assertJsonPath('user.email', 'riya@startup.com')
            ->assertJsonPath('user.is_guest', false)
            ->assertJsonPath('tenants.0.code', 'startup-labs')
            ->assertJsonPath('tenants.0.name', 'Startup Labs')
            ->assertJsonPath('tenants.0.role', 'admin');

        $tenant = Tenant::query()->where('code', 'startup-labs')->firstOrFail();
        $this->assertSame(
            count(DemoWorkspace::DEPARTMENTS),
            Department::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count(),
        );

        $this->withToken($response->json('token'))
            ->getJson('/api/employees', ['X-Tenant' => 'startup-labs'])
            ->assertOk()
            ->assertJsonPath('summary.headcount', 0);

        // The new account can sign in with its password.
        $this->postJson('/api/auth/login', ['email' => 'riya@startup.com', 'password' => 'secret123'])->assertOk();
    }

    public function test_taken_organisation_names_get_a_unique_code(): void
    {
        $this->makeTenant('startup-labs');

        $code = $this->postJson('/api/auth/register', $this->payload())->assertCreated()->json('tenants.0.code');

        $this->assertNotSame('startup-labs', $code);
        $this->assertStringStartsWith('startup-labs-', $code);
    }

    public function test_validation_errors_are_per_field(): void
    {
        $acme = $this->makeTenant('acme');
        $this->makeUser($acme, 'admin', ['email' => 'taken@company.com']);

        $this->postJson('/api/auth/register', [
            'name' => ' ', 'email' => 'TAKEN@company.com', 'password' => 'short', 'organisation' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'password', 'organisation'])
            ->assertJsonPath('errors.email.0', 'An account with this email already exists. Sign in instead.')
            ->assertJsonPath('errors.password.0', 'Use at least 8 characters.');
    }
}
