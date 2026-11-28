<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use App\Services\DemoWorkspace;
use Illuminate\Database\Seeder;

/**
 * Demo data: two organisations in the same database.
 *
 *   admin@company.com  / admin123  → admin of Acme (default) and Globex
 *   viewer@company.com / admin123  → member (read-only) of Acme
 *   hr@globex.com      / admin123  → admin of Globex only
 *
 * The app also offers "Sign in as guest", which needs no seeded account.
 */
class DatabaseSeeder extends Seeder
{
    public function run(DemoWorkspace $demo): void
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

        $demo->seed($acme, '@company.com');

        // Same database, different organisation: none of these are visible to Acme.
        $demo->seed($globex, '@globex.com', [
            ['Hannah Weber', 'Plant Manager', 'Engineering', 'active', 'full_time', '2017-05-02'],
            ['Tomás Ortega', 'Buyer', 'Finance', 'active', 'full_time', '2021-02-15'],
            ['Mei Lin', 'Brand Designer', 'Design', 'active', 'contract', '2025-07-21'],
            ['Oliver Grant', 'Regional Sales Lead', 'Sales', 'on_leave', 'full_time', '2019-10-07'],
        ]);
    }
}
