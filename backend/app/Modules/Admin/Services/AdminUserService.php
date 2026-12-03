<?php

namespace App\Modules\Admin\Services;

use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AdminUserService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $query = User::query()->with(['patient', 'doctor']);

        if (! empty($filters['role'])) {
            $query->where('role', (string) $filters['role']);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($sub) use ($like): void {
                $sub->where('name', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like);
            });
        }

        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $query->orderBy('id')->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $role = Role::from((string) $data['role']);

            $user = User::create([
                'name' => $data['name'],
                'email' => mb_strtolower(trim((string) $data['email'])),
                'password' => $data['password'],
                'role' => $role,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            if ($role === Role::Patient) {
                Patient::create([
                    'user_id' => $user->id,
                    'document_number' => $data['document_number'],
                    'birth_date' => $data['birth_date'] ?? null,
                    'phone' => $data['phone'] ?? null,
                ]);
            }

            return $user->load(['patient', 'doctor']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $userFields = [];

            if (array_key_exists('name', $data)) {
                $userFields['name'] = $data['name'];
            }

            if (array_key_exists('email', $data)) {
                $userFields['email'] = mb_strtolower(trim((string) $data['email']));
            }

            if (isset($data['password']) && $data['password'] !== '') {
                $userFields['password'] = $data['password'];
            }

            if ($userFields !== []) {
                $user->update($userFields);
            }

            if ($user->patient !== null) {
                $patientFields = array_intersect_key(
                    $data,
                    array_flip(['document_number', 'birth_date', 'phone']),
                );

                if ($patientFields !== []) {
                    $user->patient->update($patientFields);
                }
            }

            return $user->fresh(['patient', 'doctor']);
        });
    }

    public function toggleActive(User $actor, User $target): User
    {
        if ($actor->id === $target->id) {
            throw BusinessRuleException::unprocessable(
                'You cannot deactivate your own account.',
                'SELF_DEACTIVATION',
            );
        }

        $target->is_active = ! $target->is_active;
        $target->save();

        if (! $target->is_active) {
            $target->tokens()->delete();
        }

        return $target->fresh(['patient', 'doctor']);
    }
}
