<?php

namespace App\Modules\Appointments\Requests;

use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isPatient() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();

        return [
            'doctor_id' => ['required', 'integer', Rule::exists('doctors', 'id')->where('tenant_id', $tenantId)],
            'specialty_id' => ['required', 'integer', Rule::exists('specialties', 'id')->where('tenant_id', $tenantId)],
            'starts_at' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
