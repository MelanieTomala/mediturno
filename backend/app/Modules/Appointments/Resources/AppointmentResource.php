<?php

namespace App\Modules\Appointments\Resources;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Appointment
 */
class AppointmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TenantSettingsResolver $settings */
        $settings = app(TenantSettingsResolver::class);

        $tenant = $this->relationLoaded('tenant') ? $this->tenant : null;

        $tz = ($tenant !== null && is_string($tenant->timezone) && $tenant->timezone !== '')
            ? $tenant->timezone
            : $settings->timezone();

        $minHoursValue = $tenant?->setting('cancellation_min_hours');
        $minHours = $minHoursValue !== null
            ? (int) $minHoursValue
            : $settings->cancellationMinHours();

        $startsAt = $this->starts_at->copy()->setTimezone($tz);
        $endsAt = $this->ends_at->copy()->setTimezone($tz);

        $user = $request->user();
        $isConfirmed = $this->status === AppointmentStatus::Confirmed;
        $withinPatientWindow = $startsAt->gte(CarbonImmutable::now($tz)->addHours($minHours));

        $canCancel = $user !== null
            && $isConfirmed
            && $user->can('cancel', $this->resource)
            && (! $user->isPatient() || $withinPatientWindow);

        $canReschedule = $user !== null
            && $isConfirmed
            && $user->can('reschedule', $this->resource)
            && (! $user->isPatient() || $withinPatientWindow);

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt->toIso8601String(),
            'reason' => $this->reason,
            'tenant' => $this->whenLoaded('tenant', fn () => $this->tenant ? [
                'id' => $this->tenant->id,
                'name' => $this->tenant->name,
                'slug' => $this->tenant->slug,
            ] : null),
            'patient' => [
                'id' => $this->patient->id,
                'name' => $this->patient->user->name,
            ],
            'doctor' => [
                'id' => $this->doctor->id,
                'name' => $this->doctor->user->name,
            ],
            'specialty' => [
                'id' => $this->specialty->id,
                'name' => $this->specialty->name,
            ],
            'cancelled_at' => $this->cancelled_at?->copy()->setTimezone($tz)->toIso8601String(),
            'cancelled_by' => $this->cancelled_by,
            'cancellation_reason' => $this->cancellation_reason,
            'previous_starts_at' => $this->previous_starts_at?->copy()->setTimezone($tz)->toIso8601String(),
            'reschedule_count' => (int) $this->reschedule_count,
            'can_cancel' => $canCancel,
            'can_reschedule' => $canReschedule,
        ];
    }
}
