<?php

namespace App\Modules\Tenancy\Middleware;

use App\Modules\Tenancy\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantMatch
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $tenantId = $this->tenantContext->id();

        if ($user === null || $tenantId === null || $user->tenant_id === null || (int) $user->tenant_id !== $tenantId) {
            return response()->json([
                'message' => 'Authenticated user does not belong to this tenant.',
                'code' => 'TENANT_MISMATCH',
            ], 403);
        }

        return $next($request);
    }
}
