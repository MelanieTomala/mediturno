<?php

namespace App\Modules\Auth\Services;

use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Models\Patient;
use App\Models\User;
use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    /**
     * Registers a new global patient account (user + patient profile) atomically.
     *
     * @param  array<string, mixed>  $data
     * @return array{user: User, token: string}
     */
    public function registerPatient(array $data): array
    {
        $user = DB::transaction(function () use ($data): User {
            $user = User::create([
                'tenant_id' => null,
                'name' => $data['name'],
                'email' => mb_strtolower(trim($data['email'])),
                'password' => $data['password'],
                'role' => Role::Patient,
                'is_active' => true,
            ]);

            Patient::create([
                'user_id' => $user->id,
                'document_number' => $data['document_number'],
                'birth_date' => $data['birth_date'] ?? null,
                'phone' => $data['phone'] ?? null,
            ]);

            return $user;
        });

        $this->loadRoleRelations($user);
        $token = $user->createToken('api')->plainTextToken;

        return ['user' => $user, 'token' => $token];
    }

    /**
     * Authenticates any user role (super_admin, admin, doctor, patient) and returns a Sanctum Bearer token.
     *
     * @return array{user: User, token: string}
     */
    public function login(string $email, string $password): array
    {
        $normalizedEmail = mb_strtolower(trim($email));

        /** @var User|null $user */
        $user = User::withoutTenantScope()
            ->with('tenant')
            ->whereRaw('lower(email) = ?', [$normalizedEmail])
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw new AuthenticationException('Invalid credentials.');
        }

        if (! $user->is_active) {
            throw new BusinessRuleException(
                'Your account is inactive. Please contact an administrator.',
                'USER_INACTIVE',
                403,
            );
        }

        if ($user->isAdmin() || $user->isDoctor()) {
            if ($user->tenant === null || ! $user->tenant->isActive()) {
                throw new BusinessRuleException(
                    'This tenant is currently suspended.',
                    'TENANT_SUSPENDED',
                    403,
                );
            }
        }

        $this->loadRoleRelations($user);
        $token = $user->createToken('api')->plainTextToken;

        return ['user' => $user, 'token' => $token];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }

    /**
     * Updates the authenticated user's own profile. Role and active status are never editable here.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(User $user, array $data): User
    {
        $updated = DB::transaction(function () use ($user, $data): User {
            $userUpdates = [];

            if (array_key_exists('name', $data)) {
                $userUpdates['name'] = $data['name'];
            }

            if (array_key_exists('password', $data)) {
                $userUpdates['password'] = $data['password'];
            }

            if ($userUpdates !== []) {
                $user->update($userUpdates);
            }

            if ($user->isPatient() && $user->patient) {
                $patientUpdates = array_intersect_key($data, array_flip(['phone', 'birth_date']));
                if ($patientUpdates !== []) {
                    $user->patient->update($patientUpdates);
                }
            } elseif ($user->isDoctor() && $user->doctor && array_key_exists('phone', $data)) {
                $user->doctor->update(['phone' => $data['phone']]);
            }

            return $user->refresh();
        });

        $this->loadRoleRelations($updated);

        return $updated;
    }

    public function loadRoleRelations(User $user): void
    {
        if ($user->isPatient()) {
            $user->load('patient');
        } elseif ($user->isDoctor()) {
            $user->load([
                'tenant',
                'doctor' => fn ($query) => $query->withoutGlobalScope(TenantScope::class),
            ]);
        } elseif ($user->isAdmin()) {
            $user->load('tenant');
        }
    }
}
