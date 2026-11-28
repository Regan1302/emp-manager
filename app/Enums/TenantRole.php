<?php

namespace App\Enums;

enum TenantRole: string
{
    case Admin = 'admin';
    case Member = 'member';

    /** Permission names the mobile app checks with PermissionGate / AppRoute. */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => ['employees.view', 'employees.create', 'employees.import', 'employees.delete'],
            self::Member => ['employees.view'],
        };
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }
}
