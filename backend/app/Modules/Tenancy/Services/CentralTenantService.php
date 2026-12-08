<?php

namespace App\Modules\Tenancy\Services;

use App\Enums\Role;
use App\Enums\TenantStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CentralTenantService
{
    /**
     * @param  array{status?: string|null, search?: string|null, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));
        $status = isset($filters['status']) ? trim((string) $filters['status']) : null;
        $search = isset($filters['search']) ? trim((string) $filters['search']) : null;

        return Tenant::query()
            ->when($status !== null && $status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== null && $search !== '', function ($q) use ($search): void {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->where('name', 'ilike', $like)
                        ->orWhere('slug', 'ilike', $like);
                });
            })
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Creates a tenant and its initial clinic admin user atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Tenant
    {
        return DB::transaction(function () use ($data): Tenant {
            $tenant = Tenant::create([
                'name' => $data['name'],
                'slug' => mb_strtolower(trim((string) $data['slug'])),
                'status' => TenantStatus::Active,
                'timezone' => $data['timezone'] ?? (string) config('mediturno.timezone', 'America/Guayaquil'),
                'settings' => $data['settings'] ?? [],
            ]);

            $admin = $data['admin'];

            User::withoutTenantScope()->create([
                'tenant_id' => $tenant->id,
                'name' => $admin['name'],
                'email' => mb_strtolower(trim((string) $admin['email'])),
                'password' => $admin['password'],
                'role' => Role::Admin,
                'is_active' => true,
            ]);

            return $tenant;
        });
    }

    /**
     * Updates tenant metadata and merges partial settings cleanly.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Tenant $tenant, array $data): Tenant
    {
        $updates = array_intersect_key($data, array_flip(['name', 'timezone']));

        if (array_key_exists('settings', $data) && is_array($data['settings'])) {
            $updates['settings'] = $this->mergeSettings($tenant->settings ?? [], $data['settings']);
        }

        if ($updates !== []) {
            $tenant->update($updates);
        }

        return $tenant->refresh();
    }

    public function suspend(Tenant $tenant): Tenant
    {
        $tenant->update(['status' => TenantStatus::Suspended]);

        return $tenant->refresh();
    }

    public function activate(Tenant $tenant): Tenant
    {
        $tenant->update(['status' => TenantStatus::Active]);

        return $tenant->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function platformMetrics(): array
    {
        $activeTenants = Tenant::query()->where('status', TenantStatus::Active->value)->count();
        $suspendedTenants = Tenant::query()->where('status', TenantStatus::Suspended->value)->count();

        return [
            'totals' => [
                'tenants' => $activeTenants + $suspendedTenants,
                'active_tenants' => $activeTenants,
                'suspended_tenants' => $suspendedTenants,
                'users' => User::withoutTenantScope()->where('role', '<>', Role::SuperAdmin->value)->count(),
                'doctors' => Doctor::withoutTenantScope()->count(),
                'patients' => Patient::query()->count(),
                'appointments' => Appointment::withoutTenantScope()->count(),
            ],
        ];
    }

    /**
     * Merges tenant settings preserving unspecified keys while replacing list values (e.g. slot_minutes).
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    private function mergeSettings(array $current, array $incoming): array
    {
        foreach ($incoming as $key => $value) {
            if ($key === 'branding' && is_array($value) && isset($current['branding']) && is_array($current['branding'])) {
                $current['branding'] = array_merge($current['branding'], $value);
            } else {
                $current[$key] = $value;
            }
        }

        return $current;
    }
}
