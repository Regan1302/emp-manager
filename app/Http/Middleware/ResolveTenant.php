<?php

namespace App\Http\Middleware;

use App\Enums\TenantRole;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the tenant from the `X-Tenant` header (the tenant code) and checks
 * that the authenticated user is a member of it. Must run after auth:sanctum.
 */
class ResolveTenant
{
    public const HEADER = 'X-Tenant';

    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $code = trim((string) $request->header(self::HEADER));

        if ($code === '') {
            return response()->json(['message' => 'Choose an organisation to continue.'], 400);
        }

        $tenant = $request->user()?->tenants()->where('tenants.code', $code)->first();

        if (! $tenant) {
            return response()->json(['message' => 'You don’t have access to this organisation.'], 403);
        }

        $this->context->set($tenant, TenantRole::tryFrom($tenant->pivot->role) ?? TenantRole::Member);

        try {
            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}
