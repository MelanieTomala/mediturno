<?php

namespace App\Modules\Specialties\Services;

use App\Models\Specialty;
use Illuminate\Database\Eloquent\Collection;

class SpecialtyService
{
    /**
     * @return Collection<int, Specialty>
     */
    public function list(bool $includeInactive = false): Collection
    {
        return Specialty::query()
            ->select(['id', 'name', 'description', 'is_active'])
            ->when(! $includeInactive, fn ($q) => $q->active())
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Specialty
    {
        return Specialty::create([
            'name' => trim($data['name']),
            'description' => $data['description'] ?? null,
            'is_active' => true,
        ]);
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

        return $specialty->refresh();
    }

    public function setActive(Specialty $specialty, bool $active): Specialty
    {
        $specialty->update(['is_active' => $active]);

        return $specialty->refresh();
    }
}
