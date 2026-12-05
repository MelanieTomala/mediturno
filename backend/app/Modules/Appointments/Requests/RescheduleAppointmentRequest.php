<?php

namespace App\Modules\Appointments\Requests;

use App\Models\Appointment;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RescheduleAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Appointment $appointment */
        $appointment = $this->route('appointment');

        return $this->user()?->can('reschedule', $appointment) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();

        return [
            'starts_at' => ['required', 'date'],
            'doctor_id' => ['nullable', 'integer', Rule::exists('doctors', 'id')->where('tenant_id', $tenantId)],
        ];
    }
}
