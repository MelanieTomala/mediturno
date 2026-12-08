<?php

namespace App\Modules\Users\Resources;

use App\Models\User;
use App\Modules\Tenancy\Resources\TenantPublicResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'is_active' => $this->is_active,
            'tenant' => ($this->isAdmin() || $this->isDoctor()) && $this->tenant
                ? (new TenantPublicResource($this->tenant))->resolve($request)
                : null,
            'patient' => $this->isPatient() && $this->patient ? [
                'id' => $this->patient->id,
                'document_number' => $this->patient->document_number,
                'birth_date' => $this->patient->birth_date?->format('Y-m-d'),
                'phone' => $this->patient->phone,
            ] : null,
            'doctor' => $this->isDoctor() && $this->doctor ? [
                'id' => $this->doctor->id,
                'license_number' => $this->doctor->license_number,
                'phone' => $this->doctor->phone,
                'bio' => $this->doctor->bio,
                'is_active' => $this->doctor->is_active,
            ] : null,
        ];
    }
}
