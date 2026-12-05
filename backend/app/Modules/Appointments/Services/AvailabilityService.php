<?php

namespace App\Modules\Appointments\Services;

use App\Models\Appointment;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Modules\Schedules\Services\SlotGenerator;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Carbon\CarbonImmutable;

class AvailabilityService
{
    public function __construct(
        private readonly SlotGenerator $slotGenerator,
        private readonly TenantSettingsResolver $settings,
    ) {}

    /**
     * Returns available discrete slots for a doctor on a given date (YYYY-MM-DD).
     *
     * @return list<array{starts_at: string, ends_at: string}>
     */
    public function getAvailableSlots(Doctor $doctor, string $date): array
    {
        $tz = $this->settings->timezone();

        $doctor->loadMissing(['user', 'schedules']);

        if (! $doctor->is_active || ! $doctor->user?->is_active) {
            return [];
        }

        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $tz)->startOfDay();
        $dayEnd = $day->endOfDay();
        $now = CarbonImmutable::now($tz);

        $slots = $this->slotGenerator->generateForDate($doctor->schedules, $day);

        if ($slots === []) {
            return [];
        }

        $blockedSlots = BlockedSlot::query()
            ->where('doctor_id', $doctor->id)
            ->overlapping($day->toIso8601String(), $dayEnd->toIso8601String())
            ->get(['starts_at', 'ends_at']);

        $confirmedAppointments = Appointment::query()
            ->confirmed()
            ->where('doctor_id', $doctor->id)
            ->overlapping($day->toIso8601String(), $dayEnd->toIso8601String())
            ->get(['starts_at', 'ends_at']);

        $available = [];

        foreach ($slots as $slot) {
            if ($slot['starts_at']->lte($now)) {
                continue;
            }

            $isBlocked = $blockedSlots->contains(
                fn (BlockedSlot $blocked): bool => $blocked->starts_at->lt($slot['ends_at'])
                    && $blocked->ends_at->gt($slot['starts_at'])
            );

            if ($isBlocked) {
                continue;
            }

            $isTaken = $confirmedAppointments->contains(
                fn (Appointment $appointment): bool => $appointment->starts_at->lt($slot['ends_at'])
                    && $appointment->ends_at->gt($slot['starts_at'])
            );

            if ($isTaken) {
                continue;
            }

            $available[] = [
                'starts_at' => $slot['starts_at']->setTimezone($tz)->toIso8601String(),
                'ends_at' => $slot['ends_at']->setTimezone($tz)->toIso8601String(),
            ];
        }

        return $available;
    }
}
