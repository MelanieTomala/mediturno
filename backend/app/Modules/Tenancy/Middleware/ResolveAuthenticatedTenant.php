<?php

namespace App\Modules\Tenancy\Middleware;

use App\Modules\Tenancy\Services\TenantContext;
use App\Modules\Tenancy\Services\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveAuthenticatedTenant
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantResolver $tenantResolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->tenantContext->clear();
        $this->tenantContext->clearDatabaseSession();

        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->isAdmin() || $user->isDoctor()) {
            if ($user->tenant_id === null) {
                return response()->json([
                    'message' => 'This tenant is currently suspended.',
                    'code' => 'TENANT_SUSPENDED',
                ], 403);
            }

            $tenant = $this->tenantResolver->findById((int) $user->tenant_id);

            if ($tenant === null || $tenant->isSuspended()) {
                return response()->json([
                    'message' => 'This tenant is currently suspended.',
                    'code' => 'TENANT_SUSPENDED',
                ], 403);
            }

            $headerSlug = mb_strtolower(trim((string) $request->header('X-Tenant-Slug', '')));

            if ($headerSlug !== '' && $headerSlug !== mb_strtolower($tenant->slug)) {
                return response()->json([
                    'message' => 'Authenticated user does not belong to this tenant.',
                    'code' => 'TENANT_MISMATCH',
                ], 403);
            }

            $this->tenantContext->set($tenant);
            $this->tenantContext->applyDatabaseSession($tenant);
        }

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->tenantContext->clear();
        $this->tenantContext->clearDatabaseSession();
    }
}
