<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Tenancy\MissingTenantException;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;

/**
 * The core guarantee of single-database multi-tenancy: a tenant can never
 * read or write another tenant's rows.
 */
class TenantIsolationTest extends ApiTestCase
{
    public function test_list_only_returns_the_current_tenants_employees(): void
    {
        $acme = $this->makeTenant('acme');
        $globex = $this->makeTenant('globex');
        $this->makeEmployee($acme, 'Engineering', ['name' => 'Acme Person']);
        $this->makeEmployee($globex, 'Engineering', ['name' => 'Globex Person']);
        $user = $this->makeUser($acme);

        $this->actingInTenant($user, $acme)->getJson('/api/employees')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Acme Person')
            ->assertJsonPath('summary.headcount', 1);
    }

    public function test_search_cannot_reach_other_tenants(): void
    {
        $acme = $this->makeTenant('acme');
        $globex = $this->makeTenant('globex');
        $this->makeEmployee($globex, 'Sales', ['name' => 'Secret Globex']);
        $user = $this->makeUser($acme);

        $this->actingInTenant($user, $acme)->getJson('/api/employees?search=secret')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->actingInTenant($user, $acme)->getJson('/api/employees/count?search=secret')
            ->assertOk()->assertJsonPath('count', 0);
    }

    public function test_missing_tenant_header_is_rejected(): void
    {
        $acme = $this->makeTenant('acme');
        $user = $this->makeUser($acme);

        $this->actingInTenant($user, $acme)->withHeaders(['X-Tenant' => ''])->getJson('/api/employees')
            ->assertStatus(400);
    }

    public function test_user_cannot_use_a_tenant_they_do_not_belong_to(): void
    {
        $acme = $this->makeTenant('acme');
        $globex = $this->makeTenant('globex');
        $user = $this->makeUser($acme);

        $this->actingInTenant($user, $globex)->getJson('/api/employees')->assertForbidden();
        $this->actingInTenant($user, $globex)->getJson('/api/departments')->assertForbidden();
    }

    public function test_cannot_create_an_employee_in_another_tenants_department(): void
    {
        $acme = $this->makeTenant('acme');
        $globex = $this->makeTenant('globex');
        $user = $this->makeUser($acme);
        $foreignDepartment = $this->department($globex, 'Engineering');

        $this->actingInTenant($user, $acme)->postJson('/api/employees', [
            'name' => 'Sneaky', 'email' => 'sneaky@company.com', 'department_id' => $foreignDepartment->id,
            'job_title' => 'Spy', 'employment_type' => 'full_time', 'status' => 'active',
        ])->assertStatus(422)->assertJsonValidationErrors('department_id');

        $this->assertDatabaseMissing('employees', ['email' => 'sneaky@company.com']);
    }

    public function test_same_email_is_allowed_in_different_tenants(): void
    {
        $acme = $this->makeTenant('acme');
        $globex = $this->makeTenant('globex');
        $this->makeEmployee($globex, 'Engineering', ['email' => 'shared@people.com']);
        $user = $this->makeUser($acme);

        $this->actingInTenant($user, $acme)->postJson('/api/employees', [
            'name' => 'Shared Person', 'email' => 'shared@people.com', 'department_id' => $this->department($acme, 'Engineering')->id,
            'job_title' => 'Engineer', 'employment_type' => 'full_time', 'status' => 'active',
        ])->assertCreated();

        $this->assertSame(2, Employee::withoutGlobalScopes()->where('email', 'shared@people.com')->count());
    }

    public function test_queries_without_a_tenant_fail_closed(): void
    {
        $this->expectException(MissingTenantException::class);

        Employee::query()->get();
    }

    public function test_cannot_write_rows_for_another_tenant_while_in_a_tenant_context(): void
    {
        $acme = $this->makeTenant('acme');
        $globex = $this->makeTenant('globex');

        $this->expectException(MissingTenantException::class);

        app(TenantContext::class)->runAs($acme, fn () => Employee::create([
            'tenant_id' => $globex->id,
            'department_id' => $this->department($globex, 'Engineering')->id,
            'code' => 'EMP-1', 'name' => 'X', 'email' => 'x@x.com', 'job_title' => 'X',
            'status' => 'active', 'employment_type' => 'full_time', 'joined_on' => '2024-01-01',
        ]));
    }

    public function test_database_rejects_a_department_from_another_tenant(): void
    {
        $acme = $this->makeTenant('acme');
        $globex = $this->makeTenant('globex');

        $this->expectException(QueryException::class);

        Employee::withoutEvents(fn () => Employee::withoutGlobalScopes()->insert([
            'tenant_id' => $acme->id,
            'department_id' => $this->department($globex, 'Engineering')->id,
            'code' => 'EMP-1', 'name' => 'X', 'email' => 'x@x.com', 'job_title' => 'X',
            'status' => 'active', 'employment_type' => 'full_time', 'joined_on' => '2024-01-01',
        ]));
    }

    public function test_employee_codes_are_sequential_per_tenant(): void
    {
        $acme = $this->makeTenant('acme');
        $globex = $this->makeTenant('globex');
        $acmeAdmin = $this->makeUser($acme);
        $globexAdmin = $this->makeUser($globex);
        $payload = fn ($tenant, $email) => [
            'name' => 'Person', 'email' => $email, 'department_id' => $this->department($tenant, 'Sales')->id,
            'job_title' => 'Rep', 'employment_type' => 'full_time', 'status' => 'active',
        ];

        $this->actingInTenant($acmeAdmin, $acme)->postJson('/api/employees', $payload($acme, 'a1@x.com'))->assertJsonPath('data.code', 'EMP-1001');
        $this->actingInTenant($acmeAdmin, $acme)->postJson('/api/employees', $payload($acme, 'a2@x.com'))->assertJsonPath('data.code', 'EMP-1002');
        $this->actingInTenant($globexAdmin, $globex)->postJson('/api/employees', $payload($globex, 'g1@x.com'))->assertJsonPath('data.code', 'EMP-1001');
    }
}
