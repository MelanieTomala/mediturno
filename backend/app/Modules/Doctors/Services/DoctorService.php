<?php

namespace App\Modules\Doctors\Services;

use App\Enums\Role;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class DoctorService
{
    /**
     * Paginated list of doctors with eager loading and narrowed SELECT to avoid N+1 queries.
     *
     * @param  array{specialty_id?: int|null, search?: string|null, include_inactive?: bool, per_page?: int}  $filters
     */
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));
        $includeInactive = (bool) ($filters['include_inactive'] ?? false);
        $specialtyId = $filters['specialty_id'] ?? null;
        $search = isset($filters['search']) ? trim((string) $filters['search']) : null;

        return Doctor::query()
            ->select(['doctors.id', 'doctors.user_id', 'doctors.license_number', 'doctors.phone', 'doctors.bio', 'doctors.is_active'])
            ->with([
                'user:id,name,is_active',
                'specialties:id,name',
            ])
            ->when(! $includeInactive, function ($query): void {
                $query->where('doctors.is_active', true)
                    ->whereHas('user', fn ($u) => $u->where('is_active', true));
            })
            ->when($specialtyId !== null, function ($query) use ($specialtyId): void {
                $query->whereHas('specialties', fn ($s) => $s->where('specialties.id', $specialtyId));
            })
            ->when($search !== null && $search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($sub) use ($like): void {
                    $sub->where('doctors.license_number', 'ilike', $like)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'ilike', $like));
                });
            })
            ->orderBy('doctors.id')
            ->paginate($perPage);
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

            $doctor->specialties()->sync($data['specialty_ids']);

            return $doctor->load(['user:id,name,is_active', 'specialties:id,name']);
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
                    $doctor->specialties()->sync($data['specialty_ids']);
                }
            } else {
                $doctorFields = array_intersect_key($data, array_flip(['phone', 'bio']));
                if ($doctorFields !== []) {
                    $doctor->update($doctorFields);
                }
            }

            return $doctor->fresh(['user:id,name,is_active', 'specialties:id,name']);
        });
    }
}
