<?php

namespace App\Modules\Tenancy\Scopes;

use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class UserTenantScope implements Scope
{
    /**
     * Scopes User queries to the active tenant when a TenantContext is set.
     * Allows central routes (no active tenant) to query super_admin users cleanly.
     *
     * @param  Builder<Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        if ($context->hasTenant()) {
            $builder->where($model->qualifyColumn('tenant_id'), $context->id());
        }
    }
}
