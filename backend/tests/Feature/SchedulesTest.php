<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchedulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_doctor_can_create_adjacent_schedules_and_overlaps_are_rejected(): void
    {
        $doctor = Doctor::factory()->create();

        // Morning block
        $this->actingAs($doctor->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctor->id}/schedules", [
                'weekday' => 1,
                'start_time' => '08:00',
                'end_time' => '12:00',
                'slot_minutes' => 30,
            ])
            ->assertCreated()
            ->assertJsonPath('start_time', '08:00')
            ->assertJsonPath('end_time', '12:00');

        // Adjacent block (12:00-16:00) is allowed
        $this->actingAs($doctor->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctor->id}/schedules", [
                'weekday' => 1,
                'start_time' => '12:00',
                'end_time' => '16:00',
                'slot_minutes' => 30,
            ])
            ->assertCreated();

        // Overlapping block (11:00-13:00) is rejected with 422
        $this->actingAs($doctor->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctor->id}/schedules", [
                'weekday' => 1,
                'start_time' => '11:00',
                'end_time' => '13:00',
                'slot_minutes' => 30,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_time']);

        // Invalid range and slot duration
        $this->actingAs($doctor->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctor->id}/schedules", [
                'weekday' => 2,
                'start_time' => '14:00',
                'end_time' => '12:00',
                'slot_minutes' => 25,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end_time', 'slot_minutes']);
    }

    public function test_cannot_delete_or_shrink_schedule_with_future_confirmed_appointments(): void
    {
        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create();
        $specialty = Specialty::factory()->create();

        $nextMonday = CarbonImmutable::now('America/Guayaquil')->next('monday')->setTime(11, 0);

        $schedule = Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => $nextMonday->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $nextMonday,
            'ends_at' => $nextMonday->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Shrinking end_time to 10:00 leaves 11:00 appointment outside -> 409
        $this->actingAs($doctor->user, 'sanctum')
            ->putJson("/api/v1/schedules/{$schedule->id}", [
                'weekday' => $nextMonday->dayOfWeek,
                'start_time' => '08:00',
                'end_time' => '10:00',
                'slot_minutes' => 30,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'SCHEDULE_CONFLICT')
            ->assertJsonPath('conflicts.0.id', $appointment->id);

        // Deleting schedule -> 409
        $this->actingAs($doctor->user, 'sanctum')
            ->deleteJson("/api/v1/schedules/{$schedule->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'SCHEDULE_CONFLICT');

        // Expanding to 08:00-13:00 still covers 11:00 -> 200
        $this->actingAs($doctor->user, 'sanctum')
            ->putJson("/api/v1/schedules/{$schedule->id}", [
                'weekday' => $nextMonday->dayOfWeek,
                'start_time' => '08:00',
                'end_time' => '13:00',
                'slot_minutes' => 30,
            ])
            ->assertOk()
            ->assertJsonPath('end_time', '13:00');
    }

    public function test_blocked_slot_rejects_overlap_with_confirmed_appointments_and_succeeds_when_clear(): void
    {
        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create();
        $specialty = Specialty::factory()->create();

        $start = CarbonImmutable::now('America/Guayaquil')->addDays(5)->setTime(9, 0);

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $start,
            'ends_at' => $start->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Blocking 08:00-11:00 conflicts with the 09:00 appointment -> 409
        $this->actingAs($doctor->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctor->id}/blocked-slots", [
                'starts_at' => $start->setTime(8, 0)->toIso8601String(),
                'ends_at' => $start->setTime(11, 0)->toIso8601String(),
                'reason' => 'Congreso',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'SCHEDULE_CONFLICT')
            ->assertJsonPath('conflicts.0.id', $appointment->id)
            ->assertJsonPath('conflicts.0.patient', $patient->user->name);

        // Blocking afternoon 14:00-16:00 has no conflict -> 201
        $created = $this->actingAs($doctor->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctor->id}/blocked-slots", [
                'starts_at' => $start->setTime(14, 0)->toIso8601String(),
                'ends_at' => $start->setTime(16, 0)->toIso8601String(),
                'reason' => 'Reunión',
            ])
            ->assertCreated();

        $this->actingAs($doctor->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctor->id}/blocked-slots")
            ->assertOk()
            ->assertJsonCount(1);

        $this->actingAs($doctor->user, 'sanctum')
            ->deleteJson('/api/v1/blocked-slots/'.$created->json('id'))
            ->assertNoContent();
    }

    public function test_another_doctor_cannot_manage_schedules_or_blocked_slots_but_admin_can(): void
    {
        $doctorA = Doctor::factory()->create();
        $doctorB = Doctor::factory()->create();
        $admin = User::factory()->admin()->create();
        $schedule = Schedule::factory()->for($doctorA)->create();
        $blockedSlot = BlockedSlot::create([
            'doctor_id' => $doctorA->id,
            'starts_at' => CarbonImmutable::now('America/Guayaquil')->addDays(4)->setTime(10, 0),
            'ends_at' => CarbonImmutable::now('America/Guayaquil')->addDays(4)->setTime(12, 0),
            'reason' => 'Conference',
        ]);

        $this->actingAs($doctorB->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctorA->id}/schedules", [
                'weekday' => 3,
                'start_time' => '08:00',
                'end_time' => '12:00',
                'slot_minutes' => 30,
            ])
            ->assertForbidden();

        $this->actingAs($doctorB->user, 'sanctum')
            ->putJson("/api/v1/schedules/{$schedule->id}", [
                'weekday' => $schedule->weekday,
                'start_time' => '08:00',
                'end_time' => '11:00',
                'slot_minutes' => 30,
            ])
            ->assertForbidden();

        $this->actingAs($doctorB->user, 'sanctum')
            ->deleteJson("/api/v1/schedules/{$schedule->id}")
            ->assertForbidden();

        $this->actingAs($doctorB->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctorA->id}/blocked-slots")
            ->assertForbidden();

        $this->actingAs($doctorB->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctorA->id}/blocked-slots", [
                'starts_at' => CarbonImmutable::now('America/Guayaquil')->addDays(6)->setTime(9, 0)->toIso8601String(),
                'ends_at' => CarbonImmutable::now('America/Guayaquil')->addDays(6)->setTime(11, 0)->toIso8601String(),
                'reason' => 'Unauthorized block',
            ])
            ->assertForbidden();

        $this->actingAs($doctorB->user, 'sanctum')
            ->deleteJson("/api/v1/blocked-slots/{$blockedSlot->id}")
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/schedules/{$schedule->id}")
            ->assertNoContent();
    }

    public function test_cannot_change_slot_minutes_when_future_confirmed_appointment_exists(): void
    {
        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create();
        $specialty = Specialty::factory()->create();

        $nextMonday = CarbonImmutable::now('America/Guayaquil')->next('monday')->setTime(9, 0);

        $schedule = Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => $nextMonday->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 60,
        ]);

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $nextMonday,
            'ends_at' => $nextMonday->addMinutes(60),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Changing slot_minutes from 60 to 30 keeps 09:00 on the grid, but changes slot end to 09:30 -> 409
        $this->actingAs($doctor->user, 'sanctum')
            ->putJson("/api/v1/schedules/{$schedule->id}", [
                'weekday' => $nextMonday->dayOfWeek,
                'start_time' => '08:00',
                'end_time' => '12:00',
                'slot_minutes' => 30,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'SCHEDULE_CONFLICT')
            ->assertJsonPath('conflicts.0.id', $appointment->id);
    }

    public function test_list_doctor_schedules_requires_authentication_and_returns_schedules(): void
    {
        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create();

        Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => 1,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        $this->getJson("/api/v1/doctors/{$doctor->id}/schedules")
            ->assertUnauthorized();

        $this->actingAs($patient->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctor->id}/schedules")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.weekday', 1)
            ->assertJsonPath('0.start_time', '08:00');
    }

    public function test_patient_cannot_mutate_schedules_or_access_blocked_slots(): void
    {
        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create();
        $schedule = Schedule::factory()->for($doctor)->create();
        $blockedSlot = BlockedSlot::create([
            'doctor_id' => $doctor->id,
            'starts_at' => CarbonImmutable::now('America/Guayaquil')->addDays(4)->setTime(10, 0),
            'ends_at' => CarbonImmutable::now('America/Guayaquil')->addDays(4)->setTime(12, 0),
            'reason' => 'Meeting',
        ]);

        $this->actingAs($patient->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctor->id}/schedules", [
                'weekday' => 2,
                'start_time' => '08:00',
                'end_time' => '12:00',
                'slot_minutes' => 30,
            ])
            ->assertForbidden();

        $this->actingAs($patient->user, 'sanctum')
            ->putJson("/api/v1/schedules/{$schedule->id}", [
                'weekday' => $schedule->weekday,
                'start_time' => '08:00',
                'end_time' => '11:00',
                'slot_minutes' => 30,
            ])
            ->assertForbidden();

        $this->actingAs($patient->user, 'sanctum')
            ->deleteJson("/api/v1/schedules/{$schedule->id}")
            ->assertForbidden();

        $this->actingAs($patient->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctor->id}/blocked-slots")
            ->assertForbidden();

        $this->actingAs($patient->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctor->id}/blocked-slots", [
                'starts_at' => CarbonImmutable::now('America/Guayaquil')->addDays(6)->setTime(9, 0)->toIso8601String(),
                'ends_at' => CarbonImmutable::now('America/Guayaquil')->addDays(6)->setTime(11, 0)->toIso8601String(),
            ])
            ->assertForbidden();

        $this->actingAs($patient->user, 'sanctum')
            ->deleteJson("/api/v1/blocked-slots/{$blockedSlot->id}")
            ->assertForbidden();
    }

    public function test_updating_schedule_to_overlap_another_block_on_same_weekday_is_rejected(): void
    {
        $doctor = Doctor::factory()->create();

        Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => 1,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        $afternoon = Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => 1,
            'start_time' => '14:00:00',
            'end_time' => '18:00:00',
            'slot_minutes' => 30,
        ]);

        $this->actingAs($doctor->user, 'sanctum')
            ->putJson("/api/v1/schedules/{$afternoon->id}", [
                'weekday' => 1,
                'start_time' => '11:00',
                'end_time' => '15:00',
                'slot_minutes' => 30,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_time']);
    }

    public function test_blocked_slot_rejects_ends_at_before_or_equal_to_starts_at(): void
    {
        $doctor = Doctor::factory()->create();
        $base = CarbonImmutable::now('America/Guayaquil')->addDays(5)->setTime(10, 0);

        $this->actingAs($doctor->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctor->id}/blocked-slots", [
                'starts_at' => $base->toIso8601String(),
                'ends_at' => $base->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ends_at']);

        $this->actingAs($doctor->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctor->id}/blocked-slots", [
                'starts_at' => $base->toIso8601String(),
                'ends_at' => $base->subHour()->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ends_at']);
    }

    public function test_blocked_slots_filter_handles_date_only_bounds_and_validates_query_params(): void
    {
        $doctor = Doctor::factory()->create();
        $targetDay = CarbonImmutable::now('America/Guayaquil')->addDays(10);

        // Earlier day (outside range)
        BlockedSlot::create([
            'doctor_id' => $doctor->id,
            'starts_at' => $targetDay->subDays(2)->setTime(9, 0),
            'ends_at' => $targetDay->subDays(2)->setTime(11, 0),
            'reason' => 'Past block',
        ]);

        // Afternoon on target day (must be included when to=YYYY-MM-DD)
        $matchingSlot = BlockedSlot::create([
            'doctor_id' => $doctor->id,
            'starts_at' => $targetDay->setTime(14, 0),
            'ends_at' => $targetDay->setTime(16, 0),
            'reason' => 'Target day afternoon',
        ]);

        // Later day (outside range)
        BlockedSlot::create([
            'doctor_id' => $doctor->id,
            'starts_at' => $targetDay->addDays(2)->setTime(9, 0),
            'ends_at' => $targetDay->addDays(2)->setTime(11, 0),
            'reason' => 'Future block',
        ]);

        $dateStr = $targetDay->format('Y-m-d');

        $this->actingAs($doctor->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctor->id}/blocked-slots?from={$dateStr}&to={$dateStr}")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $matchingSlot->id);

        // Only `to` provided (no `from`) is valid and includes earlier + target day
        $this->actingAs($doctor->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctor->id}/blocked-slots?to={$dateStr}")
            ->assertOk()
            ->assertJsonCount(2);

        // Invalid date string -> 422
        $this->actingAs($doctor->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctor->id}/blocked-slots?from=not-a-date")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from']);

        // `to` earlier than `from` -> 422
        $nextDayStr = $targetDay->addDay()->format('Y-m-d');
        $this->actingAs($doctor->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctor->id}/blocked-slots?from={$nextDayStr}&to={$dateStr}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['to']);
    }

    public function test_can_delete_or_shrink_schedule_when_only_past_or_cancelled_appointments_exist(): void
    {
        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create();
        $specialty = Specialty::factory()->create();

        $nextMonday = CarbonImmutable::now('America/Guayaquil')->next('monday')->setTime(11, 0);
        $lastMonday = CarbonImmutable::now('America/Guayaquil')->previous('monday')->setTime(11, 0);

        $schedule = Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => $nextMonday->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        // Past confirmed appointment (must not block changes)
        Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $lastMonday,
            'ends_at' => $lastMonday->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Future cancelled appointment (must not block changes)
        Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $nextMonday,
            'ends_at' => $nextMonday->addMinutes(30),
            'status' => AppointmentStatus::Cancelled,
            'cancelled_at' => CarbonImmutable::now('America/Guayaquil'),
        ]);

        $this->actingAs($doctor->user, 'sanctum')
            ->putJson("/api/v1/schedules/{$schedule->id}", [
                'weekday' => $nextMonday->dayOfWeek,
                'start_time' => '08:00',
                'end_time' => '10:00',
                'slot_minutes' => 30,
            ])
            ->assertOk()
            ->assertJsonPath('end_time', '10:00');

        $this->actingAs($doctor->user, 'sanctum')
            ->deleteJson("/api/v1/schedules/{$schedule->id}")
            ->assertNoContent();
    }

    public function test_cannot_change_schedule_weekday_when_future_confirmed_appointment_exists(): void
    {
        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create();
        $specialty = Specialty::factory()->create();

        $nextMonday = CarbonImmutable::now('America/Guayaquil')->next('monday')->setTime(9, 0);

        $schedule = Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => $nextMonday->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $nextMonday,
            'ends_at' => $nextMonday->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->actingAs($doctor->user, 'sanctum')
            ->putJson("/api/v1/schedules/{$schedule->id}", [
                'weekday' => 2,
                'start_time' => '08:00',
                'end_time' => '12:00',
                'slot_minutes' => 30,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'SCHEDULE_CONFLICT')
            ->assertJsonPath('conflicts.0.id', $appointment->id);
    }

    public function test_blocked_slot_succeeds_over_cancelled_appointments(): void
    {
        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create();
        $specialty = Specialty::factory()->create();

        $start = CarbonImmutable::now('America/Guayaquil')->addDays(5)->setTime(9, 0);

        Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $start,
            'ends_at' => $start->addMinutes(30),
            'status' => AppointmentStatus::Cancelled,
            'cancelled_at' => CarbonImmutable::now('America/Guayaquil'),
        ]);

        $this->actingAs($doctor->user, 'sanctum')
            ->postJson("/api/v1/doctors/{$doctor->id}/blocked-slots", [
                'starts_at' => $start->setTime(8, 0)->toIso8601String(),
                'ends_at' => $start->setTime(11, 0)->toIso8601String(),
                'reason' => 'Congreso',
            ])
            ->assertCreated();
    }

    public function test_unauthenticated_requests_to_schedule_and_blocked_slot_endpoints_return_401(): void
    {
        $doctor = Doctor::factory()->create();
        $schedule = Schedule::factory()->for($doctor)->create();
        $blockedSlot = BlockedSlot::create([
            'doctor_id' => $doctor->id,
            'starts_at' => CarbonImmutable::now('America/Guayaquil')->addDays(4)->setTime(10, 0),
            'ends_at' => CarbonImmutable::now('America/Guayaquil')->addDays(4)->setTime(12, 0),
            'reason' => 'Conference',
        ]);

        $this->postJson("/api/v1/doctors/{$doctor->id}/schedules", [])->assertUnauthorized();
        $this->putJson("/api/v1/schedules/{$schedule->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/v1/schedules/{$schedule->id}")->assertUnauthorized();
        $this->getJson("/api/v1/doctors/{$doctor->id}/blocked-slots")->assertUnauthorized();
        $this->postJson("/api/v1/doctors/{$doctor->id}/blocked-slots", [])->assertUnauthorized();
        $this->deleteJson("/api/v1/blocked-slots/{$blockedSlot->id}")->assertUnauthorized();
    }
}
