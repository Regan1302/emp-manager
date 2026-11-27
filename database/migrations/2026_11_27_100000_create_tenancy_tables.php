<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Single-database multi-tenancy.
 *
 * Every tenant-owned table carries a `tenant_id` column. Isolation is enforced
 * in three places:
 *  1. App\Tenancy\TenantScope adds `where tenant_id = ?` to every query.
 *  2. App\Tenancy\BelongsToTenant stamps/validates tenant_id on create.
 *  3. Composite unique keys and a composite foreign key (department_id, tenant_id)
 *     make cross-tenant references impossible at the database level.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();          // sent by the app in the X-Tenant header
            $table->string('name', 120);
            $table->string('brand_color', 7)->default('#2F4AD0');
            $table->unsignedInteger('next_employee_number')->default(1001);
            $table->timestamps();
        });

        Schema::create('tenant_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('member');  // App\Enums\TenantRole
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
            // Target of the composite FK from employees.
            $table->unique(['id', 'tenant_id']);
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('department_id');
            $table->string('code', 20);                     // EMP-1024, unique per tenant
            $table->string('name', 120);
            $table->string('email', 190);
            $table->string('phone', 30)->nullable();
            $table->string('job_title', 120);
            $table->string('status', 20)->default('active');
            $table->string('employment_type', 20)->default('full_time');
            $table->date('joined_on');
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'email']);
            $table->index(['tenant_id', 'name']);
            $table->index(['tenant_id', 'status']);

            // An employee can only point at a department of the same tenant.
            $table->foreign(['department_id', 'tenant_id'])
                ->references(['id', 'tenant_id'])
                ->on('departments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('tenant_user');
        Schema::dropIfExists('tenants');
    }
};
