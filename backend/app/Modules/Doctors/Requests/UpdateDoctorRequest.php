<?php

namespace App\Modules\Doctors\Requests;

use App\Models\Doctor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Doctor $doctor */
        $doctor = $this->route('doctor');

        return $this->user()?->can('update', $doctor) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Doctor $doctor */
        $doctor = $this->route('doctor');

        if ($this->user()?->isAdmin()) {
            return [
                'name' => ['sometimes', 'required', 'string', 'max:120'],
                'license_number' => [
                    'sometimes',
                    'required',
                    'string',
                    'max:30',
                    Rule::unique('doctors', 'license_number')->ignore($doctor->id),
                ],
                'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
                'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
                'is_active' => ['sometimes', 'boolean'],
                'specialty_ids' => ['sometimes', 'array', 'min:1'],
                'specialty_ids.*' => [
                    'integer',
                    'distinct',
                    Rule::exists('specialties', 'id')->where('is_active', true),
                ],
            ];
        }

        // Doctor updating their own profile may only change phone and bio.
        return [
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
