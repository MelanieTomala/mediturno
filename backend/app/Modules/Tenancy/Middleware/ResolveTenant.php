<?php

namespace App\Modules\Tenancy\Middleware;

use App\Models\Tenant;
use App\Modules\Tenancy\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    /**
     * @var list<string>
     */
    private const RESERVED_SUBDOMAINS = [
        'www',
        'api',
        'admin',
        'central',
        'localhost',
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->tenantContext->clear();

        $slug = $this->resolveSlug($request);

        if ($slug === null) {
            return response()->json([
                'message' => 'A tenant identifier is required.',
                'code' => 'TENANT_REQUIRED',
            ], 400);
        }

        /** @var Tenant|null $tenant */
        $tenant = Cache::remember(
            "tenant:slug:{$slug}",
            300,
            static fn (): ?Tenant => Tenant::query()->whereRaw('lower(slug) = ?', [$slug])->first(),
        );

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

    private function resolveSlug(Request $request): ?string
    {
        $headerSlug = mb_strtolower(trim((string) $request->header('X-Tenant-Slug', '')));

        if ($headerSlug !== '') {
            return $headerSlug;
        }

        $host = mb_strtolower(trim($request->getHost()));

        if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        $parts = explode('.', $host);

        // Support both "{slug}.localhost" (local dev) and "{slug}.example.com" (production).
        $isLocalSubdomain = count($parts) >= 2 && end($parts) === 'localhost';
        $isDomainSubdomain = count($parts) >= 3;

        if (! $isLocalSubdomain && ! $isDomainSubdomain) {
            return null;
        }

        $subdomain = $parts[0];

        if ($subdomain === '' || in_array($subdomain, self::RESERVED_SUBDOMAINS, true)) {
            return null;
        }

        return $subdomain;
    }
}
