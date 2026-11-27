<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EmployeeCodeGenerator;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Demo data: two organisations in the same database.
 *
 *   admin@company.com  / admin123  → admin of Acme (default) and Globex
 *   viewer@company.com / admin123  → member (read-only) of Acme
 *   hr@globex.com      / admin123  → admin of Globex only
 */
class DatabaseSeeder extends Seeder
{
    private const DEPARTMENTS = ['Engineering', 'Design', 'Sales', 'HR', 'Finance'];

    public function run(TenantContext $context, EmployeeCodeGenerator $codes): void
    {
        $acme = Tenant::create(['code' => 'acme', 'name' => 'Acme Corp', 'brand_color' => '#2F4AD0', 'next_employee_number' => 1024]);
        $globex = Tenant::create(['code' => 'globex', 'name' => 'Globex Industries', 'brand_color' => '#0E7C66', 'next_employee_number' => 2001]);

        $admin = User::create(['name' => 'Admin', 'email' => 'admin@company.com', 'password' => 'admin123']);
        $viewer = User::create(['name' => 'Vera Viewer', 'email' => 'viewer@company.com', 'password' => 'admin123']);
        $globexHr = User::create(['name' => 'Gloria Hart', 'email' => 'hr@globex.com', 'password' => 'admin123']);

        $admin->tenants()->attach($acme, ['role' => 'admin', 'is_default' => true]);
        $admin->tenants()->attach($globex, ['role' => 'admin', 'is_default' => false]);
        $viewer->tenants()->attach($acme, ['role' => 'member', 'is_default' => true]);
        $globexHr->tenants()->attach($globex, ['role' => 'admin', 'is_default' => true]);

        $context->runAs($acme, fn () => $this->seedEmployees($codes, '@company.com', [
            ['Aarav Mehta', 'Senior Engineer', 'Engineering', 'active', 'full_time', '2019-03-11'],
            ['Priya Nair', 'Product Designer', 'Design', 'active', 'full_time', '2022-06-01'],
            ['Rohan Gupta', 'Account Executive', 'Sales', 'on_leave', 'full_time', '2020-08-17'],
            ['Sara Thomas', 'HR Generalist', 'HR', 'active', 'full_time', '2018-01-08'],
            ['Kabir Singh', 'Financial Analyst', 'Finance', 'inactive', 'contract', '2023-04-03'],
            ['Neha Iyer', 'QA Engineer', 'Engineering', 'active', 'contract', '2022-09-12'],
            ['Daniel Fernandes', 'Sales Manager', 'Sales', 'active', 'full_time', '2021-11-01'],
            ['Ananya Rao', 'UX Researcher', 'Design', 'on_leave', 'contract', '2024-02-19'],
        ]));

        // Same database, different organisation: none of these are visible to Acme.
        $context->runAs($globex, fn () => $this->seedEmployees($codes, '@globex.com', [
            ['Hannah Weber', 'Plant Manager', 'Engineering', 'active', 'full_time', '2017-05-02'],
            ['Tomás Ortega', 'Buyer', 'Finance', 'active', 'full_time', '2021-02-15'],
            ['Mei Lin', 'Brand Designer', 'Design', 'active', 'contract', '2025-07-21'],
            ['Oliver Grant', 'Regional Sales Lead', 'Sales', 'on_leave', 'full_time', '2019-10-07'],
        ]));
    }

    private function seedEmployees(EmployeeCodeGenerator $codes, string $domain, array $rows): void
    {
        $departments = collect(self::DEPARTMENTS)
            ->mapWithKeys(fn ($name) => [$name => Department::create(['name' => $name])->id]);

        foreach ($rows as [$name, $title, $dept, $status, $type, $joined]) {
            Employee::create([
                'code' => $codes->reserve()[0],
                'name' => $name,
                'email' => strtolower(str_replace(' ', '.', Str::ascii($name))).$domain,
                'job_title' => $title,
                'department_id' => $departments[$dept],
                'status' => $status,
                'employment_type' => $type,
                'joined_on' => $joined,
            ]);
        }
    }
}
