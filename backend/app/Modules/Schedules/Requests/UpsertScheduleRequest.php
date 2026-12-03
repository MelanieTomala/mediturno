<?php

namespace App\Modules\Schedules\Requests;

use App\Models\Doctor;
use App\Models\Schedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $schedule = $this->route('schedule');
        if ($schedule instanceof Schedule) {
            return $this->user()?->can('manage', $schedule) ?? false;
        }

        $doctor = $this->route('doctor');
        if ($doctor instanceof Doctor) {
            return $this->user()?->can('manageForDoctor', [Schedule::class, $doctor]) ?? false;
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'weekday' => ['required', 'integer', 'between:0,6'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'slot_minutes' => ['required', 'integer', Rule::in(config('mediturno.slot_minutes', [15, 20, 30, 45, 60]))],
        ];
    }
}
