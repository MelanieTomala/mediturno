<?php

namespace App\Modules\Schedules\Requests;

use App\Models\Doctor;
use App\Models\Schedule;
use Illuminate\Foundation\Http\FormRequest;

class StoreBlockedSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Doctor $doctor */
        $doctor = $this->route('doctor');

        return $this->user()?->can('manageForDoctor', [Schedule::class, $doctor]) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
