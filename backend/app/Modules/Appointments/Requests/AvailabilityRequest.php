<?php

namespace App\Modules\Appointments\Requests;

use App\Models\Doctor;
use App\Modules\Tenancy\Services\TenantContext;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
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
        [$tz, $maxDays] = $this->resolveDoctorWindowSettings();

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

    /**
     * @return array{0: string, 1: int}
     */
    private function resolveDoctorWindowSettings(): array
    {
        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        /** @var TenantSettingsResolver $settings */
        $settings = app(TenantSettingsResolver::class);

        if ($context->hasTenant()) {
            return [$settings->timezone(), $settings->bookingMaxDaysAhead()];
        }

        $doctorParam = $this->route('doctor');
        $doctorId = $doctorParam instanceof Doctor
            ? $doctorParam->id
            : (is_numeric($doctorParam) ? (int) $doctorParam : null);

        if ($doctorId !== null) {
            $doctor = Doctor::withoutTenantScope()->with('tenant')->find($doctorId);
            $tenant = $doctor?->tenant;

            if ($tenant !== null) {
                $tz = is_string($tenant->timezone) && $tenant->timezone !== ''
                    ? $tenant->timezone
                    : (string) config('mediturno.timezone', 'America/Guayaquil');

                $maxDaysValue = $tenant->setting('booking_max_days_ahead');
                $maxDays = $maxDaysValue !== null
                    ? (int) $maxDaysValue
                    : (int) config('mediturno.booking_max_days_ahead', 60);

                return [$tz, $maxDays];
            }
        }

        return [$settings->timezone(), $settings->bookingMaxDaysAhead()];
    }
}
