<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Notification;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_middleware_enforces_allowed_roles_and_active_status(): void
    {
        Route::middleware(['api', 'auth:sanctum', 'role:admin'])
            ->get('/api/v1/_test/admin-only', fn () => response()->json(['ok' => true]));

        $admin = User::factory()->admin()->create();
        $patient = User::factory()->patient()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/_test/admin-only')
            ->assertOk();

        $this->actingAs($patient, 'sanctum')
            ->getJson('/api/v1/_test/admin-only')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->actingAs($inactiveAdmin, 'sanctum')
            ->getJson('/api/v1/_test/admin-only')
            ->assertForbidden()
            ->assertJsonPath('code', 'USER_INACTIVE');
    }

    public function test_appointment_policy_enforces_ownership_and_role_permissions(): void
    {
        $admin = User::factory()->admin()->create();
        $patientOwner = Patient::factory()->create();
        $otherPatient = Patient::factory()->create();
        $doctorOwner = Doctor::factory()->create();
        $otherDoctor = Doctor::factory()->create();

        $appointment = Appointment::factory()->create([
            'patient_id' => $patientOwner->id,
            'doctor_id' => $doctorOwner->id,
        ]);

        // Patient owner
        $this->assertTrue(Gate::forUser($patientOwner->user)->allows('view', $appointment));
        $this->assertTrue(Gate::forUser($patientOwner->user)->allows('cancel', $appointment));
        $this->assertTrue(Gate::forUser($patientOwner->user)->allows('reschedule', $appointment));
        $this->assertFalse(Gate::forUser($patientOwner->user)->allows('updateStatus', $appointment));

        // Another patient
        $this->assertFalse(Gate::forUser($otherPatient->user)->allows('view', $appointment));
        $this->assertFalse(Gate::forUser($otherPatient->user)->allows('cancel', $appointment));
        $this->assertFalse(Gate::forUser($otherPatient->user)->allows('reschedule', $appointment));

        // Assigned doctor
        $this->assertTrue(Gate::forUser($doctorOwner->user)->allows('view', $appointment));
        $this->assertTrue(Gate::forUser($doctorOwner->user)->allows('cancel', $appointment));
        $this->assertTrue(Gate::forUser($doctorOwner->user)->allows('updateStatus', $appointment));
        $this->assertFalse(Gate::forUser($doctorOwner->user)->allows('reschedule', $appointment));

        // Another doctor
        $this->assertFalse(Gate::forUser($otherDoctor->user)->allows('view', $appointment));
        $this->assertFalse(Gate::forUser($otherDoctor->user)->allows('cancel', $appointment));
        $this->assertFalse(Gate::forUser($otherDoctor->user)->allows('updateStatus', $appointment));

        // Admin
        $this->assertTrue(Gate::forUser($admin)->allows('view', $appointment));
        $this->assertTrue(Gate::forUser($admin)->allows('cancel', $appointment));
        $this->assertTrue(Gate::forUser($admin)->allows('reschedule', $appointment));
        $this->assertTrue(Gate::forUser($admin)->allows('updateStatus', $appointment));
    }

    public function test_schedule_doctor_and_notification_policies_enforce_ownership(): void
    {
        $admin = User::factory()->admin()->create();
        $doctorA = Doctor::factory()->create();
        $doctorB = Doctor::factory()->create();
        $schedule = Schedule::factory()->for($doctorA)->create();
        $blocked = BlockedSlot::factory()->for($doctorA)->create();
        $notification = Notification::factory()->for($doctorA->user)->create();

        // Schedule & BlockedSlot
        $this->assertTrue(Gate::forUser($doctorA->user)->allows('manage', $schedule));
        $this->assertTrue(Gate::forUser($admin)->allows('manage', $schedule));
        $this->assertFalse(Gate::forUser($doctorB->user)->allows('manage', $schedule));

        $this->assertTrue(Gate::forUser($doctorA->user)->allows('manageBlockedSlot', $blocked));
        $this->assertFalse(Gate::forUser($doctorB->user)->allows('manageBlockedSlot', $blocked));

        // Doctor profile
        $this->assertTrue(Gate::forUser($doctorA->user)->allows('update', $doctorA));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $doctorA));
        $this->assertFalse(Gate::forUser($doctorB->user)->allows('update', $doctorA));

        // Notification
        $this->assertTrue(Gate::forUser($doctorA->user)->allows('markAsRead', $notification));
        $this->assertFalse(Gate::forUser($doctorB->user)->allows('markAsRead', $notification));
        $this->assertFalse(Gate::forUser($admin)->allows('markAsRead', $notification));
    }
}
