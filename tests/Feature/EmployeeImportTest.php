<?php

namespace Tests\Feature;

use App\Models\Employee;

class EmployeeImportTest extends ApiTestCase
{
    private function rows(): array
    {
        return [
            ['row' => 2, 'name' => 'Meera Joshi', 'email' => 'meera@company.com', 'department' => 'engineering', 'job_title' => 'Backend Engineer', 'joined_on' => '2026-11-03'],
            ['row' => 3, 'name' => 'Fatima Khan', 'email' => '', 'department' => 'Sales', 'job_title' => 'Recruiter'],
            ['row' => 4, 'name' => 'Arjun', 'email' => 'taken@company.com', 'department' => 'Sales', 'job_title' => 'Accountant'],
            ['row' => 5, 'name' => 'Lena', 'email' => 'meera@company.com', 'department' => 'Sales', 'job_title' => 'Designer'],
            ['row' => 6, 'name' => 'Ishaan', 'email' => 'ishaan@company.com', 'department' => 'Logistics', 'job_title' => 'DevOps', 'joined_on' => '2026-02-30'],
            ['row' => 7, 'name' => 'Vikram Das', 'email' => 'vikram@company.com', 'department' => 'Sales', 'job_title' => 'Sales Associate', 'employment_type' => 'Contract', 'status' => 'On leave'],
        ];
    }

    public function test_dry_run_reports_per_row_errors_without_writing(): void
    {
        $acme = $this->makeTenant('acme');
        $this->makeEmployee($acme, 'Sales', ['email' => 'taken@company.com']);
        $user = $this->makeUser($acme);

        $response = $this->actingInTenant($user, $acme)
            ->postJson('/api/employees/import', ['dry_run' => true, 'rows' => $this->rows()])
            ->assertOk()
            ->assertJsonPath('ready', 2)
            ->assertJsonPath('skipped', 4)
            ->assertJsonPath('created', 0);

        $errors = collect($response->json('rows'))->pluck('errors', 'row');
        $this->assertSame([], $errors[2]);
        $this->assertSame(['Work email is missing'], $errors[3]);
        $this->assertSame(['An employee with this email already exists'], $errors[4]);
        $this->assertSame(['Email appears twice in this file'], $errors[5]);
        $this->assertSame(['Unknown department “Logistics”', 'Joining date isn’t a valid date'], $errors[6]);

        $this->assertDatabaseCount('employees', 1);
    }

    public function test_import_creates_valid_rows_and_skips_the_rest(): void
    {
        $acme = $this->makeTenant('acme');
        $this->makeEmployee($acme, 'Sales', ['email' => 'taken@company.com']);
        $user = $this->makeUser($acme);

        $this->actingInTenant($user, $acme)
            ->postJson('/api/employees/import', ['rows' => $this->rows()])
            ->assertCreated()
            ->assertJsonPath('created', 2)
            ->assertJsonPath('skipped', 4);

        $vikram = Employee::withoutGlobalScopes()->where('email', 'vikram@company.com')->firstOrFail();
        $this->assertSame($acme->id, $vikram->tenant_id);
        $this->assertSame('contract', $vikram->employment_type->value);
        $this->assertSame('on_leave', $vikram->status->value);
        $this->assertSame('EMP-1002', $vikram->code);
    }

    public function test_import_rejects_more_than_500_rows(): void
    {
        $acme = $this->makeTenant('acme');
        $user = $this->makeUser($acme);
        $rows = array_fill(0, 501, ['name' => 'X']);

        $this->actingInTenant($user, $acme)->postJson('/api/employees/import', ['rows' => $rows])
            ->assertStatus(422)->assertJsonValidationErrors('rows');
    }
}
