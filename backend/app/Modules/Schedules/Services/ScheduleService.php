<?php

namespace App\Modules\Schedules\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Schedule;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Validation\ValidationException;

class ScheduleService
{
    public function __construct(
        private readonly SlotGenerator $slotGenerator,
        private readonly TenantSettingsResolver $settings,
    ) {}

    /**
     * @return Collection<int, Schedule>
     */
    public function listForDoctor(Doctor $doctor): Collection
    {
        return $doctor->schedules()
            ->orderBy('weekday')
            ->orderBy('start_time')
            ->get();
    }

    /**
     * @param  array{weekday: int, start_time: string, end_time: string, slot_minutes: int}  $data
     */
    public function create(Doctor $doctor, array $data): Schedule
    {
        $this->assertNoOverlap($doctor->id, $data['weekday'], $data['start_time'], $data['end_time']);

        return $doctor->schedules()->create([
            'weekday' => $data['weekday'],
            'start_time' => $this->normalizeTime($data['start_time']),
            'end_time' => $this->normalizeTime($data['end_time']),
            'slot_minutes' => $data['slot_minutes'],
        ]);
    }

    /**
     * @param  array{weekday: int, start_time: string, end_time: string, slot_minutes: int}  $data
     */
    public function update(Schedule $schedule, array $data): Schedule
    {
        $this->assertNoOverlap(
            $schedule->doctor_id,
            $data['weekday'],
            $data['start_time'],
            $data['end_time'],
            $schedule->id,
        );

        $candidate = $schedule->replicate();
        $candidate->weekday = $data['weekday'];
        $candidate->start_time = $this->normalizeTime($data['start_time']);
        $candidate->end_time = $this->normalizeTime($data['end_time']);
        $candidate->slot_minutes = $data['slot_minutes'];

        $remainingSchedules = Schedule::where('doctor_id', $schedule->doctor_id)
            ->where('id', '!=', $schedule->id)
            ->get()
            ->push($candidate);

        $this->assertFutureAppointmentsRemainCovered($schedule, $remainingSchedules);

        $schedule->update([
            'weekday' => $data['weekday'],
            'start_time' => $this->normalizeTime($data['start_time']),
            'end_time' => $this->normalizeTime($data['end_time']),
            'slot_minutes' => $data['slot_minutes'],
        ]);

        return $schedule->refresh();
    }

    public function delete(Schedule $schedule): void
    {
        $remainingSchedules = Schedule::where('doctor_id', $schedule->doctor_id)
            ->where('id', '!=', $schedule->id)
            ->get();

        $this->assertFutureAppointmentsRemainCovered($schedule, $remainingSchedules);

        $schedule->delete();
    }

    private function assertNoOverlap(
        int $doctorId,
        int $weekday,
        string $startTime,
        string $endTime,
        ?int $ignoreScheduleId = null,
    ): void {
        $start = $this->normalizeTime($startTime);
        $end = $this->normalizeTime($endTime);

        $overlaps = Schedule::query()
            ->where('doctor_id', $doctorId)
            ->where('weekday', $weekday)
            ->when($ignoreScheduleId !== null, fn ($q) => $q->where('id', '!=', $ignoreScheduleId))
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->exists();

        if ($overlaps) {
            throw ValidationException::withMessages([
                'start_time' => ['This schedule overlaps with an existing schedule on the same weekday.'],
            ]);
        }
    }

    /**
     * Ensures no future confirmed appointments for the doctor on the affected weekday
     * are left outside the resulting schedule set.
     *
     * @param  SupportCollection<int, Schedule>  $resultingSchedules
     */
    private function assertFutureAppointmentsRemainCovered(
        Schedule $originalSchedule,
        SupportCollection $resultingSchedules,
    ): void {
        $tz = $this->settings->timezone();

        $futureAppointments = Appointment::query()
            ->confirmed()
            ->where('doctor_id', $originalSchedule->doctor_id)
            ->where('starts_at', '>', CarbonImmutable::now($tz)->toIso8601String())
            ->with(['patient.user:id,name'])
            ->orderBy('starts_at')
            ->get();

        $conflicts = [];

        foreach ($futureAppointments as $appointment) {
            $localStart = $appointment->starts_at->copy()->setTimezone($tz);
            if ($localStart->dayOfWeek !== $originalSchedule->weekday) {
                continue;
            }

            $localEnd = $appointment->ends_at->copy()->setTimezone($tz);
            $matched = $this->slotGenerator->findMatchingSlot($resultingSchedules, $localStart);
            if ($matched === null || ! $matched['ends_at']->equalTo($localEnd)) {
                $conflicts[] = [
                    'id' => $appointment->id,
                    'starts_at' => $localStart->toIso8601String(),
                    'patient' => $appointment->patient?->user?->name,
                ];
            }
        }

        if ($conflicts !== []) {
            throw BusinessRuleException::conflict(
                'This schedule change conflicts with existing confirmed appointments.',
                'SCHEDULE_CONFLICT',
                ['conflicts' => $conflicts],
            );
        }
    }

    private function normalizeTime(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
