<?php

namespace App\Modules\Appointments\Requests;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class AvailabilityRequest extends FormRequest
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
        $tz = (string) config('mediturno.timezone', 'America/Guayaquil');
        $maxDays = (int) config('mediturno.booking_max_days_ahead', 60);

        return [
            'date' => [
                'required',
                'date_format:Y-m-d',
                function (string $attribute, mixed $value, Closure $fail) use ($tz, $maxDays): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value, $tz);

                    if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
                        return;
                    }

                    $today = CarbonImmutable::now($tz)->startOfDay();
                    $maxDate = $today->addDays($maxDays);

                    if ($parsed->lt($today)) {
                        $fail('The date must be today or a future date.');

                        return;
                    }

                    if ($parsed->gt($maxDate)) {
                        $fail("The date may not be more than {$maxDays} days in the future.");
                    }
                },
            ],
        ];
    }
}
