<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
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

    public function test_cancellation_window_rule_is_enforced_independently_per_tenant(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 07:00:00', self::TZ);
        $this->travelTo($now);

        // Starts 3 hours from now: inside Clinic A's 4h window (rejected), outside Clinic B's 2h window (allowed).
        $startsAt = $now->addHours(3);
        $endsAt = $startsAt->addMinutes(30);

        $clinicA = Tenant::factory()->create([
            'slug' => 'clinic-4h',
            'settings' => ['cancellation_min_hours' => 4],
        ]);
        $clinicB = Tenant::factory()->create([
            'slug' => 'clinic-2h',
            'settings' => ['cancellation_min_hours' => 2],
        ]);

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        [$patientA, $appointmentA] = $context->runFor($clinicA, function () use ($clinicA, $startsAt, $endsAt): array {
            $specialty = Specialty::factory()->forTenant($clinicA)->create();
            $doctor = Doctor::factory()->forTenant($clinicA)->create();
            $doctor->syncSpecialties([$specialty->id]);
            $patient = Patient::factory()->forTenant($clinicA)->create();
            $appointment = Appointment::create([
                'tenant_id' => $clinicA->id,
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => AppointmentStatus::Confirmed,
            ]);

            return [$patient, $appointment];
        });

        [$patientB, $appointmentB] = $context->runFor($clinicB, function () use ($clinicB, $startsAt, $endsAt): array {
            $specialty = Specialty::factory()->forTenant($clinicB)->create();
            $doctor = Doctor::factory()->forTenant($clinicB)->create();
            $doctor->syncSpecialties([$specialty->id]);
            $patient = Patient::factory()->forTenant($clinicB)->create();
            $appointment = Appointment::create([
                'tenant_id' => $clinicB->id,
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => AppointmentStatus::Confirmed,
            ]);

            return [$patient, $appointment];
        });

        $this->withHeader('X-Tenant-Slug', $clinicA->slug)
            ->withToken($patientA->user->createToken('api')->plainTextToken)
            ->patchJson("/api/v1/appointments/{$appointmentA->id}/cancel", [
                'cancellation_reason' => 'Change of plans',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'CANCELLATION_WINDOW_CLOSED');

        auth()->forgetGuards();

        $this->withHeader('X-Tenant-Slug', $clinicB->slug)
            ->withToken($patientB->user->createToken('api')->plainTextToken)
            ->patchJson("/api/v1/appointments/{$appointmentB->id}/cancel", [
                'cancellation_reason' => 'Change of plans',
            ])
            ->assertOk()
            ->assertJsonPath('status', AppointmentStatus::Cancelled->value);
    }

    public function test_same_email_and_document_can_register_across_tenants_but_not_within_same_tenant(): void
    {
        $clinicA = Tenant::factory()->create(['slug' => 'clinic-a']);
        $clinicB = Tenant::factory()->create(['slug' => 'clinic-b']);

        $payload = [
            'name' => 'Shared Patient',
            'email' => 'shared@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'document_number' => '0999888777',
            'phone' => '0991112222',
        ];

        $this->withHeader('X-Tenant-Slug', $clinicA->slug)
            ->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(201);

        // Same email + document_number succeeds independently in Clinic B.
        $this->withHeader('X-Tenant-Slug', $clinicB->slug)
            ->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(201);

        // Duplicate registration inside Clinic A fails validation.
        $this->withHeader('X-Tenant-Slug', $clinicA->slug)
            ->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'document_number']);
    }

    public function test_confirmed_appointments_at_same_timestamp_succeed_across_tenants_but_conflict_within_tenant(): void
    {
        $clinicA = Tenant::factory()->create(['slug' => 'clinic-a']);
        $clinicB = Tenant::factory()->create(['slug' => 'clinic-b']);

        $startsAt = CarbonImmutable::parse('2026-12-09 09:00:00', self::TZ);
        $endsAt = $startsAt->addMinutes(30);

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        [$doctorA, $specialtyA, $patientA2] = $context->runFor($clinicA, function () use ($clinicA, $startsAt, $endsAt): array {
            $specialty = Specialty::factory()->forTenant($clinicA)->create();
            $doctor = Doctor::factory()->forTenant($clinicA)->create();
            $patient1 = Patient::factory()->forTenant($clinicA)->create();
            $patient2 = Patient::factory()->forTenant($clinicA)->create();

            Appointment::create([
                'tenant_id' => $clinicA->id,
                'patient_id' => $patient1->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => AppointmentStatus::Confirmed,
            ]);

            return [$doctor, $specialty, $patient2];
        });

        // Clinic B can independently book the exact same timestamp.
        $appointmentB = $context->runFor($clinicB, function () use ($clinicB, $startsAt, $endsAt): Appointment {
            $specialty = Specialty::factory()->forTenant($clinicB)->create();
            $doctor = Doctor::factory()->forTenant($clinicB)->create();
            $patient = Patient::factory()->forTenant($clinicB)->create();

            return Appointment::create([
                'tenant_id' => $clinicB->id,
                'patient_id' => $patient->id,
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
            DB::transaction(function () use ($clinicA, $patientA2, $doctorA, $specialtyA, $startsAt, $endsAt): void {
                DB::table('appointments')->insert([
                    'tenant_id' => $clinicA->id,
                    'patient_id' => $patientA2->id,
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
