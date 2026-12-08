<?php

namespace App\Modules\Appointments\Services;

use App\Enums\AppointmentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Appointment;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Specialty;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Schedules\Services\SlotGenerator;
use App\Modules\Tenancy\Scopes\TenantScope;
use App\Modules\Tenancy\Scopes\UserTenantScope;
use App\Modules\Tenancy\Services\TenantContext;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class AppointmentService
{
    public function __construct(
        private readonly SlotGenerator $slotGenerator,
        private readonly NotificationService $notificationService,
        private readonly TenantContext $tenantContext,
        private readonly TenantSettingsResolver $settings,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForUser(User $user, array $filters): LengthAwarePaginator
    {
        $tz = $this->settings->timezone();

        if ($user->isPatient()) {
            $query = Appointment::withoutTenantScope()
                ->with([
                    'patient.user:id,name',
                    'doctor' => fn ($q) => $q
                        ->withoutGlobalScope(TenantScope::class)
                        ->with(['user' => fn ($u) => $u->withoutGlobalScope(UserTenantScope::class)->select(['id', 'name'])]),
                    'specialty' => fn ($q) => $q
                        ->withoutGlobalScope(TenantScope::class)
                        ->select(['id', 'name']),
                    'tenant',
                ]);

            $patientId = $user->patient?->id;

            if ($patientId === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('patient_id', $patientId);
            }

            if (! empty($filters['tenant_id'])) {
                $query->where('tenant_id', (int) $filters['tenant_id']);
            }
        } else {
            $query = Appointment::query()
                ->with([
                    'patient.user:id,name',
                    'doctor.user:id,name',
                    'specialty:id,name',
                    'tenant',
                ]);

            if ($user->isDoctor()) {
                $doctorId = $user->doctor?->id;

                if ($doctorId === null) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->where('doctor_id', $doctorId);
                }
            } elseif (! empty($filters['patient_id'])) {
                $query->where('patient_id', (int) $filters['patient_id']);
            }
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (! empty($filters['doctor_id']) && ! $user->isDoctor()) {
            $query->where('doctor_id', (int) $filters['doctor_id']);
        }

        if (! empty($filters['specialty_id'])) {
            $query->where('specialty_id', (int) $filters['specialty_id']);
        }

        if (! empty($filters['from'])) {
            $fromBound = $this->parseDateBound((string) $filters['from'], $tz, endOfDay: false);
            $query->where('starts_at', '>=', $fromBound->toIso8601String());
        }

        if (! empty($filters['to'])) {
            $toBound = $this->parseDateBound((string) $filters['to'], $tz, endOfDay: true);
            $query->where('starts_at', '<=', $toBound->toIso8601String());
        }

        $scope = $filters['scope'] ?? null;

        if ($scope === 'upcoming') {
            $query->where('starts_at', '>=', CarbonImmutable::now($tz)->toIso8601String())
                ->orderBy('starts_at')
                ->orderBy('id');
        } elseif ($scope === 'past') {
            $query->where('starts_at', '<', CarbonImmutable::now($tz)->toIso8601String())
                ->orderByDesc('starts_at')
                ->orderByDesc('id');
        } else {
            $query->orderByDesc('starts_at')
                ->orderByDesc('id');
        }

        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $query->paginate($perPage);
    }

    /**
     * @param  array{doctor_id: int|string, specialty_id: int|string, starts_at: string, reason?: string|null}  $data
     */
    public function book(User $user, array $data): Appointment
    {
        $patient = $user->patient;

        if ($patient === null) {
            throw BusinessRuleException::unprocessable(
                'A patient profile is required to book an appointment.',
                'PATIENT_PROFILE_REQUIRED',
            );
        }

        /** @var Doctor|null $targetDoctor */
        $targetDoctor = Doctor::withoutTenantScope()
            ->with('tenant')
            ->find((int) $data['doctor_id']);

        if ($targetDoctor === null) {
            throw BusinessRuleException::unprocessable(
                'The selected doctor does not exist.',
                'DOCTOR_NOT_FOUND',
            );
        }

        if ($targetDoctor->tenant === null || ! $targetDoctor->tenant->isActive()) {
            throw new BusinessRuleException(
                'This tenant is currently suspended.',
                'TENANT_SUSPENDED',
                403,
            );
        }

        return $this->tenantContext->runFor($targetDoctor->tenant, function () use ($patient, $data): Appointment {
            $tz = $this->settings->timezone();
            $maxDays = $this->settings->bookingMaxDaysAhead();
            $allowPatientOverlap = $this->settings->allowPatientOverlap();

            try {
                /** @var Appointment $appointment */
                $appointment = DB::transaction(function () use ($patient, $data, $tz, $maxDays, $allowPatientOverlap): Appointment {
                    /** @var Doctor $doctor */
                    $doctor = Doctor::query()
                        ->with(['user', 'schedules', 'specialties'])
                        ->whereKey((int) $data['doctor_id'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (! $doctor->is_active || ! $doctor->user?->is_active) {
                        throw BusinessRuleException::unprocessable(
                            'The selected doctor is not active.',
                            'DOCTOR_INACTIVE',
                        );
                    }

                    /** @var Specialty|null $specialty */
                    $specialty = Specialty::query()->find((int) $data['specialty_id']);

                    if ($specialty === null) {
                        throw BusinessRuleException::unprocessable(
                            'The selected doctor does not offer this specialty.',
                            'SPECIALTY_NOT_OFFERED',
                        );
                    }

                    if (! $specialty->is_active) {
                        throw BusinessRuleException::unprocessable(
                            'The selected specialty is not active.',
                            'SPECIALTY_INACTIVE',
                        );
                    }

                    if (! $doctor->specialties->contains('id', $specialty->id)) {
                        throw BusinessRuleException::unprocessable(
                            'The selected doctor does not offer this specialty.',
                            'SPECIALTY_NOT_OFFERED',
                        );
                    }

                    $now = CarbonImmutable::now($tz);
                    $startsAt = CarbonImmutable::parse($data['starts_at'], $tz)->setTimezone($tz);
                    $maxAllowed = $now->startOfDay()->addDays($maxDays)->endOfDay();

                    if ($startsAt->lte($now) || $startsAt->gt($maxAllowed)) {
                        throw BusinessRuleException::unprocessable(
                            'The selected appointment time is outside the allowed booking window.',
                            'INVALID_SLOT_DATE',
                        );
                    }

                    $slot = $this->slotGenerator->findMatchingSlot($doctor->schedules, $startsAt);

                    if ($slot === null) {
                        throw BusinessRuleException::unprocessable(
                            'The selected time does not match the doctor schedule.',
                            'SLOT_OUTSIDE_SCHEDULE',
                        );
                    }

                    $endsAt = $slot['ends_at'];

                    $hasBlockedSlot = BlockedSlot::query()
                        ->where('doctor_id', $doctor->id)
                        ->overlapping($startsAt->toIso8601String(), $endsAt->toIso8601String())
                        ->exists();

                    if ($hasBlockedSlot) {
                        throw BusinessRuleException::conflict(
                            'The selected time slot is blocked.',
                            'SLOT_BLOCKED',
                        );
                    }

                    $hasDoctorConflict = Appointment::query()
                        ->confirmed()
                        ->where('doctor_id', $doctor->id)
                        ->overlapping($startsAt->toIso8601String(), $endsAt->toIso8601String())
                        ->exists();

                    if ($hasDoctorConflict) {
                        throw BusinessRuleException::conflict(
                            'The selected time slot is already booked.',
                            'SLOT_TAKEN',
                        );
                    }

                    if (! $allowPatientOverlap) {
                        $hasPatientConflict = Appointment::withoutTenantScope()
                            ->confirmed()
                            ->where('patient_id', $patient->id)
                            ->overlapping($startsAt->toIso8601String(), $endsAt->toIso8601String())
                            ->exists();

                        if ($hasPatientConflict) {
                            throw BusinessRuleException::conflict(
                                'You already have a confirmed appointment during this time.',
                                'PATIENT_OVERLAP',
                            );
                        }
                    }

                    return Appointment::create([
                        'patient_id' => $patient->id,
                        'doctor_id' => $doctor->id,
                        'specialty_id' => $specialty->id,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'status' => AppointmentStatus::Confirmed,
                        'reason' => $data['reason'] ?? null,
                    ]);
                });
            } catch (UniqueConstraintViolationException) {
                throw BusinessRuleException::conflict(
                    'The selected time slot is already booked.',
                    'SLOT_TAKEN',
                );
            } catch (QueryException $e) {
                if ($this->isUniqueViolation($e)) {
                    throw BusinessRuleException::conflict(
                        'The selected time slot is already booked.',
                        'SLOT_TAKEN',
                    );
                }

                throw $e;
            }

            $appointment->load([
                'patient.user:id,name',
                'doctor.user:id,name',
                'specialty:id,name',
                'tenant',
            ]);

            $this->notificationService->notifyAppointmentEvent($appointment, 'appointment.confirmed');

            return $appointment;
        });
    }

    public function cancel(User $actor, Appointment $appointment, ?string $reason): Appointment
    {
        $tenant = $this->resolveAppointmentTenant($appointment);

        return $this->tenantContext->runFor($tenant, function () use ($actor, $appointment, $reason): Appointment {
            $tz = $this->settings->timezone();
            $minHours = $this->settings->cancellationMinHours();

            /** @var Appointment $cancelled */
            $cancelled = DB::transaction(function () use ($actor, $appointment, $reason, $tz, $minHours): Appointment {
                /** @var Appointment $locked */
                $locked = Appointment::query()
                    ->whereKey($appointment->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $locked->status->canTransitionTo(AppointmentStatus::Cancelled)) {
                    throw BusinessRuleException::unprocessable(
                        'This appointment cannot be cancelled.',
                        'INVALID_STATUS_TRANSITION',
                    );
                }

                $now = CarbonImmutable::now($tz);

                if ($actor->isPatient() && $locked->starts_at->copy()->setTimezone($tz)->lt($now->addHours($minHours))) {
                    throw BusinessRuleException::unprocessable(
                        "Appointments can only be cancelled at least {$minHours} hours in advance.",
                        'CANCELLATION_WINDOW_CLOSED',
                    );
                }

                $locked->update([
                    'status' => AppointmentStatus::Cancelled,
                    'cancelled_at' => $now,
                    'cancelled_by' => $actor->id,
                    'cancellation_reason' => $reason,
                ]);

                return $locked;
            });

            $cancelled->load([
                'patient.user:id,name',
                'doctor.user:id,name',
                'specialty:id,name',
                'tenant',
            ]);

            $this->notificationService->notifyAppointmentEvent($cancelled, 'appointment.cancelled', [
                'cancellation_reason' => $reason,
                'cancelled_by' => $actor->id,
            ]);

            return $cancelled;
        });
    }

    /**
     * @param  array{starts_at: string, doctor_id?: int|string|null}  $data
     */
    public function reschedule(User $actor, Appointment $appointment, array $data): Appointment
    {
        $tenant = $this->resolveAppointmentTenant($appointment);

        if (! $tenant->isActive()) {
            throw new BusinessRuleException(
                'This tenant is currently suspended.',
                'TENANT_SUSPENDED',
                403,
            );
        }

        return $this->tenantContext->runFor($tenant, function () use ($actor, $appointment, $data): Appointment {
            $tz = $this->settings->timezone();
            $minHours = $this->settings->cancellationMinHours();
            $maxDays = $this->settings->bookingMaxDaysAhead();
            $allowPatientOverlap = $this->settings->allowPatientOverlap();

            $oldStartsAt = null;

            try {
                /** @var Appointment $rescheduled */
                $rescheduled = DB::transaction(function () use (
                    $actor,
                    $appointment,
                    $data,
                    $tz,
                    $minHours,
                    $maxDays,
                    $allowPatientOverlap,
                    &$oldStartsAt,
                ): Appointment {
                    $targetDoctorId = isset($data['doctor_id']) && $data['doctor_id'] !== null
                        ? (int) $data['doctor_id']
                        : $appointment->doctor_id;

                    $doctorIds = array_values(array_unique([$appointment->doctor_id, $targetDoctorId]));
                    sort($doctorIds);

                    Doctor::query()
                        ->whereIn('id', $doctorIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    /** @var Appointment $locked */
                    $locked = Appointment::query()
                        ->whereKey($appointment->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($locked->status !== AppointmentStatus::Confirmed) {
                        throw BusinessRuleException::unprocessable(
                            'Only confirmed appointments can be rescheduled.',
                            'INVALID_STATUS_TRANSITION',
                        );
                    }

                    $now = CarbonImmutable::now($tz);

                    if ($actor->isPatient() && $locked->starts_at->copy()->setTimezone($tz)->lt($now->addHours($minHours))) {
                        throw BusinessRuleException::unprocessable(
                            "Appointments can only be rescheduled at least {$minHours} hours in advance.",
                            'CANCELLATION_WINDOW_CLOSED',
                        );
                    }

                    /** @var Doctor $targetDoctor */
                    $targetDoctor = Doctor::query()
                        ->with(['user', 'schedules', 'specialties'])
                        ->findOrFail($targetDoctorId);

                    if (! $targetDoctor->is_active || ! $targetDoctor->user?->is_active) {
                        throw BusinessRuleException::unprocessable(
                            'The selected doctor is not active.',
                            'DOCTOR_INACTIVE',
                        );
                    }

                    /** @var Specialty $specialty */
                    $specialty = Specialty::query()->findOrFail($locked->specialty_id);

                    if (! $specialty->is_active) {
                        throw BusinessRuleException::unprocessable(
                            'The selected specialty is not active.',
                            'SPECIALTY_INACTIVE',
                        );
                    }

                    if (! $targetDoctor->specialties->contains('id', $specialty->id)) {
                        throw BusinessRuleException::unprocessable(
                            'The selected doctor does not offer this specialty.',
                            'SPECIALTY_NOT_OFFERED',
                        );
                    }

                    $startsAt = CarbonImmutable::parse($data['starts_at'], $tz)->setTimezone($tz);
                    $maxAllowed = $now->startOfDay()->addDays($maxDays)->endOfDay();

                    if ($startsAt->lte($now) || $startsAt->gt($maxAllowed)) {
                        throw BusinessRuleException::unprocessable(
                            'The selected appointment time is outside the allowed booking window.',
                            'INVALID_SLOT_DATE',
                        );
                    }

                    $slot = $this->slotGenerator->findMatchingSlot($targetDoctor->schedules, $startsAt);

                    if ($slot === null) {
                        throw BusinessRuleException::unprocessable(
                            'The selected time does not match the doctor schedule.',
                            'SLOT_OUTSIDE_SCHEDULE',
                        );
                    }

                    $endsAt = $slot['ends_at'];

                    $hasBlockedSlot = BlockedSlot::query()
                        ->where('doctor_id', $targetDoctor->id)
                        ->overlapping($startsAt->toIso8601String(), $endsAt->toIso8601String())
                        ->exists();

                    if ($hasBlockedSlot) {
                        throw BusinessRuleException::conflict(
                            'The selected time slot is blocked.',
                            'SLOT_BLOCKED',
                        );
                    }

                    $hasDoctorConflict = Appointment::query()
                        ->confirmed()
                        ->where('doctor_id', $targetDoctor->id)
                        ->whereKeyNot($locked->id)
                        ->overlapping($startsAt->toIso8601String(), $endsAt->toIso8601String())
                        ->exists();

                    if ($hasDoctorConflict) {
                        throw BusinessRuleException::conflict(
                            'The selected time slot is already booked.',
                            'SLOT_TAKEN',
                        );
                    }

                    if (! $allowPatientOverlap) {
                        $hasPatientConflict = Appointment::withoutTenantScope()
                            ->confirmed()
                            ->where('patient_id', $locked->patient_id)
                            ->whereKeyNot($locked->id)
                            ->overlapping($startsAt->toIso8601String(), $endsAt->toIso8601String())
                            ->exists();

                        if ($hasPatientConflict) {
                            throw BusinessRuleException::conflict(
                                'You already have a confirmed appointment during this time.',
                                'PATIENT_OVERLAP',
                            );
                        }
                    }

                    $oldStartsAt = $locked->starts_at->copy()->setTimezone($tz);

                    $locked->update([
                        'previous_starts_at' => $oldStartsAt,
                        'reschedule_count' => $locked->reschedule_count + 1,
                        'doctor_id' => $targetDoctor->id,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                    ]);

                    return $locked;
                });
            } catch (UniqueConstraintViolationException) {
                throw BusinessRuleException::conflict(
                    'The selected time slot is already booked.',
                    'SLOT_TAKEN',
                );
            } catch (QueryException $e) {
                if ($this->isUniqueViolation($e)) {
                    throw BusinessRuleException::conflict(
                        'The selected time slot is already booked.',
                        'SLOT_TAKEN',
                    );
                }

                throw $e;
            }

            $rescheduled->load([
                'patient.user:id,name',
                'doctor.user:id,name',
                'specialty:id,name',
                'tenant',
            ]);

            $this->notificationService->notifyAppointmentEvent($rescheduled, 'appointment.rescheduled', [
                'previous_starts_at' => $oldStartsAt?->toIso8601String(),
            ]);

            return $rescheduled;
        });
    }

    public function updateStatus(User $actor, Appointment $appointment, AppointmentStatus $targetStatus): Appointment
    {
        $tenant = $this->resolveAppointmentTenant($appointment);

        return $this->tenantContext->runFor($tenant, function () use ($appointment, $targetStatus): Appointment {
            $tz = $this->settings->timezone();

            /** @var Appointment $updated */
            $updated = DB::transaction(function () use ($appointment, $targetStatus, $tz): Appointment {
                /** @var Appointment $locked */
                $locked = Appointment::query()
                    ->whereKey($appointment->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $locked->status->canTransitionTo($targetStatus)) {
                    throw BusinessRuleException::unprocessable(
                        'Invalid appointment status transition.',
                        'INVALID_STATUS_TRANSITION',
                    );
                }

                if ($locked->starts_at->copy()->setTimezone($tz)->gt(CarbonImmutable::now($tz))) {
                    throw BusinessRuleException::unprocessable(
                        'Cannot mark an appointment before its scheduled start time.',
                        'INVALID_STATUS_TRANSITION',
                    );
                }

                $locked->update([
                    'status' => $targetStatus,
                ]);

                return $locked;
            });

            $updated->load([
                'patient.user:id,name',
                'doctor.user:id,name',
                'specialty:id,name',
                'tenant',
            ]);

            $this->notificationService->notifyAppointmentEvent($updated, 'appointment.'.$targetStatus->value);

            return $updated;
        });
    }

    private function resolveAppointmentTenant(Appointment $appointment): Tenant
    {
        if ($appointment->relationLoaded('tenant') && $appointment->tenant !== null) {
            return $appointment->tenant;
        }

        return Tenant::query()->findOrFail($appointment->tenant_id);
    }

    private function parseDateBound(string $value, string $timezone, bool $endOfDay): CarbonImmutable
    {
        $parsed = CarbonImmutable::parse($value, $timezone)->setTimezone($timezone);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) === 1) {
            return $endOfDay ? $parsed->endOfDay() : $parsed->startOfDay();
        }

        return $parsed;
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return (string) $exception->getCode() === '23505'
            || (string) ($exception->errorInfo[0] ?? '') === '23505';
    }
}
