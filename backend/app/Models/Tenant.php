<?php

namespace App\Models;

use App\Enums\TenantStatus;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'status',
        'timezone',
        'settings',
    ];

    protected static function booted(): void
    {
        $flushCache = static function (Tenant $tenant): void {
            if ($tenant->id !== null) {
                Cache::forget("tenant:id:{$tenant->id}");
            }

            $slug = mb_strtolower((string) $tenant->slug);
            if ($slug !== '') {
                Cache::forget("tenant:slug:{$slug}");
            }

            $originalSlug = mb_strtolower((string) $tenant->getOriginal('slug'));
            if ($originalSlug !== '' && $originalSlug !== $slug) {
                Cache::forget("tenant:slug:{$originalSlug}");
            }
        };

        static::saved($flushCache);
        static::deleted($flushCache);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'settings' => 'array',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', TenantStatus::Active->value);
    }

    public function isActive(): bool
    {
        return $this->status === TenantStatus::Active;
    }

    public function isSuspended(): bool
    {
        return $this->status === TenantStatus::Suspended;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->settings ?? [], $key, $default);
    }
}
