<?php

namespace App\Modules\Tenancy\Middleware;

use App\Modules\Tenancy\Services\TenantContext;
use App\Modules\Tenancy\Services\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveOptionalTenant
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantResolver $tenantResolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->tenantContext->clear();

        $slug = $this->tenantResolver->extractSlug($request, allowQueryParam: true);

        if ($slug !== null) {
            $tenant = $this->tenantResolver->findBySlug($slug);

            if ($tenant === null) {
                return response()->json([
                    'message' => 'Tenant not found.',
                    'code' => 'TENANT_NOT_FOUND',
                ], 404);
            }

            if ($tenant->isSuspended()) {
                return response()->json([
                    'message' => 'This tenant is currently suspended.',
                    'code' => 'TENANT_SUSPENDED',
                ], 403);
            }

            $this->tenantContext->set($tenant);
            $this->tenantContext->applyDatabaseSession($tenant);

            return $next($request);
        }

        // If an authenticated clinic admin or doctor browses catalog endpoints without an explicit slug,
        // automatically scope them to their own clinic.
        $user = $request->user('sanctum');

        if ($user !== null && ($user->isAdmin() || $user->isDoctor()) && $user->tenant_id !== null) {
            $tenant = $this->tenantResolver->findById((int) $user->tenant_id);

            if ($tenant === null || $tenant->isSuspended()) {
                return response()->json([
                    'message' => 'This tenant is currently suspended.',
                    'code' => 'TENANT_SUSPENDED',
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
