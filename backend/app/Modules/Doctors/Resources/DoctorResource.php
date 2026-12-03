<?php

namespace App\Modules\Doctors\Resources;

use App\Models\Doctor;
use App\Models\Specialty;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Doctor
 */
class DoctorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->user?->name,
            'license_number' => $this->license_number,
            'phone' => $this->phone,
            'bio' => $this->bio,
            'is_active' => $this->is_active,
            'specialties' => $this->whenLoaded(
                'specialties',
                fn () => $this->specialties->map(fn (Specialty $specialty) => [
                    'id' => $specialty->id,
                    'name' => $specialty->name,
                ])->values(),
            ),
        ];
    }
}
