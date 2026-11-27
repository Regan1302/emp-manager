<?php

namespace App\Services;

use App\Models\Tenant;
use App\Tenancy\TenantContext;

/**
 * Per-tenant employee codes (EMP-1001, EMP-1002, ...).
 *
 * The counter lives on the tenant row and is reserved under a row lock, so two
 * concurrent creates in the same tenant never get the same code. Call inside a
 * DB transaction.
 */
class EmployeeCodeGenerator
{
    public const PREFIX = 'EMP-';

    public function __construct(private readonly TenantContext $context) {}

    /** @return list<string> */
    public function reserve(int $count = 1): array
    {
        $tenant = Tenant::query()->whereKey($this->context->id())->lockForUpdate()->firstOrFail();
        $start = $tenant->next_employee_number;

        $tenant->update(['next_employee_number' => $start + $count]);

        return array_map(fn ($n) => self::PREFIX.$n, range($start, $start + $count - 1));
    }

    /** The code the next employee will get. Display only; not reserved. */
    public function peek(): string
    {
        $next = Tenant::query()->whereKey($this->context->id())->value('next_employee_number');

        return self::PREFIX.$next;
    }
}
