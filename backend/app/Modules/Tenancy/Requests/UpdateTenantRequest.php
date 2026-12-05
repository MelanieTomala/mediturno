<?php

namespace App\Modules\Tenancy\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'timezone' => ['sometimes', 'required', 'string', 'timezone:all'],
            'settings' => ['sometimes', 'array'],
            'settings.cancellation_min_hours' => ['sometimes', 'integer', 'min:0', 'max:72'],
            'settings.booking_max_days_ahead' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'settings.allow_patient_overlap' => ['sometimes', 'boolean'],
            'settings.slot_minutes' => ['sometimes', 'array', 'min:1'],
            'settings.slot_minutes.*' => ['integer', 'distinct', 'in:15,20,30,45,60'],
            'settings.branding' => ['sometimes', 'array'],
            'settings.branding.primary_color' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'settings.branding.logo_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
        ];
    }
}
