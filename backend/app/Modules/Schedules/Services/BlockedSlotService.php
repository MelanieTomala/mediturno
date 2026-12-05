<?php

namespace App\Modules\Schedules\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Appointment;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class BlockedSlotService
{
    public function __construct(
        private readonly TenantSettingsResolver $settings,
    ) {}

    /**
     * @return Collection<int, BlockedSlot>
     */
    public function listForDoctor(Doctor $doctor, ?string $from = null, ?string $to = null): Collection
    {
        $tz = $this->settings->timezone();

        $fromBound = $from !== null && $from !== ''
            ? $this->parseDateBound($from, $tz, endOfDay: false)
            : null;

        $toBound = $to !== null && $to !== ''
            ? $this->parseDateBound($to, $tz, endOfDay: true)
            : null;

        if ($fromBound !== null && $toBound !== null && $toBound->lt($fromBound)) {
            throw ValidationException::withMessages([
                'to' => ['The to field must be a date after or equal to from.'],
            ]);
        }

        return $doctor->blockedSlots()
            ->when($fromBound !== null, fn ($q) => $q->where('ends_at', '>', $fromBound->toIso8601String()))
            ->when($toBound !== null, fn ($q) => $q->where('starts_at', '<', $toBound->toIso8601String()))
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * @param  array{starts_at: string, ends_at: string, reason?: string|null}  $data
     */
    public function create(Doctor $doctor, array $data): BlockedSlot
    {
        $tz = $this->settings->timezone();
        $startsAt = CarbonImmutable::parse($data['starts_at'], $tz)->setTimezone($tz);
        $endsAt = CarbonImmutable::parse($data['ends_at'], $tz)->setTimezone($tz);

        $conflictingAppointments = Appointment::query()
            ->confirmed()
            ->where('doctor_id', $doctor->id)
            ->overlapping($startsAt->toIso8601String(), $endsAt->toIso8601String())
            ->with(['patient.user:id,name'])
            ->orderBy('starts_at')
            ->get();

        if ($conflictingAppointments->isNotEmpty()) {
            $conflicts = $conflictingAppointments->map(fn (Appointment $a) => [
                'id' => $a->id,
                'starts_at' => $a->starts_at->copy()->setTimezone($tz)->toIso8601String(),
                'patient' => $a->patient?->user?->name,
            ])->values()->all();

            throw BusinessRuleException::conflict(
                'Confirmed appointments exist in the requested blocked range.',
                'SCHEDULE_CONFLICT',
                ['conflicts' => $conflicts],
            );
        }

        return $doctor->blockedSlots()->create([
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'reason' => $data['reason'] ?? null,
        ]);
    }

    public function delete(BlockedSlot $blockedSlot): void
    {
        $blockedSlot->delete();
    }

    private function parseDateBound(string $value, string $timezone, bool $endOfDay): CarbonImmutable
    {
        $parsed = CarbonImmutable::parse($value, $timezone)->setTimezone($timezone);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) === 1) {
            return $endOfDay ? $parsed->endOfDay() : $parsed->startOfDay();
        }

        return $parsed;
    }
}
