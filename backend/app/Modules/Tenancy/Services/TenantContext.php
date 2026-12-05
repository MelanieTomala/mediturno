<?php

namespace App\Modules\Tenancy\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Throwable;

class TenantContext
{
    private ?Tenant $tenant = null;

    private ?string $appliedDbTenantId = null;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    public function clear(): void
    {
        $this->tenant = null;
    }

    /**
     * Executes a callback scoped to the given tenant and restores the previous context afterwards.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runFor(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;

        $this->set($tenant);
        $this->applyDatabaseSession($tenant);

        try {
            return $callback();
        } finally {
            if ($previous !== null) {
                $this->set($previous);
                $this->applyDatabaseSession($previous);
            } else {
                $this->clear();
                $this->clearDatabaseSession();
            }
        }
    }

    public function applyDatabaseSession(Tenant $tenant): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $target = (string) $tenant->id;

        if ($this->appliedDbTenantId === $target) {
            return;
        }

        DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$target]);
        $this->appliedDbTenantId = $target;
    }

    public function clearDatabaseSession(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if ($this->appliedDbTenantId === null || $this->appliedDbTenantId === '') {
            return;
        }

        try {
            DB::statement("SELECT set_config('app.current_tenant_id', '', false)");
        } catch (Throwable) {
            // Safely ignore if the current PostgreSQL transaction is already aborted.
        } finally {
            $this->appliedDbTenantId = '';
        }
    }
}
