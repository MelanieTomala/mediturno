<?php

namespace App\Modules\Appointments\Requests;

use App\Models\Appointment;
use Illuminate\Foundation\Http\FormRequest;

class CancelAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Appointment $appointment */
        $appointment = $this->route('appointment');

        return $this->user()?->can('cancel', $appointment) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->user()?->isDoctor()) {
            return [
                'cancellation_reason' => ['required', 'string', 'min:3', 'max:500'],
            ];
        }

        return [
            'cancellation_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
