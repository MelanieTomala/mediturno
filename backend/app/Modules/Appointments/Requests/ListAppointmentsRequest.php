<?php

namespace App\Modules\Appointments\Requests;

use App\Enums\AppointmentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListAppointmentsRequest extends FormRequest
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
            'status' => ['nullable', 'string', Rule::in(AppointmentStatus::values())],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'doctor_id' => ['nullable', 'integer'],
            'patient_id' => ['nullable', 'integer'],
            'specialty_id' => ['nullable', 'integer'],
            'tenant_id' => ['nullable', 'integer'],
            'scope' => ['nullable', 'string', 'in:upcoming,past'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
