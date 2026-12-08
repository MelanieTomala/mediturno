<?php

namespace App\Modules\Tenancy\Middleware;

use App\Modules\Tenancy\Services\TenantContext;
use App\Modules\Tenancy\Services\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantResolver $tenantResolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->tenantContext->clear();

        $slug = $this->tenantResolver->extractSlug($request, allowQueryParam: false);

        if ($slug === null) {
            return response()->json([
                'message' => 'A tenant identifier is required.',
                'code' => 'TENANT_REQUIRED',
            ], 400);
        }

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

    public function terminate(Request $request, Response $response): void
    {
        $this->tenantContext->clear();
        $this->tenantContext->clearDatabaseSession();
    }
}
