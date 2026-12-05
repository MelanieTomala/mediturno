<?php

namespace App\Modules\Tenancy\Traits;

use App\Exceptions\BusinessRuleException;
use App\Models\Tenant;
use App\Modules\Tenancy\Exceptions\MissingTenantContextException;
use App\Modules\Tenancy\Scopes\TenantScope;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            /** @var TenantContext $context */
            $context = app(TenantContext::class);

            if ($model->getAttribute('tenant_id') === null) {
                if (! $context->hasTenant()) {
                    throw new MissingTenantContextException(
                        "Tenant context is required to create {$model->getTable()} records."
                    );
                }

                $model->setAttribute('tenant_id', $context->id());

                return;
            }

            if ($context->hasTenant() && (int) $model->getAttribute('tenant_id') !== $context->id()) {
                throw BusinessRuleException::unprocessable(
                    'Cannot persist record for a different tenant.',
                    'TENANT_MISMATCH',
                );
            }
        });

        static::updating(function (Model $model): void {
            /** @var TenantContext $context */
            $context = app(TenantContext::class);

            if (
                $model->isDirty('tenant_id')
                && $context->hasTenant()
                && (int) $model->getAttribute('tenant_id') !== $context->id()
            ) {
                throw BusinessRuleException::unprocessable(
                    'Cannot move record to a different tenant.',
                    'TENANT_MISMATCH',
                );
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeWithoutTenantScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(TenantScope::class);
    }
}
