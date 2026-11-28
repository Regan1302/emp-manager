<?php

namespace App\Policies;

use App\Models\User;
use App\Tenancy\TenantContext;

/** Authorises against the user's role in the *current* tenant. */
class EmployeePolicy
{
    public function __construct(private readonly TenantContext $context) {}

    public function viewAny(User $user): bool
    {
        return (bool) $this->context->role()?->can('employees.view');
    }

    public function create(User $user): bool
    {
        return (bool) $this->context->role()?->can('employees.create');
    }

    public function import(User $user): bool
    {
        return (bool) $this->context->role()?->can('employees.import');
    }

    public function delete(User $user): bool
    {
        return (bool) $this->context->role()?->can('employees.delete');
    }
}
