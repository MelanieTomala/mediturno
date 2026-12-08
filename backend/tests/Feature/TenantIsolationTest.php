<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Notification;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Tenancy\Exceptions\MissingTenantContextException;
use App\Modules\Tenancy\Services\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $autoTenant = false;

    public function test_clinic_staff_endpoints_are_strictly_isolated_without_needing_tenant_header(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'clinic-a']);
        $tenantB = Tenant::factory()->create(['slug' => 'clinic-b']);

        $patientA = Patient::factory()->create();
        $patientB = Patient::factory()->create();

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        $dataA = $context->runFor($tenantA, function () use ($tenantA, $patientA): array {
            $admin = User::factory()->admin()->forTenant($tenantA)->create();
            $specialty = Specialty::factory()->forTenant($tenantA)->create(['name' => 'Cardio A']);
            $doctor = Doctor::factory()->forTenant($tenantA)->create();
            $doctor->syncSpecialties([$specialty->id]);
            $schedule = Schedule::factory()->forTenant($tenantA)->create(['doctor_id' => $doctor->id]);
            $blocked = BlockedSlot::factory()->forTenant($tenantA)->create(['doctor_id' => $doctor->id]);
            $appointment = Appointment::factory()->forTenant($tenantA)->create([
                'patient_id' => $patientA->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
            ]);
            $notification = Notification::factory()->forTenant($tenantA)->create(['user_id' => $admin->id]);

            return compact('admin', 'specialty', 'doctor', 'schedule', 'blocked', 'appointment', 'notification');
        });

        $context->runFor($tenantB, function () use ($tenantB, $patientB): void {
            $admin = User::factory()->admin()->forTenant($tenantB)->create();
            $specialty = Specialty::factory()->forTenant($tenantB)->create(['name' => 'Cardio B']);
            $doctor = Doctor::factory()->forTenant($tenantB)->create();
            $doctor->syncSpecialties([$specialty->id]);
            Schedule::factory()->forTenant($tenantB)->create(['doctor_id' => $doctor->id]);
            BlockedSlot::factory()->forTenant($tenantB)->create(['doctor_id' => $doctor->id]);
            Appointment::factory()->forTenant($tenantB)->create([
                'patient_id' => $patientB->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
            ]);
            Notification::factory()->forTenant($tenantB)->create(['user_id' => $admin->id]);
        });

        $tokenA = $dataA['admin']->createToken('api')->plainTextToken;

        // Clinic A admin automatically resolves to Clinic A without X-Tenant-Slug header
        $this->withToken($tokenA)
            ->getJson('/api/v1/specialties')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $dataA['specialty']->id);

        $this->withToken($tokenA)
            ->getJson('/api/v1/doctors')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $dataA['doctor']->id);

        $this->withToken($tokenA)
            ->getJson('/api/v1/appointments')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $dataA['appointment']->id);

        $this->withToken($tokenA)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $dataA['notification']->id);

        $this->withToken($tokenA)
            ->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('totals.patients', 1)
            ->assertJsonPath('totals.active_doctors', 1)
            ->assertJsonPath('totals.active_specialties', 1);

        $this->withToken($tokenA)
            ->getJson('/api/v1/admin/occupancy')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.doctor.id', $dataA['doctor']->id);

        $this->withToken($tokenA)
            ->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 2); // admin + doctor in Clinic A only (global patients excluded)
    }

    public function test_accessing_other_tenant_resources_by_id_returns_404_or_403(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'clinic-a']);
        $tenantB = Tenant::factory()->create(['slug' => 'clinic-b']);

        $patientB = Patient::factory()->create();

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        $adminA = $context->runFor($tenantA, fn () => User::factory()->admin()->forTenant($tenantA)->create());

        $dataB = $context->runFor($tenantB, function () use ($tenantB, $patientB): array {
            $admin = User::factory()->admin()->forTenant($tenantB)->create();
            $specialty = Specialty::factory()->forTenant($tenantB)->create();
            $doctor = Doctor::factory()->forTenant($tenantB)->create();
            $doctor->syncSpecialties([$specialty->id]);
            $schedule = Schedule::factory()->forTenant($tenantB)->create(['doctor_id' => $doctor->id]);
            $blocked = BlockedSlot::factory()->forTenant($tenantB)->create(['doctor_id' => $doctor->id]);
            $appointment = Appointment::factory()->forTenant($tenantB)->create([
                'patient_id' => $patientB->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
            ]);
            $notification = Notification::factory()->forTenant($tenantB)->create(['user_id' => $admin->id]);

            return compact('admin', 'specialty', 'doctor', 'schedule', 'blocked', 'appointment', 'notification');
        });

        $tokenA = $adminA->createToken('api')->plainTextToken;

        $this->withToken($tokenA)
            ->getJson("/api/v1/specialties/{$dataB['specialty']->id}")
            ->assertNotFound();

        $this->withToken($tokenA)
            ->getJson("/api/v1/doctors/{$dataB['doctor']->id}")
            ->assertNotFound();

        $this->withToken($tokenA)
            ->getJson("/api/v1/doctors/{$dataB['doctor']->id}/schedules")
            ->assertNotFound();

        $this->withToken($tokenA)
            ->deleteJson("/api/v1/schedules/{$dataB['schedule']->id}")
            ->assertNotFound();

        $this->withToken($tokenA)
            ->deleteJson("/api/v1/blocked-slots/{$dataB['blocked']->id}")
            ->assertNotFound();

        $this->withToken($tokenA)
            ->getJson("/api/v1/appointments/{$dataB['appointment']->id}")
            ->assertNotFound();

        $this->withToken($tokenA)
            ->patchJson("/api/v1/notifications/{$dataB['notification']->id}/read")
            ->assertForbidden();

        $this->withToken($tokenA)
            ->getJson("/api/v1/admin/users/{$dataB['admin']->id}")
            ->assertNotFound();
    }

    public function test_sanctum_token_from_tenant_a_returns_403_tenant_mismatch_on_tenant_b(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'clinic-a']);
        $tenantB = Tenant::factory()->create(['slug' => 'clinic-b']);

        $userA = User::factory()->admin()->forTenant($tenantA)->create();
        $tokenA = $userA->createToken('api')->plainTextToken;

        $this->withHeader('X-Tenant-Slug', $tenantB->slug)
            ->withToken($tokenA)
            ->getJson('/api/v1/me')
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_MISMATCH');
    }

    public function test_booking_with_doctor_from_clinic_a_and_specialty_from_clinic_b_returns_422(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'clinic-a']);
        $tenantB = Tenant::factory()->create(['slug' => 'clinic-b']);

        $patient = Patient::factory()->create();

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        $doctorA = $context->runFor($tenantA, function () use ($tenantA): Doctor {
            $specialty = Specialty::factory()->forTenant($tenantA)->create();
            $doctor = Doctor::factory()->forTenant($tenantA)->create();
            $doctor->syncSpecialties([$specialty->id]);

            return $doctor;
        });

        $specialtyB = $context->runFor($tenantB, fn () => Specialty::factory()->forTenant($tenantB)->create());

        $token = $patient->user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctorA->id,
                'specialty_id' => $specialtyB->id,
                'starts_at' => CarbonImmutable::now('America/Guayaquil')->addDays(2)->setTime(9, 0)->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'SPECIALTY_NOT_OFFERED');
    }

    public function test_querying_tenant_models_without_context_throws_missing_tenant_context_exception(): void
    {
        $this->withoutTenant();

        foreach ([Appointment::class, Doctor::class, Specialty::class] as $modelClass) {
            $thrown = false;

            try {
                $modelClass::query()->get();
            } catch (MissingTenantContextException) {
                $thrown = true;
            }

            $this->assertTrue($thrown, "Expected MissingTenantContextException for {$modelClass}.");
        }
    }
}
