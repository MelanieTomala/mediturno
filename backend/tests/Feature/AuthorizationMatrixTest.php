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
use Tests\TestCase;

class AuthorizationMatrixTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Guayaquil';

    public function test_guest_access_matrix_allows_public_catalog_and_blocks_protected_routes(): void
    {
        $specialty = Specialty::factory()->create();
        $doctor = Doctor::factory()->create();
        $schedule = Schedule::factory()->for($doctor)->create();
        $blockedSlot = BlockedSlot::factory()->for($doctor)->create();
        $appointment = Appointment::factory()->create(['doctor_id' => $doctor->id, 'specialty_id' => $specialty->id]);
        $notification = Notification::factory()->create();

        // Public routes -> 200
        $this->getJson('/api/v1/health')->assertOk();
        $this->getJson('/api/v1/specialties')->assertOk();
        $this->getJson("/api/v1/specialties/{$specialty->id}")->assertOk();
        $this->getJson('/api/v1/doctors')->assertOk();
        $this->getJson("/api/v1/doctors/{$doctor->id}")->assertOk();

        // Protected routes -> 401
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->putJson('/api/v1/me', [])->assertUnauthorized();
        $this->postJson('/api/v1/auth/logout')->assertUnauthorized();
        $this->putJson("/api/v1/doctors/{$doctor->id}", [])->assertUnauthorized();
        $this->getJson("/api/v1/doctors/{$doctor->id}/schedules")->assertUnauthorized();
        $this->postJson("/api/v1/doctors/{$doctor->id}/schedules", [])->assertUnauthorized();
        $this->putJson("/api/v1/schedules/{$schedule->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/v1/schedules/{$schedule->id}")->assertUnauthorized();
        $this->getJson("/api/v1/doctors/{$doctor->id}/blocked-slots")->assertUnauthorized();
        $this->postJson("/api/v1/doctors/{$doctor->id}/blocked-slots", [])->assertUnauthorized();
        $this->deleteJson("/api/v1/blocked-slots/{$blockedSlot->id}")->assertUnauthorized();
        $this->getJson("/api/v1/doctors/{$doctor->id}/availability?date=2026-12-10")->assertUnauthorized();
        $this->getJson('/api/v1/appointments')->assertUnauthorized();
        $this->getJson("/api/v1/appointments/{$appointment->id}")->assertUnauthorized();
        $this->postJson('/api/v1/appointments', [])->assertUnauthorized();
        $this->patchJson("/api/v1/appointments/{$appointment->id}/cancel")->assertUnauthorized();
        $this->patchJson("/api/v1/appointments/{$appointment->id}/reschedule", [])->assertUnauthorized();
        $this->patchJson("/api/v1/appointments/{$appointment->id}/status", [])->assertUnauthorized();
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
        $this->patchJson('/api/v1/notifications/read-all')->assertUnauthorized();
        $this->patchJson("/api/v1/notifications/{$notification->id}/read")->assertUnauthorized();
        $this->postJson('/api/v1/specialties', [])->assertUnauthorized();
        $this->postJson('/api/v1/doctors', [])->assertUnauthorized();
        $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized();
        $this->getJson('/api/v1/admin/occupancy')->assertUnauthorized();
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();
    }

    public function test_role_based_authorization_matrix_for_patient_doctor_and_admin(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 08:00:00', self::TZ);
        $this->travelTo($now);

        $admin = User::factory()->admin()->create();
        $patient = Patient::factory()->create();
        $otherPatient = Patient::factory()->create();
        $doctor = Doctor::factory()->create();
        $otherDoctor = Doctor::factory()->create();
        $specialty = Specialty::factory()->create();
        $doctor->specialties()->attach($specialty->id);

        $schedule = Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => 1,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $now->addDays(2)->setTime(9, 0),
            'ends_at' => $now->addDays(2)->setTime(9, 30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Patient restrictions: cannot manage specialties, doctors, schedules, admin endpoints, or update appointment status
        $this->actingAs($patient->user, 'sanctum')->postJson('/api/v1/specialties', ['name' => 'X'])->assertForbidden();
        $this->actingAs($patient->user, 'sanctum')->postJson('/api/v1/doctors', [])->assertForbidden();
        $this->actingAs($patient->user, 'sanctum')->putJson("/api/v1/doctors/{$doctor->id}", ['bio' => 'No'])->assertForbidden();
        $this->actingAs($patient->user, 'sanctum')->postJson("/api/v1/doctors/{$doctor->id}/schedules", [])->assertForbidden();
        $this->actingAs($patient->user, 'sanctum')->getJson("/api/v1/doctors/{$doctor->id}/blocked-slots")->assertForbidden();
        $this->actingAs($patient->user, 'sanctum')->patchJson("/api/v1/appointments/{$appointment->id}/status", ['status' => 'completed'])->assertForbidden();
        $this->actingAs($patient->user, 'sanctum')->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->actingAs($patient->user, 'sanctum')->getJson('/api/v1/admin/users')->assertForbidden();

        // Patient allowed: availability & own appointment view
        $this->actingAs($patient->user, 'sanctum')->getJson("/api/v1/doctors/{$doctor->id}/availability?date=2026-12-09")->assertOk();
        $this->actingAs($patient->user, 'sanctum')->getJson("/api/v1/appointments/{$appointment->id}")->assertOk();
        $this->actingAs($otherPatient->user, 'sanctum')->getJson("/api/v1/appointments/{$appointment->id}")->assertForbidden();

        // Doctor restrictions: cannot book, cannot reschedule, cannot access admin, cannot manage other doctor's schedule/profile
        $this->actingAs($doctor->user, 'sanctum')->postJson('/api/v1/appointments', [])->assertForbidden();
        $this->actingAs($doctor->user, 'sanctum')->patchJson("/api/v1/appointments/{$appointment->id}/reschedule", ['starts_at' => $now->addDays(3)->toIso8601String()])->assertForbidden();
        $this->actingAs($doctor->user, 'sanctum')->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->actingAs($doctor->user, 'sanctum')->postJson('/api/v1/specialties', ['name' => 'Y'])->assertForbidden();
        $this->actingAs($otherDoctor->user, 'sanctum')->putJson("/api/v1/doctors/{$doctor->id}", ['bio' => 'Hijack'])->assertForbidden();
        $this->actingAs($otherDoctor->user, 'sanctum')->deleteJson("/api/v1/schedules/{$schedule->id}")->assertForbidden();

        // Doctor allowed: own profile update, own blocked slots, availability, assigned appointment
        $this->actingAs($doctor->user, 'sanctum')->putJson("/api/v1/doctors/{$doctor->id}", ['bio' => 'Updated bio'])->assertOk();
        $this->actingAs($doctor->user, 'sanctum')->getJson("/api/v1/doctors/{$doctor->id}/blocked-slots")->assertOk();
        $this->actingAs($doctor->user, 'sanctum')->getJson("/api/v1/appointments/{$appointment->id}")->assertOk();

        // Admin restrictions: cannot book as patient, allowed everywhere else
        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/appointments', [])->assertForbidden();
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/dashboard')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/occupancy')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/users')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/appointments/{$appointment->id}")->assertOk();
    }
}
