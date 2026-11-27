<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeTenant(string $code, array $departments = ['Engineering', 'Sales']): Tenant
    {
        $tenant = Tenant::factory()->create(['code' => $code, 'name' => ucfirst($code)]);

        foreach ($departments as $name) {
            Department::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);
        }

        return $tenant;
    }

    protected function makeUser(Tenant $tenant, string $role = 'admin', array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->tenants()->attach($tenant, ['role' => $role, 'is_default' => true]);

        return $user;
    }

    protected function department(Tenant $tenant, string $name): Department
    {
        return Department::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('name', $name)->firstOrFail();
    }

    protected function makeEmployee(Tenant $tenant, string $department = 'Engineering', array $attributes = []): Employee
    {
        return Employee::factory()->forDepartment($this->department($tenant, $department))->create($attributes);
    }

    /** Authenticate and send the tenant header for the following requests. */
    protected function actingInTenant(User $user, Tenant $tenant): static
    {
        Sanctum::actingAs($user);

        return $this->withHeaders(['X-Tenant' => $tenant->code, 'Accept' => 'application/json']);
    }
}
