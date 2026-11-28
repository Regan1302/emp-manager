<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DemoWorkspace;
use App\Services\GuestWorkspace;

class GuestTest extends ApiTestCase
{
    public function test_guest_gets_a_private_admin_sandbox_with_sample_data(): void
    {
        $response = $this->postJson('/api/auth/guest', ['device_name' => 'test'])
            ->assertCreated()
            ->assertJsonPath('user.is_guest', true)
            ->assertJsonCount(1, 'tenants')
            ->assertJsonPath('tenants.0.role', 'admin')
            ->assertJsonPath('tenants.0.is_default', true);

        $code = $response->json('tenants.0.code');
        $this->assertStringStartsWith(GuestWorkspace::TENANT_PREFIX, $code);
        $this->assertContains('employees.delete', $response->json('tenants.0.permissions'));

        $this->withToken($response->json('token'))
            ->getJson('/api/employees', ['X-Tenant' => $code])
            ->assertOk()
            ->assertJsonPath('summary.headcount', count(DemoWorkspace::SAMPLE_EMPLOYEES));
    }

    public function test_each_guest_is_isolated_from_other_guests_and_real_tenants(): void
    {
        $acme = $this->makeTenant('acme');
        $first = $this->postJson('/api/auth/guest')->json();
        $second = $this->postJson('/api/auth/guest')->json();

        $this->assertNotSame($first['tenants'][0]['code'], $second['tenants'][0]['code']);

        $this->withToken($first['token'])
            ->getJson('/api/employees', ['X-Tenant' => $second['tenants'][0]['code']])
            ->assertForbidden();

        $this->withToken($first['token'])
            ->getJson('/api/employees', ['X-Tenant' => $acme->code])
            ->assertForbidden();
    }

    public function test_guest_logout_deletes_the_user_tenant_and_data(): void
    {
        $realTenant = $this->makeTenant('acme');
        $this->makeEmployee($realTenant);
        $guest = $this->postJson('/api/auth/guest')->json();

        $this->withToken($guest['token'])->postJson('/api/auth/logout')->assertNoContent();

        $this->assertDatabaseMissing('tenants', ['code' => $guest['tenants'][0]['code']]);
        $this->assertDatabaseMissing('users', ['id' => $guest['user']['id']]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        // Real data is untouched.
        $this->assertSame(1, Employee::withoutGlobalScopes()->count());
        $this->assertSame(1, Tenant::query()->count());
    }

    public function test_prune_removes_only_old_guests(): void
    {
        $old = $this->postJson('/api/auth/guest')->json('user.id');
        User::query()->whereKey($old)->update(['created_at' => now()->subDays(2)]);
        $fresh = $this->postJson('/api/auth/guest')->json('user.id');
        $acme = $this->makeTenant('acme');
        $real = $this->makeUser($acme);
        $real->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->artisan('guests:prune')->assertSuccessful();

        $this->assertDatabaseMissing('users', ['id' => $old]);
        $this->assertDatabaseHas('users', ['id' => $fresh]);
        $this->assertDatabaseHas('users', ['id' => $real->id]);
    }
}
