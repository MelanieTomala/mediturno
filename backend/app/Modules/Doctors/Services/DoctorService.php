<?php

namespace App\Modules\Doctors\Services;

use App\Enums\Role;
use App\Models\Doctor;
use App\Models\User;
use App\Modules\Tenancy\Scopes\TenantScope;
use App\Modules\Tenancy\Scopes\UserTenantScope;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class DoctorService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * Paginated list of doctors with eager loading and narrowed SELECT to avoid N+1 queries.
     *
     * @param  array{specialty_id?: int|null, tenant_id?: int|null, search?: string|null, include_inactive?: bool, per_page?: int}  $filters
     */
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));
        $includeInactive = (bool) ($filters['include_inactive'] ?? false);
        $specialtyId = $filters['specialty_id'] ?? null;
        $tenantId = $filters['tenant_id'] ?? null;
        $search = isset($filters['search']) ? trim((string) $filters['search']) : null;
        $hasTenant = $this->tenantContext->hasTenant();

        $query = $hasTenant
            ? Doctor::query()
            : Doctor::withoutTenantScope()->activeTenants();

        $query
            ->select([
                'doctors.id',
                'doctors.tenant_id',
                'doctors.user_id',
                'doctors.license_number',
                'doctors.phone',
                'doctors.bio',
                'doctors.is_active',
            ])
            ->with([
                'user' => fn ($q) => $q->withoutGlobalScope(UserTenantScope::class)->select(['id', 'name', 'is_active']),
                'specialties' => fn ($q) => $q->withoutGlobalScope(TenantScope::class)->select(['specialties.id', 'specialties.name']),
                'tenant:id,name,slug',
            ]);

        if (! $hasTenant && $tenantId !== null) {
            $query->where('doctors.tenant_id', $tenantId);
        }

        if (! $includeInactive || ! $hasTenant) {
            $query->where('doctors.is_active', true)
                ->whereHas('user', fn ($u) => $u->withoutGlobalScope(UserTenantScope::class)->where('is_active', true));
        }

        if ($specialtyId !== null) {
            $query->whereHas(
                'specialties',
                fn ($s) => $s->withoutGlobalScope(TenantScope::class)->where('specialties.id', $specialtyId),
            );
        }

        if ($search !== null && $search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($sub) use ($like): void {
                $sub->where('doctors.license_number', 'ilike', $like)
                    ->orWhereHas('user', fn ($u) => $u->withoutGlobalScope(UserTenantScope::class)->where('name', 'ilike', $like));
            });
        }

        return $query->orderBy('doctors.id')->paginate($perPage);
    }

    public function findPublic(int $id): Doctor
    {
        if ($this->tenantContext->hasTenant()) {
            return Doctor::query()
                ->with(['user:id,name,is_active', 'specialties:id,name', 'tenant:id,name,slug'])
                ->findOrFail($id);
        }

        return Doctor::withoutTenantScope()
            ->activeTenants()
            ->with([
                'user' => fn ($q) => $q->withoutGlobalScope(UserTenantScope::class)->select(['id', 'name', 'is_active']),
                'specialties' => fn ($q) => $q->withoutGlobalScope(TenantScope::class)->select(['specialties.id', 'specialties.name']),
                'tenant:id,name,slug',
            ])
            ->findOrFail($id);
    }

    /**
     * Creates a doctor user, professional profile and specialty links atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Doctor
    {
        return DB::transaction(function () use ($data): Doctor {
            $user = User::create([
                'name' => $data['name'],
                'email' => mb_strtolower(trim($data['email'])),
                'password' => $data['password'],
                'role' => Role::Doctor,
                'is_active' => true,
            ]);

            $doctor = Doctor::create([
                'user_id' => $user->id,
                'license_number' => $data['license_number'],
                'phone' => $data['phone'] ?? null,
                'bio' => $data['bio'] ?? null,
                'is_active' => true,
            ]);

            $doctor->syncSpecialties($data['specialty_ids']);

            return $doctor->load(['user:id,name,is_active', 'specialties:id,name', 'tenant:id,name,slug']);
        });
    }

    /**
     * Updates doctor details. Admins can update everything; doctors only update phone & bio.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Doctor $doctor, User $actor, array $data): Doctor
    {
        return DB::transaction(function () use ($doctor, $actor, $data): Doctor {
            if ($actor->isAdmin()) {
                if (array_key_exists('name', $data)) {
                    $doctor->user()->update(['name' => $data['name']]);
                }

                $doctorFields = array_intersect_key(
                    $data,
                    array_flip(['license_number', 'phone', 'bio', 'is_active']),
                );

                if ($doctorFields !== []) {
                    $doctor->update($doctorFields);
                }

                if (array_key_exists('specialty_ids', $data)) {
                    $doctor->syncSpecialties($data['specialty_ids']);
                }
            } else {
                $doctorFields = array_intersect_key($data, array_flip(['phone', 'bio']));
                if ($doctorFields !== []) {
                    $doctor->update($doctorFields);
                }
            }

            return $doctor->fresh(['user:id,name,is_active', 'specialties:id,name', 'tenant:id,name,slug']);
        });
    }
}
