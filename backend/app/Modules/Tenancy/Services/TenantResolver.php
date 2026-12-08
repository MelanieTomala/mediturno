<?php

namespace App\Modules\Tenancy\Services;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class TenantResolver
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

    public function extractSlug(Request $request, bool $allowQueryParam = true): ?string
    {
        $headerSlug = mb_strtolower(trim((string) $request->header('X-Tenant-Slug', '')));

        if ($headerSlug !== '') {
            return $headerSlug;
        }

        if ($allowQueryParam) {
            $querySlug = mb_strtolower(trim((string) $request->query('tenant_slug', '')));

            if ($querySlug !== '') {
                return $querySlug;
            }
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

    public function findBySlug(string $slug): ?Tenant
    {
        $normalized = mb_strtolower(trim($slug));

        if ($normalized === '') {
            return null;
        }

        /** @var array<string, mixed>|null $cached */
        $cached = Cache::remember(
            "tenant:slug:{$normalized}",
            300,
            static function () use ($normalized): ?array {
                $record = Tenant::query()->whereRaw('lower(slug) = ?', [$normalized])->first();

                if ($record === null) {
                    return null;
                }

                return [
                    'id' => $record->id,
                    'name' => $record->name,
                    'slug' => $record->slug,
                    'status' => $record->status->value,
                    'timezone' => $record->timezone,
                    'settings' => $record->settings ?? [],
                ];
            },
        );

        return $this->hydrate($cached);
    }

    public function findById(int $id): ?Tenant
    {
        /** @var array<string, mixed>|null $cached */
        $cached = Cache::remember(
            "tenant:id:{$id}",
            300,
            static function () use ($id): ?array {
                $record = Tenant::query()->find($id);

                if ($record === null) {
                    return null;
                }

                return [
                    'id' => $record->id,
                    'name' => $record->name,
                    'slug' => $record->slug,
                    'status' => $record->status->value,
                    'timezone' => $record->timezone,
                    'settings' => $record->settings ?? [],
                ];
            },
        );

        return $this->hydrate($cached);
    }

    /**
     * @param  array<string, mixed>|Tenant|null  $cached
     */
    private function hydrate(array|Tenant|null $cached): ?Tenant
    {
        if (is_array($cached)) {
            $tenant = new Tenant;
            $tenant->forceFill($cached);
            $tenant->exists = true;

            return $tenant;
        }

        if ($cached instanceof Tenant) {
            return $cached;
        }

        return null;
    }
}
