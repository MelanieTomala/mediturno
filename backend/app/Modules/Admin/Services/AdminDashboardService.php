<?php

namespace App\Modules\Admin\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Specialty;
use App\Modules\Schedules\Services\SlotGenerator;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Carbon\CarbonImmutable;

class AdminDashboardService
{
    public function __construct(
        private readonly SlotGenerator $slotGenerator,
        private readonly TenantSettingsResolver $settings,
    ) {}

    /**
     * @return array{
     *     totals: array{patients: int, active_doctors: int, active_specialties: int, appointments_today: int},
     *     appointments_by_status: array<string, int>
     * }
     */
    public function getDashboardMetrics(?string $from, ?string $to): array
    {
        $tz = $this->settings->timezone();
        $now = CarbonImmutable::now($tz);
        $todayStart = $now->startOfDay();
        $todayEnd = $now->endOfDay();

        $totals = [
            'patients' => Appointment::query()->distinct('patient_id')->count('patient_id'),
            'active_doctors' => Doctor::query()
                ->active()
                ->whereHas('user', fn ($q) => $q->where('is_active', true))
                ->count(),
            'active_specialties' => Specialty::query()->active()->count(),
            'appointments_today' => Appointment::query()
                ->between($todayStart->toIso8601String(), $todayEnd->toIso8601String())
                ->count(),
        ];

        $statusQuery = Appointment::query();

        if ($from !== null && $from !== '') {
            $fromStart = $this->parseDateBound($from, $tz, endOfDay: false);
            $statusQuery->where('starts_at', '>=', $fromStart->toIso8601String());
        }

        if ($to !== null && $to !== '') {
            $toEnd = $this->parseDateBound($to, $tz, endOfDay: true);
            $statusQuery->where('starts_at', '<=', $toEnd->toIso8601String());
        }

        $counts = $statusQuery
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $appointmentsByStatus = [];
        foreach (AppointmentStatus::cases() as $status) {
            $appointmentsByStatus[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return [
            'totals' => $totals,
            'appointments_by_status' => $appointmentsByStatus,
        ];
    }

    /**
     * @return array{data: list<array{doctor: array{id: int, name: string}, total_slots: int, occupied_slots: int, occupancy_rate: float}>}
     */
    public function getOccupancy(?string $from, ?string $to, ?int $specialtyId): array
    {
        $tz = $this->settings->timezone();
        $now = CarbonImmutable::now($tz);

        $fromDate = $from !== null && $from !== ''
            ? $this->parseDateBound($from, $tz, endOfDay: false)->startOfDay()
            : $now->startOfMonth()->startOfDay();

        $toDate = $to !== null && $to !== ''
            ? $this->parseDateBound($to, $tz, endOfDay: true)->endOfDay()
            : $now->endOfMonth()->endOfDay();

        if ($toDate->lt($fromDate)) {
            $toDate = $fromDate->endOfDay();
        }

        $doctors = Doctor::query()
            ->active()
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->when($specialtyId !== null, fn ($q) => $q->whereHas('specialties', fn ($s) => $s->where('specialties.id', $specialtyId)))
            ->with(['user:id,name', 'schedules'])
            ->orderBy('id')
            ->get();

        if ($doctors->isEmpty()) {
            return ['data' => []];
        }

        $doctorIds = $doctors->pluck('id')->all();

        $occupiedCounts = Appointment::query()
            ->whereIn('doctor_id', $doctorIds)
            ->whereIn('status', [
                AppointmentStatus::Confirmed->value,
                AppointmentStatus::Completed->value,
            ])
            ->between($fromDate->toIso8601String(), $toDate->toIso8601String())
            ->selectRaw('doctor_id, count(*) as total')
            ->groupBy('doctor_id')
            ->pluck('total', 'doctor_id');

        $rows = [];

        foreach ($doctors as $doctor) {
            $totalSlots = 0;

            for ($cursor = $fromDate; $cursor->lte($toDate); $cursor = $cursor->addDay()) {
                $totalSlots += count($this->slotGenerator->generateForDate($doctor->schedules, $cursor));
            }

            $occupiedSlots = (int) ($occupiedCounts[$doctor->id] ?? 0);
            $occupancyRate = $totalSlots > 0 ? round(($occupiedSlots / $totalSlots) * 100, 1) : 0.0;

            $rows[] = [
                'doctor' => [
                    'id' => $doctor->id,
                    'name' => $doctor->user->name,
                ],
                'total_slots' => $totalSlots,
                'occupied_slots' => $occupiedSlots,
                'occupancy_rate' => $occupancyRate,
            ];
        }

        return ['data' => $rows];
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
