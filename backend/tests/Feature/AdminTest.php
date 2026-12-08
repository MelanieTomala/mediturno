<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Guayaquil';

    public function test_admin_endpoints_enforce_authentication_and_admin_role(): void
    {
        $patient = Patient::factory()->create();
        $doctor = Doctor::factory()->create();

        // Guest -> 401
        $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized();
        $this->getJson('/api/v1/admin/occupancy')->assertUnauthorized();
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();

        // Patient & Doctor -> 403
        foreach ([$patient->user, $doctor->user] as $actor) {
            $this->actingAs($actor, 'sanctum')->getJson('/api/v1/admin/dashboard')->assertForbidden();
            $this->actingAs($actor, 'sanctum')->getJson('/api/v1/admin/occupancy')->assertForbidden();
            $this->actingAs($actor, 'sanctum')->getJson('/api/v1/admin/users')->assertForbidden();
            $this->actingAs($actor, 'sanctum')->postJson('/api/v1/admin/users', [])->assertForbidden();
            $this->actingAs($actor, 'sanctum')->patchJson("/api/v1/admin/users/{$patient->user_id}/toggle-active")->assertForbidden();
        }
    }

    public function test_admin_dashboard_returns_aggregated_metrics_and_date_filtering(): void
    {
        $now = CarbonImmutable::parse('2026-12-10 10:00:00', self::TZ);
        $this->travelTo($now);

        $admin = User::factory()->admin()->create();
        $patientA = Patient::factory()->create();
        $patientB = Patient::factory()->create();

        $activeDoctor = Doctor::factory()->create();
        Doctor::factory()->inactive()->create();

        $activeSpecialty = Specialty::factory()->create();
        Specialty::factory()->inactive()->create();

        // Today: 1 confirmed
        Appointment::create([
            'patient_id' => $patientA->id,
            'doctor_id' => $activeDoctor->id,
            'specialty_id' => $activeSpecialty->id,
            'starts_at' => $now->setTime(14, 0),
            'ends_at' => $now->setTime(14, 30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Inside range (Dec 5): 1 completed
        Appointment::create([
            'patient_id' => $patientB->id,
            'doctor_id' => $activeDoctor->id,
            'specialty_id' => $activeSpecialty->id,
            'starts_at' => CarbonImmutable::parse('2026-12-05 09:00:00', self::TZ),
            'ends_at' => CarbonImmutable::parse('2026-12-05 09:30:00', self::TZ),
            'status' => AppointmentStatus::Completed,
        ]);

        // Outside range (Nov 10): 1 cancelled
        Appointment::create([
            'patient_id' => $patientA->id,
            'doctor_id' => $activeDoctor->id,
            'specialty_id' => $activeSpecialty->id,
            'starts_at' => CarbonImmutable::parse('2026-11-10 09:00:00', self::TZ),
            'ends_at' => CarbonImmutable::parse('2026-11-10 09:30:00', self::TZ),
            'status' => AppointmentStatus::Cancelled,
            'cancelled_at' => CarbonImmutable::parse('2026-11-09 09:00:00', self::TZ),
            'cancelled_by' => $patientA->user_id,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/dashboard?from=2026-12-01&to=2026-12-31')
            ->assertOk()
            ->assertExactJson([
                'totals' => [
                    'patients' => 2,
                    'active_doctors' => 1,
                    'active_specialties' => 1,
                    'appointments_today' => 1,
                ],
                'appointments_by_status' => [
                    'confirmed' => 1,
                    'cancelled' => 0,
                    'completed' => 1,
                    'no_show' => 0,
                ],
            ]);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(9, count($queries));
    }

    public function test_admin_occupancy_calculates_rates_filters_by_specialty_and_avoids_n_plus_one(): void
    {
        // Dec 7, 2026 is a Monday. Test single-day range 2026-12-07..2026-12-07.
        $monday = CarbonImmutable::parse('2026-12-07 08:00:00', self::TZ);
        $this->travelTo($monday);

        $admin = User::factory()->admin()->create();
        $cardiology = Specialty::factory()->create(['name' => 'Cardiology']);
        $dermatology = Specialty::factory()->create(['name' => 'Dermatology']);

        // Doctor 1: Monday 08:00-10:00 (30-min slots = 4 total slots)
        $doctorOne = Doctor::factory()->create();
        $doctorOne->syncSpecialties([$cardiology->id]);
        Schedule::create([
            'doctor_id' => $doctorOne->id,
            'weekday' => $monday->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'slot_minutes' => 30,
        ]);

        // Doctor 2: Dermatology, Monday 08:00-09:00 (30-min slots = 2 total slots)
        $doctorTwo = Doctor::factory()->create();
        $doctorTwo->syncSpecialties([$dermatology->id]);
        Schedule::create([
            'doctor_id' => $doctorTwo->id,
            'weekday' => $monday->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
            'slot_minutes' => 30,
        ]);

        $patient = Patient::factory()->create();

        // Doctor 1 has: 1 confirmed + 1 completed (= 2 occupied) + 1 cancelled + 1 no_show (excluded)
        Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctorOne->id,
            'specialty_id' => $cardiology->id,
            'starts_at' => $monday->setTime(8, 0),
            'ends_at' => $monday->setTime(8, 30),
            'status' => AppointmentStatus::Confirmed,
        ]);
        Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctorOne->id,
            'specialty_id' => $cardiology->id,
            'starts_at' => $monday->setTime(8, 30),
            'ends_at' => $monday->setTime(9, 0),
            'status' => AppointmentStatus::Completed,
        ]);
        Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctorOne->id,
            'specialty_id' => $cardiology->id,
            'starts_at' => $monday->setTime(9, 0),
            'ends_at' => $monday->setTime(9, 30),
            'status' => AppointmentStatus::Cancelled,
            'cancelled_at' => $monday->subDay(),
            'cancelled_by' => $patient->user_id,
        ]);
        Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctorOne->id,
            'specialty_id' => $cardiology->id,
            'starts_at' => $monday->setTime(9, 30),
            'ends_at' => $monday->setTime(10, 0),
            'status' => AppointmentStatus::NoShow,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/admin/occupancy?from=2026-12-07&to=2026-12-07&specialty_id={$cardiology->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.doctor.id', $doctorOne->id)
            ->assertJsonPath('data.0.total_slots', 4)
            ->assertJsonPath('data.0.occupied_slots', 2)
            ->assertJsonPath('data.0.occupancy_rate', 50);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Single aggregate query for appointments + doctors + user + schedules (no N+1)
        $this->assertLessThanOrEqual(9, count($queries));
    }

    public function test_admin_users_crud_filters_and_toggle_active(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Root Admin', 'email' => 'root@example.com']);

        // Rejects creating a doctor via /admin/users
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/users', [
                'name' => 'Dr. Wrong Route',
                'email' => 'wrong@example.com',
                'password' => 'secret123',
                'role' => 'doctor',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['role']);

        // Create an admin user
        $createdAdminId = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/users', [
                'name' => 'Second Admin',
                'email' => 'SecondAdmin@Example.com',
                'password' => 'secret123',
                'role' => 'admin',
            ])
            ->assertCreated()
            ->assertJsonPath('email', 'secondadmin@example.com')
            ->assertJsonPath('role', Role::Admin->value)
            ->json('id');

        // Create a patient user with Patient profile
        $createdPatientId = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/users', [
                'name' => 'Maria Perez',
                'email' => 'maria@example.com',
                'password' => 'secret123',
                'role' => 'patient',
                'document_number' => '1712345678',
                'birth_date' => '1995-05-20',
                'phone' => '0991112222',
            ])
            ->assertCreated()
            ->assertJsonPath('role', Role::Patient->value)
            ->assertJsonPath('patient.document_number', '1712345678')
            ->json('id');

        // Global patient accounts are not scoped to a single clinic's staff list
        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/admin/users/{$createdPatientId}")
            ->assertNotFound();

        // Show single clinic staff user
        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/admin/users/{$createdAdminId}")
            ->assertOk()
            ->assertJsonPath('name', 'Second Admin');

        // List with filters: role, case-insensitive search, is_active (scoped to clinic staff)
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/users?role=admin&search=SECOND&is_active=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $createdAdminId);

        // Update clinic staff user
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/admin/users/{$createdAdminId}", [
                'name' => 'Second Admin Updated',
            ])
            ->assertOk()
            ->assertJsonPath('name', 'Second Admin Updated');

        // Self-deactivation is forbidden -> 422 SELF_DEACTIVATION
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/admin/users/{$admin->id}/toggle-active")
            ->assertStatus(422)
            ->assertJsonPath('code', 'SELF_DEACTIVATION');

        // Create a Sanctum token for second admin, then deactivate -> token is revoked
        $secondAdmin = User::findOrFail($createdAdminId);
        $secondAdmin->createToken('test-device');
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/admin/users/{$secondAdmin->id}/toggle-active")
            ->assertOk()
            ->assertJsonPath('is_active', false);

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Calling toggle-active again reactivates the user
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/admin/users/{$secondAdmin->id}/toggle-active")
            ->assertOk()
            ->assertJsonPath('is_active', true);
    }
}
