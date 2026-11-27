<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        // Throws MissingTenantException when no tenant is set (fail closed).
        $builder->where($model->qualifyColumn('tenant_id'), app(TenantContext::class)->id());
    }
}
