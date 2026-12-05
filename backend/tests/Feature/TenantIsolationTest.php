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

    public function test_listings_and_admin_endpoints_are_strictly_isolated_between_tenants(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'clinic-a']);
        $tenantB = Tenant::factory()->create(['slug' => 'clinic-b']);

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        $dataA = $context->runFor($tenantA, function () use ($tenantA): array {
            $admin = User::factory()->admin()->forTenant($tenantA)->create();
            $specialty = Specialty::factory()->forTenant($tenantA)->create(['name' => 'Cardio A']);
            $doctor = Doctor::factory()->forTenant($tenantA)->create();
            $doctor->syncSpecialties([$specialty->id]);
            $schedule = Schedule::factory()->forTenant($tenantA)->create(['doctor_id' => $doctor->id]);
            $blocked = BlockedSlot::factory()->forTenant($tenantA)->create(['doctor_id' => $doctor->id]);
            $patient = Patient::factory()->forTenant($tenantA)->create();
            $appointment = Appointment::factory()->forTenant($tenantA)->create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
            ]);
            $notification = Notification::factory()->forTenant($tenantA)->create(['user_id' => $admin->id]);

            return compact('admin', 'specialty', 'doctor', 'schedule', 'blocked', 'patient', 'appointment', 'notification');
        });

        $context->runFor($tenantB, function () use ($tenantB): void {
            $admin = User::factory()->admin()->forTenant($tenantB)->create();
            $specialty = Specialty::factory()->forTenant($tenantB)->create(['name' => 'Cardio B']);
            $doctor = Doctor::factory()->forTenant($tenantB)->create();
            $doctor->syncSpecialties([$specialty->id]);
            Schedule::factory()->forTenant($tenantB)->create(['doctor_id' => $doctor->id]);
            BlockedSlot::factory()->forTenant($tenantB)->create(['doctor_id' => $doctor->id]);
            $patient = Patient::factory()->forTenant($tenantB)->create();
            Appointment::factory()->forTenant($tenantB)->create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
            ]);
            Notification::factory()->forTenant($tenantB)->create(['user_id' => $admin->id]);
        });

        $tokenA = $dataA['admin']->createToken('api')->plainTextToken;

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
            ->getJson('/api/v1/specialties')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $dataA['specialty']->id);

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
            ->getJson('/api/v1/doctors')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $dataA['doctor']->id);

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
            ->getJson('/api/v1/appointments')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $dataA['appointment']->id);

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $dataA['notification']->id);

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
            ->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('totals.patients', 1)
            ->assertJsonPath('totals.active_doctors', 1)
            ->assertJsonPath('totals.active_specialties', 1);

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
            ->getJson('/api/v1/admin/occupancy')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.doctor.id', $dataA['doctor']->id);

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
            ->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 3); // admin + doctor + patient in Tenant A only
    }

    public function test_accessing_other_tenant_resources_by_id_returns_404(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'clinic-a']);
        $tenantB = Tenant::factory()->create(['slug' => 'clinic-b']);

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        $adminA = $context->runFor($tenantA, fn () => User::factory()->admin()->forTenant($tenantA)->create());

        $dataB = $context->runFor($tenantB, function () use ($tenantB): array {
            $admin = User::factory()->admin()->forTenant($tenantB)->create();
            $specialty = Specialty::factory()->forTenant($tenantB)->create();
            $doctor = Doctor::factory()->forTenant($tenantB)->create();
            $doctor->syncSpecialties([$specialty->id]);
            $patient = Patient::factory()->forTenant($tenantB)->create();
            $appointment = Appointment::factory()->forTenant($tenantB)->create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
            ]);
            $notification = Notification::factory()->forTenant($tenantB)->create(['user_id' => $admin->id]);

            return compact('admin', 'specialty', 'doctor', 'appointment', 'notification');
        });

        $tokenA = $adminA->createToken('api')->plainTextToken;

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
            ->getJson("/api/v1/specialties/{$dataB['specialty']->id}")
            ->assertNotFound();

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
            ->getJson("/api/v1/doctors/{$dataB['doctor']->id}")
            ->assertNotFound();

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
            ->getJson("/api/v1/appointments/{$dataB['appointment']->id}")
            ->assertNotFound();

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
            ->patchJson("/api/v1/notifications/{$dataB['notification']->id}/read")
            ->assertNotFound();

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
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

    public function test_booking_with_other_tenant_doctor_or_specialty_fails_validation_422(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'clinic-a']);
        $tenantB = Tenant::factory()->create(['slug' => 'clinic-b']);

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        $patientA = $context->runFor($tenantA, fn () => Patient::factory()->forTenant($tenantA)->create());

        $dataB = $context->runFor($tenantB, function () use ($tenantB): array {
            $specialty = Specialty::factory()->forTenant($tenantB)->create();
            $doctor = Doctor::factory()->forTenant($tenantB)->create();
            $doctor->syncSpecialties([$specialty->id]);

            return compact('specialty', 'doctor');
        });

        $tokenA = $patientA->user->createToken('api')->plainTextToken;

        $this->withHeader('X-Tenant-Slug', $tenantA->slug)
            ->withToken($tokenA)
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $dataB['doctor']->id,
                'specialty_id' => $dataB['specialty']->id,
                'starts_at' => CarbonImmutable::now('America/Guayaquil')->addDays(2)->setTime(9, 0)->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['doctor_id', 'specialty_id']);
    }

    public function test_querying_tenant_model_without_context_throws_missing_tenant_context_exception(): void
    {
        $this->withoutTenant();

        $this->expectException(MissingTenantContextException::class);

        Appointment::query()->get();
    }
}
