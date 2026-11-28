<?php

namespace Tests\Feature;

class EmployeeApiTest extends ApiTestCase
{
    public function test_list_filters_sorts_and_returns_facets(): void
    {
        $acme = $this->makeTenant('acme');
        $this->makeEmployee($acme, 'Engineering', ['name' => 'Zed', 'status' => 'active', 'employment_type' => 'contract']);
        $this->makeEmployee($acme, 'Sales', ['name' => 'Amy', 'status' => 'on_leave']);
        $this->makeEmployee($acme, 'Sales', ['name' => 'Bob', 'status' => 'inactive']);
        $user = $this->makeUser($acme, 'member');

        $this->actingInTenant($user, $acme)->getJson('/api/employees')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Amy')
            ->assertJsonPath('data.0.department.name', 'Sales')
            ->assertJsonPath('summary.headcount', 3)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('facets.status.on_leave', 1)
            ->assertJsonPath('facets.employment_type.contract', 1)
            ->assertJsonPath('meta.total', 3);

        $sales = $this->department($acme, 'Sales')->id;
        $this->actingInTenant($user, $acme)->getJson("/api/employees?department_id={$sales}&status[]=inactive")
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Bob');

        $this->actingInTenant($user, $acme)->getJson('/api/employees?sort=recent')
            ->assertJsonPath('data.0.name', 'Bob');

        $this->actingInTenant($user, $acme)->getJson('/api/employees/count?employment_type[]=full_time')
            ->assertJsonPath('count', 2);

        $this->actingInTenant($user, $acme)->getJson('/api/employees?search=sales')
            ->assertJsonPath('meta.total', 2);
    }

    public function test_admin_can_delete_an_employee(): void
    {
        $acme = $this->makeTenant('acme');
        $employee = $this->makeEmployee($acme);
        $user = $this->makeUser($acme, 'admin');

        $this->actingInTenant($user, $acme)->deleteJson("/api/employees/{$employee->id}")->assertNoContent();

        $this->assertDatabaseMissing('employees', ['id' => $employee->id]);
    }

    public function test_member_cannot_delete_an_employee(): void
    {
        $acme = $this->makeTenant('acme');
        $employee = $this->makeEmployee($acme);
        $user = $this->makeUser($acme, 'member');

        $this->actingInTenant($user, $acme)->deleteJson("/api/employees/{$employee->id}")->assertForbidden();

        $this->assertDatabaseHas('employees', ['id' => $employee->id]);
    }

    public function test_cannot_delete_another_tenants_employee(): void
    {
        $acme = $this->makeTenant('acme');
        $globex = $this->makeTenant('globex');
        $theirs = $this->makeEmployee($globex);
        $user = $this->makeUser($acme, 'admin');

        $this->actingInTenant($user, $acme)->deleteJson("/api/employees/{$theirs->id}")->assertNotFound();

        $this->assertDatabaseHas('employees', ['id' => $theirs->id]);
    }

    public function test_search_treats_like_wildcards_literally(): void
    {
        $acme = $this->makeTenant('acme');
        $this->makeEmployee($acme, 'Engineering', ['name' => 'Plain Name']);
        $user = $this->makeUser($acme);

        $this->actingInTenant($user, $acme)->getJson('/api/employees?search=%25')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_admin_can_create_an_employee_with_validation(): void
    {
        $acme = $this->makeTenant('acme');
        $this->makeEmployee($acme, 'Engineering', ['email' => 'taken@company.com']);
        $user = $this->makeUser($acme, 'admin');

        $this->actingInTenant($user, $acme)->postJson('/api/employees', [
            'name' => '  ', 'email' => 'TAKEN@company.com', 'job_title' => '',
            'employment_type' => 'full_time', 'status' => 'active',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'department_id', 'job_title'])
            ->assertJsonPath('errors.email.0', 'An employee with this email already exists.');

        $this->actingInTenant($user, $acme)->getJson('/api/employees/next-code')->assertJsonPath('code', 'EMP-1001');

        $this->actingInTenant($user, $acme)->postJson('/api/employees', [
            'name' => ' Riya Sharma ', 'email' => 'Riya@Company.com', 'phone' => '',
            'department_id' => $this->department($acme, 'Engineering')->id,
            'job_title' => 'Frontend Engineer', 'joined_on' => '2026-12-01',
            'employment_type' => 'contract', 'status' => 'on_leave',
        ])->assertCreated()
            ->assertJsonPath('data.code', 'EMP-1001')
            ->assertJsonPath('data.name', 'Riya Sharma')
            ->assertJsonPath('data.email', 'riya@company.com')
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.department.name', 'Engineering')
            ->assertJsonPath('data.joined_on', '2026-12-01');
    }

    public function test_joining_date_defaults_to_today(): void
    {
        $acme = $this->makeTenant('acme');
        $user = $this->makeUser($acme, 'admin');

        $this->actingInTenant($user, $acme)->postJson('/api/employees', [
            'name' => 'Today', 'email' => 'today@company.com', 'department_id' => $this->department($acme, 'Sales')->id,
            'job_title' => 'Rep', 'employment_type' => 'full_time', 'status' => 'active',
        ])->assertCreated()->assertJsonPath('data.joined_on', now()->toDateString());
    }

    public function test_member_cannot_create_or_import(): void
    {
        $acme = $this->makeTenant('acme');
        $user = $this->makeUser($acme, 'member');

        $this->actingInTenant($user, $acme)->postJson('/api/employees', [
            'name' => 'X', 'email' => 'x@company.com', 'department_id' => $this->department($acme, 'Sales')->id,
            'job_title' => 'Rep', 'employment_type' => 'full_time', 'status' => 'active',
        ])->assertForbidden();

        $this->actingInTenant($user, $acme)->postJson('/api/employees/import', ['rows' => [['name' => 'X']]])
            ->assertForbidden();
    }

    public function test_member_gets_403_before_validation(): void
    {
        $acme = $this->makeTenant('acme');
        $user = $this->makeUser($acme, 'member');

        $this->actingInTenant($user, $acme)->postJson('/api/employees', [])
            ->assertForbidden()
            ->assertExactJson(['message' => 'You don’t have permission to do this.']);
        $this->actingInTenant($user, $acme)->postJson('/api/employees/import', [])->assertForbidden();
    }

    public function test_departments_are_tenant_scoped_with_counts(): void
    {
        $acme = $this->makeTenant('acme', ['Engineering', 'Sales']);
        $this->makeTenant('globex', ['Logistics']);
        $this->makeEmployee($acme, 'Sales');
        $user = $this->makeUser($acme, 'member');

        $this->actingInTenant($user, $acme)->getJson('/api/departments')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.name', 'Sales')
            ->assertJsonPath('data.1.employee_count', 1);
    }
}
