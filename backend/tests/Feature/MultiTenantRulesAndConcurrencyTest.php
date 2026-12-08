<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use App\Models\Tenant;
use App\Modules\Tenancy\Services\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MultiTenantRulesAndConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected bool $autoTenant = false;

    private const TZ = 'America/Guayaquil';

    public function test_single_global_patient_books_across_two_clinics_and_sees_consolidated_appointments_and_notifications(): void
    {
        // Dec 7, 2026 is a Monday.
        $now = CarbonImmutable::parse('2026-12-07 07:00:00', self::TZ);
        $this->travelTo($now);

        $clinicA = Tenant::factory()->create([
            'name' => 'Clínica Norte',
            'slug' => 'clinic-norte',
            'settings' => ['cancellation_min_hours' => 4],
        ]);
        $clinicB = Tenant::factory()->create([
            'name' => 'Clínica Sur',
            'slug' => 'clinic-sur',
            'settings' => ['cancellation_min_hours' => 2],
        ]);

        $patient = Patient::factory()->create();
        $token = $patient->user->createToken('api')->plainTextToken;

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        [$doctorA, $specialtyA] = $context->runFor($clinicA, function () use ($clinicA): array {
            $specialty = Specialty::factory()->forTenant($clinicA)->create(['name' => 'Cardiología']);
            $doctor = Doctor::factory()->forTenant($clinicA)->create();
            $doctor->syncSpecialties([$specialty->id]);
            Schedule::create([
                'tenant_id' => $clinicA->id,
                'doctor_id' => $doctor->id,
                'weekday' => 1,
                'start_time' => '08:00:00',
                'end_time' => '12:00:00',
                'slot_minutes' => 30,
            ]);

            return [$doctor, $specialty];
        });

        [$doctorB, $specialtyB] = $context->runFor($clinicB, function () use ($clinicB): array {
            $specialty = Specialty::factory()->forTenant($clinicB)->create(['name' => 'Dermatología']);
            $doctor = Doctor::factory()->forTenant($clinicB)->create();
            $doctor->syncSpecialties([$specialty->id]);
            Schedule::create([
                'tenant_id' => $clinicB->id,
                'doctor_id' => $doctor->id,
                'weekday' => 1,
                'start_time' => '08:00:00',
                'end_time' => '12:00:00',
                'slot_minutes' => 30,
            ]);

            return [$doctor, $specialty];
        });

        // Book at 10:00 in Clinic A (no X-Tenant-Slug header!)
        $slotA = $now->setTime(10, 0);
        $apptAId = $this->withToken($token)
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctorA->id,
                'specialty_id' => $specialtyA->id,
                'starts_at' => $slotA->toIso8601String(),
                'reason' => 'Control cardiológico',
            ])
            ->assertCreated()
            ->assertJsonPath('tenant.slug', 'clinic-norte')
            ->json('id');

        // Cross-clinic overlap at exact same 10:00 slot in Clinic B -> 409 PATIENT_OVERLAP
        $this->withToken($token)
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctorB->id,
                'specialty_id' => $specialtyB->id,
                'starts_at' => $slotA->toIso8601String(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'PATIENT_OVERLAP');

        // Book at 10:30 in Clinic B (no overlap, no X-Tenant-Slug header!)
        $slotB = $now->setTime(10, 30);
        $apptBId = $this->withToken($token)
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctorB->id,
                'specialty_id' => $specialtyB->id,
                'starts_at' => $slotB->toIso8601String(),
                'reason' => 'Control dermatológico',
            ])
            ->assertCreated()
            ->assertJsonPath('tenant.slug', 'clinic-sur')
            ->json('id');

        // Consolidated GET /appointments returns both clinics with tenant metadata
        $listResponse = $this->withToken($token)
            ->getJson('/api/v1/appointments')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $slugs = collect($listResponse->json('data'))->pluck('tenant.slug')->sort()->values()->all();
        $this->assertSame(['clinic-norte', 'clinic-sur'], $slugs);

        // Consolidated GET /notifications returns notifications from both bookings
        $this->withToken($token)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.unread_count', 2);

        // 3h before start: Clinic A (4h window) rejects cancellation; Clinic B (2h window) allows it!
        $this->withToken($token)
            ->patchJson("/api/v1/appointments/{$apptAId}/cancel", [
                'cancellation_reason' => 'Change of plans',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'CANCELLATION_WINDOW_CLOSED');

        $this->withToken($token)
            ->patchJson("/api/v1/appointments/{$apptBId}/cancel", [
                'cancellation_reason' => 'Change of plans',
            ])
            ->assertOk()
            ->assertJsonPath('status', AppointmentStatus::Cancelled->value);
    }

    public function test_booking_with_suspended_clinic_doctor_returns_403_tenant_suspended(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 07:00:00', self::TZ);
        $this->travelTo($now);

        $suspended = Tenant::factory()->suspended()->create(['slug' => 'clinic-suspended']);
        $patient = Patient::factory()->create();

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        [$doctor, $specialty] = $context->runFor($suspended, function () use ($suspended): array {
            $specialty = Specialty::factory()->forTenant($suspended)->create();
            $doctor = Doctor::factory()->forTenant($suspended)->create();
            $doctor->syncSpecialties([$specialty->id]);

            return [$doctor, $specialty];
        });

        $token = $patient->user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $now->setTime(10, 0)->toIso8601String(),
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_SUSPENDED');
    }

    public function test_global_unique_email_and_document_number_are_enforced_across_marketplace(): void
    {
        $payload = [
            'name' => 'Global Patient',
            'email' => 'global@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'document_number' => '0999888777',
            'phone' => '0991112222',
        ];

        $this->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(201)
            ->assertJsonPath('user.tenant', null);

        // Duplicate email or document_number fails globally with 422.
        $this->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'document_number']);
    }

    public function test_confirmed_appointments_at_same_timestamp_succeed_across_tenants_but_conflict_within_tenant(): void
    {
        $clinicA = Tenant::factory()->create(['slug' => 'clinic-a']);
        $clinicB = Tenant::factory()->create(['slug' => 'clinic-b']);

        $startsAt = CarbonImmutable::parse('2026-12-09 09:00:00', self::TZ);
        $endsAt = $startsAt->addMinutes(30);

        $patient1 = Patient::factory()->create();
        $patient2 = Patient::factory()->create();
        $patient3 = Patient::factory()->create();

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        [$doctorA, $specialtyA] = $context->runFor($clinicA, function () use ($clinicA, $patient1, $startsAt, $endsAt): array {
            $specialty = Specialty::factory()->forTenant($clinicA)->create();
            $doctor = Doctor::factory()->forTenant($clinicA)->create();

            Appointment::create([
                'tenant_id' => $clinicA->id,
                'patient_id' => $patient1->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => AppointmentStatus::Confirmed,
            ]);

            return [$doctor, $specialty];
        });

        // Clinic B can independently book the exact same timestamp for a different patient & doctor.
        $appointmentB = $context->runFor($clinicB, function () use ($clinicB, $patient3, $startsAt, $endsAt): Appointment {
            $specialty = Specialty::factory()->forTenant($clinicB)->create();
            $doctor = Doctor::factory()->forTenant($clinicB)->create();

            return Appointment::create([
                'tenant_id' => $clinicB->id,
                'patient_id' => $patient3->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => AppointmentStatus::Confirmed,
            ]);
        });

        $this->assertSame(AppointmentStatus::Confirmed, $appointmentB->status);

        // Duplicate confirmed slot within Clinic A must still violate appointments_tenant_doctor_slot_unique.
        $violated = false;

        try {
            DB::transaction(function () use ($clinicA, $patient2, $doctorA, $specialtyA, $startsAt, $endsAt): void {
                DB::table('appointments')->insert([
                    'tenant_id' => $clinicA->id,
                    'patient_id' => $patient2->id,
                    'doctor_id' => $doctorA->id,
                    'specialty_id' => $specialtyA->id,
                    'starts_at' => $startsAt->toIso8601String(),
                    'ends_at' => $endsAt->toIso8601String(),
                    'status' => AppointmentStatus::Confirmed->value,
                    'reschedule_count' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            $violated = true;
        }

        $this->assertTrue($violated, 'Expected appointments_tenant_doctor_slot_unique to reject duplicate slot in same tenant.');
    }
}
