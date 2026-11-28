<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Support\Str;

/** Fills a tenant with departments and sample employees (seeder and guest sandboxes). */
class DemoWorkspace
{
    public const DEPARTMENTS = ['Engineering', 'Design', 'Sales', 'HR', 'Finance'];

    /** [name, job title, department, status, employment type, joined on] */
    public const SAMPLE_EMPLOYEES = [
        ['Aarav Mehta', 'Senior Engineer', 'Engineering', 'active', 'full_time', '2019-03-11'],
        ['Priya Nair', 'Product Designer', 'Design', 'active', 'full_time', '2022-06-01'],
        ['Rohan Gupta', 'Account Executive', 'Sales', 'on_leave', 'full_time', '2020-08-17'],
        ['Sara Thomas', 'HR Generalist', 'HR', 'active', 'full_time', '2018-01-08'],
        ['Kabir Singh', 'Financial Analyst', 'Finance', 'inactive', 'contract', '2023-04-03'],
        ['Neha Iyer', 'QA Engineer', 'Engineering', 'active', 'contract', '2022-09-12'],
        ['Daniel Fernandes', 'Sales Manager', 'Sales', 'active', 'full_time', '2021-11-01'],
        ['Ananya Rao', 'UX Researcher', 'Design', 'on_leave', 'contract', '2024-02-19'],
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly EmployeeCodeGenerator $codes,
    ) {}

    /** @param  list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>  $employees */
    public function seed(Tenant $tenant, string $emailDomain, array $employees = self::SAMPLE_EMPLOYEES): void
    {
        $this->context->runAs($tenant, function () use ($emailDomain, $employees) {
            $departments = collect(self::DEPARTMENTS)
                ->mapWithKeys(fn ($name) => [$name => Department::create(['name' => $name])->id]);

            foreach ($employees as [$name, $title, $dept, $status, $type, $joined]) {
                Employee::create([
                    'code' => $this->codes->reserve()[0],
                    'name' => $name,
                    'email' => strtolower(str_replace(' ', '.', Str::ascii($name))).$emailDomain,
                    'job_title' => $title,
                    'department_id' => $departments[$dept],
                    'status' => $status,
                    'employment_type' => $type,
                    'joined_on' => $joined,
                ]);
            }
        });
    }
}
