<?php

namespace App\Modules\Tenancy\Scopes;

use App\Modules\Tenancy\Exceptions\MissingTenantContextException;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    /**
     * Fail-closed tenant isolation scope: requires an active TenantContext.
     *
     * @param  Builder<Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        if (! $context->hasTenant()) {
            throw new MissingTenantContextException(
                "Tenant context is required to query {$model->getTable()}."
            );
        }

        $builder->where($model->qualifyColumn('tenant_id'), $context->id());
    }
}
