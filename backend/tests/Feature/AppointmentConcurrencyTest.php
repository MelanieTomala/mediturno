<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class AppointmentConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Guayaquil';

    public function test_partial_unique_index_prevents_duplicate_confirmed_but_allows_rebooking_after_cancel(): void
    {
        $doctor = Doctor::factory()->create();
        $patientA = Patient::factory()->create();
        $patientB = Patient::factory()->create();
        $specialty = Specialty::factory()->create();

        $startsAt = CarbonImmutable::parse('2026-12-09 09:00:00', self::TZ);
        $endsAt = $startsAt->addMinutes(30);

        $first = Appointment::create([
            'patient_id' => $patientA->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Second confirmed row for exact same (doctor_id, starts_at) must violate PostgreSQL partial unique index.
        // Wrap in DB::transaction() so PostgreSQL uses a savepoint and recovers cleanly inside RefreshDatabase.
        $violated = false;

        try {
            DB::transaction(function () use ($patientB, $doctor, $specialty, $startsAt, $endsAt): void {
                DB::table('appointments')->insert([
                    'tenant_id' => $doctor->tenant_id,
                    'patient_id' => $patientB->id,
                    'doctor_id' => $doctor->id,
                    'specialty_id' => $specialty->id,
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

        $this->assertTrue($violated, 'Expected UniqueConstraintViolationException on duplicate confirmed slot.');

        // After cancelling the first appointment, a new confirmed appointment on the same slot succeeds.
        $first->update([
            'status' => AppointmentStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $patientA->user_id,
        ]);

        $rebooked = Appointment::create([
            'patient_id' => $patientB->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->assertSame(AppointmentStatus::Confirmed, $rebooked->status);
        $this->assertSame(1, Appointment::confirmed()->where('doctor_id', $doctor->id)->count());
    }

    public function test_concurrent_booking_race_translates_unique_violation_to_409_slot_taken(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 07:00:00', self::TZ);
        $this->travelTo($now);

        $targetDay = $now->addDays(2);
        $doctor = Doctor::factory()->create();
        $specialty = Specialty::factory()->create();
        $doctor->syncSpecialties([$specialty->id]);

        Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => $targetDay->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        $patientA = Patient::factory()->create();
        $patientB = Patient::factory()->create();
        $slotStart = $targetDay->setTime(9, 0);
        $slotEnd = $slotStart->addMinutes(30);

        $injected = false;

        // Simulate a competing worker inserting the exact same confirmed slot right before Eloquent's INSERT.
        Appointment::creating(function () use (&$injected, $patientB, $doctor, $specialty, $slotStart, $slotEnd): void {
            if ($injected) {
                return;
            }
            $injected = true;

            DB::table('appointments')->insert([
                'tenant_id' => $doctor->tenant_id,
                'patient_id' => $patientB->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $slotStart->toIso8601String(),
                'ends_at' => $slotEnd->toIso8601String(),
                'status' => AppointmentStatus::Confirmed->value,
                'reschedule_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            $this->actingAs($patientA->user, 'sanctum')
                ->postJson('/api/v1/appointments', [
                    'doctor_id' => $doctor->id,
                    'specialty_id' => $specialty->id,
                    'starts_at' => $slotStart->toIso8601String(),
                ])
                ->assertStatus(409)
                ->assertJsonPath('code', 'SLOT_TAKEN');
        } finally {
            Event::forget('eloquent.creating: '.Appointment::class);
            Appointment::clearBootedModels();
        }

        // The losing transaction rolled back cleanly without leaving any duplicate or orphaned row.
        $this->assertSame(
            0,
            Appointment::confirmed()->where('doctor_id', $doctor->id)->count()
        );
    }

    public function test_concurrent_reschedule_race_translates_unique_violation_to_409_and_keeps_original(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 07:00:00', self::TZ);
        $this->travelTo($now);

        $targetDay = $now->addDays(2);
        $doctor = Doctor::factory()->create();
        $specialty = Specialty::factory()->create();
        $doctor->syncSpecialties([$specialty->id]);

        Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => $targetDay->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        $patientA = Patient::factory()->create();
        $patientB = Patient::factory()->create();

        $originalStart = $targetDay->setTime(9, 0);
        $newStart = $targetDay->setTime(10, 0);
        $newEnd = $newStart->addMinutes(30);

        $appointment = Appointment::create([
            'patient_id' => $patientA->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $originalStart,
            'ends_at' => $originalStart->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $injected = false;

        Appointment::updating(function () use (&$injected, $patientB, $doctor, $specialty, $newStart, $newEnd): void {
            if ($injected) {
                return;
            }
            $injected = true;

            DB::table('appointments')->insert([
                'tenant_id' => $doctor->tenant_id,
                'patient_id' => $patientB->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $newStart->toIso8601String(),
                'ends_at' => $newEnd->toIso8601String(),
                'status' => AppointmentStatus::Confirmed->value,
                'reschedule_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            $this->actingAs($patientA->user, 'sanctum')
                ->patchJson("/api/v1/appointments/{$appointment->id}/reschedule", [
                    'starts_at' => $newStart->toIso8601String(),
                ])
                ->assertStatus(409)
                ->assertJsonPath('code', 'SLOT_TAKEN');
        } finally {
            Event::forget('eloquent.updating: '.Appointment::class);
            Appointment::clearBootedModels();
        }

        // Original appointment must remain completely intact after rollback.
        $appointment->refresh();
        $this->assertTrue($appointment->starts_at->equalTo($originalStart));
        $this->assertSame(0, $appointment->reschedule_count);
    }
}
