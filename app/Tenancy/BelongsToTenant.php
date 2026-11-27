<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Use on every tenant-owned model.
 *
 * - Reads are filtered to the current tenant by TenantScope.
 * - Creates are stamped with the current tenant's id.
 * - Writing a row for a different tenant than the one in context throws.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model) {
            $context = app(TenantContext::class);

            if (! $context->check()) {
                // Seeders and factories may set tenant_id explicitly without a context.
                if (empty($model->tenant_id)) {
                    throw new MissingTenantException('Cannot create '.class_basename($model).' without a tenant.');
                }

                return;
            }

            if (empty($model->tenant_id)) {
                $model->tenant_id = $context->id();
            } elseif ((int) $model->tenant_id !== $context->id()) {
                throw new MissingTenantException('Cannot write '.class_basename($model).' for another tenant.');
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('tenant_id')) {
                throw new MissingTenantException('tenant_id cannot be changed.');
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
