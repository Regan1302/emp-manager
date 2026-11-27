<?php

namespace App\Tenancy;

use App\Enums\TenantRole;
use App\Models\Tenant;

/**
 * The tenant the current request (or job/command) runs for.
 *
 * Bound as a *scoped* singleton, so it is reset between requests even under
 * Octane. Reading the id when no tenant is set throws: tenant-owned queries
 * fail closed instead of silently returning every tenant's rows.
 */
class TenantContext
{
    private ?Tenant $tenant = null;

    private ?TenantRole $role = null;

    public function set(Tenant $tenant, ?TenantRole $role = null): void
    {
        $this->tenant = $tenant;
        $this->role = $role;
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->role = null;
    }

    public function check(): bool
    {
        return $this->tenant !== null;
    }

    public function tenant(): Tenant
    {
        return $this->tenant ?? throw new MissingTenantException;
    }

    public function id(): int
    {
        return $this->tenant()->getKey();
    }

    public function role(): ?TenantRole
    {
        return $this->role;
    }

    /**
     * Run a callback as a tenant (seeders, queued jobs, console commands),
     * restoring the previous context afterwards.
     */
    public function runAs(Tenant $tenant, callable $callback, ?TenantRole $role = null): mixed
    {
        [$prevTenant, $prevRole] = [$this->tenant, $this->role];
        $this->set($tenant, $role);

        try {
            return $callback($tenant);
        } finally {
            $this->tenant = $prevTenant;
            $this->role = $prevRole;
        }
    }
}
