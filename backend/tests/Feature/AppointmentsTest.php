<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Notification;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AppointmentsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Guayaquil';

    public function test_patient_can_book_valid_appointment_and_triggers_notifications(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 07:00:00', self::TZ);
        $this->travelTo($now);

        [$doctor, $specialty] = $this->createDoctorWithSchedule($now->addDays(2), '08:00:00', '12:00:00', 30);
        $patient = Patient::factory()->create();
        $slotStart = $now->addDays(2)->setTime(9, 0);

        $response = $this->actingAs($patient->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $slotStart->toIso8601String(),
                'reason' => 'Annual checkup',
            ])
            ->assertCreated()
            ->assertJsonStructure([
                'id',
                'status',
                'starts_at',
                'ends_at',
                'reason',
                'patient' => ['id', 'name'],
                'doctor' => ['id', 'name'],
                'specialty' => ['id', 'name'],
                'cancelled_at',
                'cancelled_by',
                'cancellation_reason',
                'previous_starts_at',
                'reschedule_count',
                'can_cancel',
                'can_reschedule',
            ])
            ->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('starts_at', $slotStart->toIso8601String())
            ->assertJsonPath('ends_at', $slotStart->addMinutes(30)->toIso8601String())
            ->assertJsonPath('reason', 'Annual checkup')
            ->assertJsonPath('can_cancel', true)
            ->assertJsonPath('can_reschedule', true);

        $appointmentId = $response->json('id');

        $this->assertDatabaseHas('appointments', [
            'id' => $appointmentId,
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'status' => AppointmentStatus::Confirmed->value,
        ]);

        $this->assertSame(
            1,
            Notification::where('user_id', $patient->user_id)->where('type', 'appointment.confirmed')->count()
        );
        $this->assertSame(
            1,
            Notification::where('user_id', $doctor->user_id)->where('type', 'appointment.confirmed')->count()
        );
    }

    public function test_booking_validation_and_conflict_rules(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 07:00:00', self::TZ);
        $this->travelTo($now);

        $targetDay = $now->addDays(2);
        [$doctor, $specialty] = $this->createDoctorWithSchedule($targetDay, '08:00:00', '12:00:00', 30);
        [$otherDoctor, $otherSpecialty] = $this->createDoctorWithSchedule($targetDay, '08:00:00', '12:00:00', 30);

        $patient = Patient::factory()->create();
        $secondPatient = Patient::factory()->create();
        $admin = User::factory()->admin()->create();

        $validStart = $targetDay->setTime(9, 0);

        // Non-patient roles cannot book -> 403
        $this->actingAs($doctor->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $validStart->toIso8601String(),
            ])
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $validStart->toIso8601String(),
            ])
            ->assertForbidden();

        // Inactive specialty -> 422 SPECIALTY_INACTIVE
        $inactiveSpecialty = Specialty::factory()->inactive()->create();
        $doctor->specialties()->attach($inactiveSpecialty->id, ['tenant_id' => $doctor->tenant_id]);

        $this->actingAs($patient->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $inactiveSpecialty->id,
                'starts_at' => $validStart->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'SPECIALTY_INACTIVE');

        // Specialty not offered by doctor -> 422 SPECIALTY_NOT_OFFERED
        $this->actingAs($patient->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $otherSpecialty->id,
                'starts_at' => $validStart->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'SPECIALTY_NOT_OFFERED');

        // Slot outside doctor schedule -> 422 SLOT_OUTSIDE_SCHEDULE
        $this->actingAs($patient->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $targetDay->setTime(9, 15)->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'SLOT_OUTSIDE_SCHEDULE');

        // Slot in the past or > 60 days ahead -> 422 INVALID_SLOT_DATE
        $this->actingAs($patient->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $now->subHour()->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_SLOT_DATE');

        $this->actingAs($patient->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $now->addDays(65)->setTime(9, 0)->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_SLOT_DATE');

        // Blocked slot -> 409 SLOT_BLOCKED
        $blockedStart = $targetDay->setTime(10, 0);
        BlockedSlot::create([
            'doctor_id' => $doctor->id,
            'starts_at' => $blockedStart,
            'ends_at' => $blockedStart->addHour(),
            'reason' => 'Conference',
        ]);

        $this->actingAs($patient->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $blockedStart->toIso8601String(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'SLOT_BLOCKED');

        // First patient books 09:00 successfully
        $this->actingAs($patient->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $validStart->toIso8601String(),
            ])
            ->assertCreated();

        // Second patient trying same doctor & slot -> 409 SLOT_TAKEN
        $this->actingAs($secondPatient->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $validStart->toIso8601String(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'SLOT_TAKEN');

        // Same patient booking another doctor at the exact same time -> 409 PATIENT_OVERLAP
        $this->actingAs($patient->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $otherDoctor->id,
                'specialty_id' => $otherSpecialty->id,
                'starts_at' => $validStart->toIso8601String(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'PATIENT_OVERLAP');
    }

    public function test_listing_role_scoping_filters_authorization_and_no_n_plus_one(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 10:00:00', self::TZ);
        $this->travelTo($now);

        $admin = User::factory()->admin()->create();
        $patientA = Patient::factory()->create();
        $patientB = Patient::factory()->create();
        $doctorA = Doctor::factory()->create();
        $doctorB = Doctor::factory()->create();
        $specialty = Specialty::factory()->create();

        $upcomingA = Appointment::create([
            'patient_id' => $patientA->id,
            'doctor_id' => $doctorA->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $now->addDays(2)->setTime(9, 0),
            'ends_at' => $now->addDays(2)->setTime(9, 30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $pastA = Appointment::create([
            'patient_id' => $patientA->id,
            'doctor_id' => $doctorB->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $now->subDays(3)->setTime(9, 0),
            'ends_at' => $now->subDays(3)->setTime(9, 30),
            'status' => AppointmentStatus::Completed,
        ]);

        $upcomingB = Appointment::create([
            'patient_id' => $patientB->id,
            'doctor_id' => $doctorB->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $now->addDays(3)->setTime(11, 0),
            'ends_at' => $now->addDays(3)->setTime(11, 30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Patient A sees only their own (2)
        $this->actingAs($patientA->user, 'sanctum')
            ->getJson('/api/v1/appointments')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Doctor A sees only assigned (1)
        $this->actingAs($doctorA->user, 'sanctum')
            ->getJson('/api/v1/appointments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $upcomingA->id);

        // Admin sees all (3) and can filter by status, scope, doctor_id
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/appointments')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/appointments?scope=upcoming&doctor_id='.$doctorB->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $upcomingB->id);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/appointments?scope=past&status=completed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pastA->id);

        // Accessing another user's appointment -> 403
        $this->actingAs($patientA->user, 'sanctum')
            ->getJson("/api/v1/appointments/{$upcomingB->id}")
            ->assertForbidden();

        $this->actingAs($doctorA->user, 'sanctum')
            ->getJson("/api/v1/appointments/{$upcomingB->id}")
            ->assertForbidden();

        // Owner can view
        $this->actingAs($patientA->user, 'sanctum')
            ->getJson("/api/v1/appointments/{$upcomingA->id}")
            ->assertOk()
            ->assertJsonPath('id', $upcomingA->id);

        // N+1 check with extra distinct doctors/patients/specialties
        for ($i = 0; $i < 5; $i++) {
            Appointment::factory()->create([
                'starts_at' => $now->addDays(4 + $i)->setTime(10, 0),
                'ends_at' => $now->addDays(4 + $i)->setTime(10, 30),
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/appointments')
            ->assertOk()
            ->assertJsonCount(8, 'data');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Bounded query count (count + appointments + eager loads for patient/doctor/users/specialty)
        $this->assertLessThanOrEqual(10, count($queries));
    }

    public function test_cancellation_rules_for_patient_doctor_admin_and_invalid_transitions(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 08:00:00', self::TZ);
        $this->travelTo($now);

        $targetDay = $now->addDays(1);
        [$doctor, $specialty] = $this->createDoctorWithSchedule($targetDay, '08:00:00', '12:00:00', 30);
        $patient = Patient::factory()->create();
        $otherPatient = Patient::factory()->create();
        $otherDoctor = Doctor::factory()->create();
        $admin = User::factory()->admin()->create();

        $farSlot = $targetDay->setTime(9, 0);
        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $farSlot,
            'ends_at' => $farSlot->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Unrelated patient/doctor cannot cancel -> 403
        $this->actingAs($otherPatient->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$appointment->id}/cancel")
            ->assertForbidden();

        $this->actingAs($otherDoctor->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$appointment->id}/cancel", [
                'cancellation_reason' => 'Not mine',
            ])
            ->assertForbidden();

        // Patient cancels >= 2h before start -> 200, frees slot, creates notifications
        $this->actingAs($patient->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$appointment->id}/cancel", [
                'cancellation_reason' => 'Schedule conflict',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'cancelled')
            ->assertJsonPath('cancelled_by', $patient->user_id)
            ->assertJsonPath('cancellation_reason', 'Schedule conflict')
            ->assertJsonPath('can_cancel', false);

        $this->assertSame(
            1,
            Notification::where('user_id', $doctor->user_id)->where('type', 'appointment.cancelled')->count()
        );

        // Cancelling an already cancelled appointment -> 422 INVALID_STATUS_TRANSITION
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/appointments/{$appointment->id}/cancel")
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');

        // Freed slot can be re-booked
        $this->actingAs($otherPatient->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $farSlot->toIso8601String(),
            ])
            ->assertCreated();

        // Appointment < 2h away: patient blocked (422), doctor needs reason, doctor succeeds with reason
        $soonStart = $now->addMinutes(90);
        $soonAppointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $soonStart,
            'ends_at' => $soonStart->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->actingAs($patient->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$soonAppointment->id}/cancel")
            ->assertStatus(422)
            ->assertJsonPath('code', 'CANCELLATION_WINDOW_CLOSED');

        // Doctor without cancellation_reason -> 422 validation error
        $this->actingAs($doctor->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$soonAppointment->id}/cancel", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cancellation_reason']);

        // Doctor with reason -> 200 even within 2h window
        $this->actingAs($doctor->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$soonAppointment->id}/cancel", [
                'cancellation_reason' => 'Emergency surgery',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'cancelled')
            ->assertJsonPath('cancelled_by', $doctor->user_id);

        // Admin cancels freely within 2h window without reason -> 200
        $adminTarget = Appointment::create([
            'patient_id' => $otherPatient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $now->addHour(),
            'ends_at' => $now->addMinutes(90),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/appointments/{$adminTarget->id}/cancel")
            ->assertOk()
            ->assertJsonPath('status', 'cancelled')
            ->assertJsonPath('cancelled_by', $admin->id);
    }

    public function test_rescheduling_atomic_success_conflicts_window_and_permissions(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 08:00:00', self::TZ);
        $this->travelTo($now);

        $dayOne = $now->addDays(2);
        $dayTwo = $now->addDays(3);

        [$doctorA, $specialty] = $this->createDoctorWithSchedule($dayOne, '08:00:00', '12:00:00', 30);
        Schedule::create([
            'doctor_id' => $doctorA->id,
            'weekday' => $dayTwo->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        $doctorB = Doctor::factory()->create();
        $doctorB->syncSpecialties([$specialty->id]);
        Schedule::create([
            'doctor_id' => $doctorB->id,
            'weekday' => $dayTwo->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        $patient = Patient::factory()->create();
        $otherPatient = Patient::factory()->create();

        $originalStart = $dayOne->setTime(9, 0);
        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctorA->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $originalStart,
            'ends_at' => $originalStart->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Doctor cannot reschedule -> 403
        $this->actingAs($doctorA->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$appointment->id}/reschedule", [
                'starts_at' => $dayTwo->setTime(10, 0)->toIso8601String(),
            ])
            ->assertForbidden();

        // Occupied slot on doctorB -> 409 SLOT_TAKEN and original stays untouched
        $takenStart = $dayTwo->setTime(9, 0);
        Appointment::create([
            'patient_id' => $otherPatient->id,
            'doctor_id' => $doctorB->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $takenStart,
            'ends_at' => $takenStart->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->actingAs($patient->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$appointment->id}/reschedule", [
                'doctor_id' => $doctorB->id,
                'starts_at' => $takenStart->toIso8601String(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'SLOT_TAKEN');

        $appointment->refresh();
        $this->assertTrue($appointment->starts_at->equalTo($originalStart));
        $this->assertSame(0, $appointment->reschedule_count);

        // Blocked slot -> 409 SLOT_BLOCKED and original stays untouched
        $blockedStart = $dayTwo->setTime(11, 0);
        BlockedSlot::create([
            'doctor_id' => $doctorB->id,
            'starts_at' => $blockedStart,
            'ends_at' => $blockedStart->addMinutes(30),
        ]);

        $this->actingAs($patient->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$appointment->id}/reschedule", [
                'doctor_id' => $doctorB->id,
                'starts_at' => $blockedStart->toIso8601String(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'SLOT_BLOCKED');

        // Valid reschedule to doctorB at 10:00 -> 200
        $newStart = $dayTwo->setTime(10, 0);
        $this->actingAs($patient->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$appointment->id}/reschedule", [
                'doctor_id' => $doctorB->id,
                'starts_at' => $newStart->toIso8601String(),
            ])
            ->assertOk()
            ->assertJsonPath('doctor.id', $doctorB->id)
            ->assertJsonPath('starts_at', $newStart->toIso8601String())
            ->assertJsonPath('ends_at', $newStart->addMinutes(30)->toIso8601String())
            ->assertJsonPath('previous_starts_at', $originalStart->toIso8601String())
            ->assertJsonPath('reschedule_count', 1);

        $this->assertSame(
            1,
            Notification::where('user_id', $patient->user_id)->where('type', 'appointment.rescheduled')->count()
        );

        // Old slot is now free to book
        $this->actingAs($otherPatient->user, 'sanctum')
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctorA->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $originalStart->toIso8601String(),
            ])
            ->assertCreated();

        // Patient rescheduling < 2h before starts_at -> 422 CANCELLATION_WINDOW_CLOSED
        $soonAppointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctorA->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $now->addHour(),
            'ends_at' => $now->addMinutes(90),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->actingAs($patient->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$soonAppointment->id}/reschedule", [
                'starts_at' => $dayTwo->setTime(8, 0)->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'CANCELLATION_WINDOW_CLOSED');
    }

    public function test_status_transitions_to_completed_and_no_show(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 10:00:00', self::TZ);
        $this->travelTo($now);

        $doctor = Doctor::factory()->create();
        $otherDoctor = Doctor::factory()->create();
        $patient = Patient::factory()->create();
        $specialty = Specialty::factory()->create();

        $startedAppointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $now->subMinutes(30),
            'ends_at' => $now,
            'status' => AppointmentStatus::Confirmed,
        ]);

        $futureAppointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $now->addHours(3),
            'ends_at' => $now->addHours(3)->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Patient and unrelated doctor cannot update status -> 403
        $this->actingAs($patient->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$startedAppointment->id}/status", ['status' => 'completed'])
            ->assertForbidden();

        $this->actingAs($otherDoctor->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$startedAppointment->id}/status", ['status' => 'completed'])
            ->assertForbidden();

        // Future appointment cannot be marked completed yet -> 422 INVALID_STATUS_TRANSITION
        $this->actingAs($doctor->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$futureAppointment->id}/status", ['status' => 'completed'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');

        // Assigned doctor marks started appointment as completed -> 200 + notification
        $this->actingAs($doctor->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$startedAppointment->id}/status", ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('status', 'completed');

        $this->assertSame(
            1,
            Notification::where('user_id', $patient->user_id)->where('type', 'appointment.completed')->count()
        );

        // Transitioning from terminal state (completed -> no_show) -> 422 INVALID_STATUS_TRANSITION
        $this->actingAs($doctor->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$startedAppointment->id}/status", ['status' => 'no_show'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');

        // Assigned doctor marks another started appointment as no_show -> 200
        $secondStarted = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $now->subHour(),
            'ends_at' => $now->subMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->actingAs($doctor->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$secondStarted->id}/status", ['status' => 'no_show'])
            ->assertOk()
            ->assertJsonPath('status', 'no_show');

        $this->assertSame(
            1,
            Notification::where('user_id', $patient->user_id)->where('type', 'appointment.no_show')->count()
        );
    }

    /**
     * @return array{0: Doctor, 1: Specialty}
     */
    private function createDoctorWithSchedule(
        CarbonImmutable $date,
        string $startTime,
        string $endTime,
        int $slotMinutes,
    ): array {
        $doctor = Doctor::factory()->create();
        $specialty = Specialty::factory()->create();
        $doctor->syncSpecialties([$specialty->id]);

        Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => $date->dayOfWeek,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'slot_minutes' => $slotMinutes,
        ]);

        return [$doctor, $specialty];
    }
}
