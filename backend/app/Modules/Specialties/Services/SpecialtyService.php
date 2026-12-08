<?php

namespace App\Modules\Specialties\Services;

use App\Models\Specialty;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Database\Eloquent\Collection;

class SpecialtyService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * @return Collection<int, Specialty>
     */
    public function list(bool $includeInactive = false, ?int $tenantId = null): Collection
    {
        if ($this->tenantContext->hasTenant()) {
            return Specialty::query()
                ->select(['id', 'tenant_id', 'name', 'description', 'is_active'])
                ->with('tenant:id,name,slug')
                ->when(! $includeInactive, fn ($q) => $q->active())
                ->orderBy('name')
                ->get();
        }

        return Specialty::withoutTenantScope()
            ->select(['id', 'tenant_id', 'name', 'description', 'is_active'])
            ->with('tenant:id,name,slug')
            ->activeTenants()
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->active()
            ->orderBy('name')
            ->get();
    }

    public function findPublic(int $id): Specialty
    {
        if ($this->tenantContext->hasTenant()) {
            return Specialty::query()
                ->with('tenant:id,name,slug')
                ->findOrFail($id);
        }

        return Specialty::withoutTenantScope()
            ->activeTenants()
            ->with('tenant:id,name,slug')
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Specialty
    {
        $specialty = Specialty::create([
            'name' => trim($data['name']),
            'description' => $data['description'] ?? null,
            'is_active' => true,
        ]);

        return $specialty->load('tenant:id,name,slug');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Specialty $specialty, array $data): Specialty
    {
        if (array_key_exists('name', $data)) {
            $data['name'] = trim($data['name']);
        }

        $specialty->update($data);

        return $specialty->refresh()->load('tenant:id,name,slug');
    }

    public function setActive(Specialty $specialty, bool $active): Specialty
    {
        $specialty->update(['is_active' => $active]);

        return $specialty->refresh()->load('tenant:id,name,slug');
    }
}
