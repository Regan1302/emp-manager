<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "Sign in as guest": every guest gets a throw-away user who is admin of a
 * private sandbox tenant filled with sample data. Guests can try everything
 * (add, import, delete) without touching any real organisation's records.
 */
class GuestWorkspace
{
    public const TENANT_PREFIX = 'guest-';

    public function __construct(private readonly DemoWorkspace $demo) {}

    public function create(): User
    {
        return DB::transaction(function () {
            $suffix = Str::lower(Str::random(12));

            $tenant = Tenant::create([
                'code' => self::TENANT_PREFIX.$suffix,
                'name' => 'Demo workspace',
                'brand_color' => '#2F4AD0',
                'next_employee_number' => 1001,
            ]);

            $user = User::create([
                'name' => 'Guest User',
                'email' => self::TENANT_PREFIX.$suffix.'@guest.invalid',
                'password' => Str::random(40),
            ]);
            // Not mass-assignable: only this class may create guests.
            $user->forceFill(['is_guest' => true])->save();

            $user->tenants()->attach($tenant, ['role' => 'admin', 'is_default' => true]);
            $this->demo->seed($tenant, '@demo.example');

            return $user;
        });
    }

    /** Deletes the guest, their tokens and their sandbox tenant(s). No-op for real users. */
    public function destroy(User $user): void
    {
        if (! $user->is_guest) {
            return;
        }

        DB::transaction(function () use ($user) {
            $tenantIds = $user->tenants()->where('tenants.code', 'like', self::TENANT_PREFIX.'%')->pluck('tenants.id');

            // Explicit order: employees reference departments with ON DELETE RESTRICT.
            Employee::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->delete();
            Department::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->delete();
            Tenant::query()->whereKey($tenantIds)->delete();

            $user->tokens()->delete();
            $user->delete();
        });
    }

    /** Removes guests created more than [$hours] ago. Returns how many were deleted. */
    public function prune(int $hours = 24): int
    {
        $count = 0;

        User::query()
            ->where('is_guest', true)
            ->where('created_at', '<', now()->subHours($hours))
            ->lazyById()
            ->each(function (User $user) use (&$count) {
                $this->destroy($user);
                $count++;
            });

        return $count;
    }
}
