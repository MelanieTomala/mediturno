<?php

namespace App\Modules\Tenancy\Services;

class TenantSettingsResolver
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function timezone(): string
    {
        $timezone = $this->tenantContext->get()?->timezone;

        if (is_string($timezone) && $timezone !== '') {
            return $timezone;
        }

        return (string) config('mediturno.timezone', 'America/Guayaquil');
    }

    public function cancellationMinHours(): int
    {
        $value = $this->tenantContext->get()?->setting('cancellation_min_hours');

        return $value !== null
            ? (int) $value
            : (int) config('mediturno.cancellation_min_hours', 2);
    }

    public function bookingMaxDaysAhead(): int
    {
        $value = $this->tenantContext->get()?->setting('booking_max_days_ahead');

        return $value !== null
            ? (int) $value
            : (int) config('mediturno.booking_max_days_ahead', 60);
    }

    public function allowPatientOverlap(): bool
    {
        $value = $this->tenantContext->get()?->setting('allow_patient_overlap');

        return $value !== null
            ? (bool) $value
            : (bool) config('mediturno.allow_patient_overlap', false);
    }

    /**
     * @return list<int>
     */
    public function slotMinutes(): array
    {
        $value = $this->tenantContext->get()?->setting('slot_minutes');

        if (is_array($value) && $value !== []) {
            return array_values(array_map('intval', $value));
        }

        /** @var list<int> $default */
        $default = config('mediturno.slot_minutes', [15, 20, 30, 45, 60]);

        return array_values(array_map('intval', $default));
    }

    /**
     * @return array{primary_color: string, logo_url: string|null}
     */
    public function branding(): array
    {
        $tenant = $this->tenantContext->get();

        $primaryColor = $tenant?->setting('branding.primary_color');
        $logoUrl = $tenant?->setting('branding.logo_url');

        return [
            'primary_color' => is_string($primaryColor) && $primaryColor !== '' ? $primaryColor : '#696cff',
            'logo_url' => is_string($logoUrl) && $logoUrl !== '' ? $logoUrl : null,
        ];
    }
}
