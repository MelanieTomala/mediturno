<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Models\Appointment;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Notification;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_eloquent_models_and_relations_work_end_to_end(): void
    {
        $specialty = Specialty::create([
            'name' => 'Cardiology',
            'description' => 'Heart care',
        ]);

        $doctorUser = User::create([
            'name' => 'Dr. Luis Mena',
            'email' => 'lmena@example.com',
            'password' => 'secret123',
            'role' => Role::Doctor,
        ]);

        $doctor = Doctor::create([
            'user_id' => $doctorUser->id,
            'license_number' => 'MSP-10001',
            'phone' => '0991112222',
        ]);
        $doctor->specialties()->attach($specialty->id);

        $schedule = Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => 1,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'slot_minutes' => 30,
        ]);

        $blocked = BlockedSlot::create([
            'doctor_id' => $doctor->id,
            'starts_at' => '2026-12-10 10:00:00-05',
            'ends_at' => '2026-12-10 11:00:00-05',
            'reason' => 'Conference',
        ]);

        $patientUser = User::create([
            'name' => 'Ana Torres',
            'email' => 'ana@example.com',
            'password' => 'secret123',
            'role' => Role::Patient,
        ]);

        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'document_number' => '0912345678',
            'birth_date' => '1995-04-10',
        ]);

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => '2026-12-07 08:00:00-05',
            'ends_at' => '2026-12-07 08:30:00-05',
            'status' => AppointmentStatus::Confirmed,
        ]);

        $notification = Notification::create([
            'user_id' => $patientUser->id,
            'type' => 'appointment.confirmed',
            'data' => ['appointment_id' => $appointment->id],
        ]);

        $this->assertTrue($doctorUser->isDoctor());
        $this->assertTrue($patientUser->isPatient());
        $this->assertSame($doctor->id, $doctorUser->doctor->id);
        $this->assertSame($patient->id, $patientUser->patient->id);
        $this->assertCount(1, $doctor->specialties);
        $this->assertSame($schedule->id, $doctor->schedules->first()->id);
        $this->assertSame($blocked->id, $doctor->blockedSlots->first()->id);
        $this->assertSame($appointment->id, Appointment::confirmed()->first()->id);
        $this->assertSame($notification->id, $patientUser->notifications()->unread()->first()->id);
    }

    public function test_partial_unique_index_prevents_double_booking_but_allows_rebooking_after_cancel(): void
    {
        [$doctor, $specialty, $patientA, $patientB] = $this->seedBookingActors();

        $first = Appointment::create([
            'patient_id' => $patientA->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => '2026-12-07 08:00:00-05',
            'ends_at' => '2026-12-07 08:30:00-05',
            'status' => AppointmentStatus::Confirmed,
        ]);

        try {
            DB::transaction(function () use ($patientB, $doctor, $specialty): void {
                Appointment::create([
                    'patient_id' => $patientB->id,
                    'doctor_id' => $doctor->id,
                    'specialty_id' => $specialty->id,
                    'starts_at' => '2026-12-07 08:00:00-05',
                    'ends_at' => '2026-12-07 08:30:00-05',
                    'status' => AppointmentStatus::Confirmed,
                ]);
            });
            $this->fail('Expected partial unique index violation for duplicate confirmed slot.');
        } catch (UniqueConstraintViolationException) {
            // Expected: PostgreSQL rejected the concurrent duplicate.
        }

        // Cancelling the first frees the slot for another confirmed appointment.
        $first->update([
            'status' => AppointmentStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $patientA->user_id,
        ]);

        $rebooked = Appointment::create([
            'patient_id' => $patientB->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => '2026-12-07 08:00:00-05',
            'ends_at' => '2026-12-07 08:30:00-05',
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->assertSame(AppointmentStatus::Confirmed, $rebooked->status);
    }

    public function test_cancellation_coherence_check_rejects_cancelled_without_timestamp(): void
    {
        [$doctor, $specialty, $patientA] = $this->seedBookingActors();

        $this->expectException(QueryException::class);

        Appointment::create([
            'patient_id' => $patientA->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => '2026-12-07 09:00:00-05',
            'ends_at' => '2026-12-07 09:30:00-05',
            'status' => AppointmentStatus::Cancelled,
            'cancelled_at' => null,
        ]);
    }

    public function test_schedule_check_rejects_invalid_slot_minutes(): void
    {
        [$doctor] = $this->seedBookingActors();

        $this->expectException(QueryException::class);

        Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => 1,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'slot_minutes' => 25,
        ]);
    }

    public function test_case_insensitive_uniqueness_for_specialties_and_users(): void
    {
        Specialty::create(['name' => 'Pediatrics']);

        try {
            DB::transaction(fn () => Specialty::create(['name' => 'pediatrics']));
            $this->fail('Expected unique violation for case-insensitive specialty name.');
        } catch (UniqueConstraintViolationException) {
            // Expected
        }

        User::create([
            'name' => 'Test User',
            'email' => 'Ana@Example.com',
            'password' => 'secret123',
            'role' => Role::Patient,
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        User::create([
            'name' => 'Duplicate User',
            'email' => 'ana@example.com',
            'password' => 'secret123',
            'role' => Role::Patient,
        ]);
    }

    /**
     * @return array{0: Doctor, 1: Specialty, 2: Patient, 3: Patient}
     */
    private function seedBookingActors(): array
    {
        $specialty = Specialty::create(['name' => 'General Medicine']);

        $doctorUser = User::create([
            'name' => 'Dr. Mateo Silva',
            'email' => 'msilva@example.com',
            'password' => 'secret123',
            'role' => Role::Doctor,
        ]);
        $doctor = Doctor::create([
            'user_id' => $doctorUser->id,
            'license_number' => 'MSP-20002',
        ]);
        $doctor->specialties()->attach($specialty->id);

        $userA = User::create([
            'name' => 'Patient A',
            'email' => 'patienta@example.com',
            'password' => 'secret123',
            'role' => Role::Patient,
        ]);
        $patientA = Patient::create([
            'user_id' => $userA->id,
            'document_number' => '0900000001',
        ]);

        $userB = User::create([
            'name' => 'Patient B',
            'email' => 'patientb@example.com',
            'password' => 'secret123',
            'role' => Role::Patient,
        ]);
        $patientB = Patient::create([
            'user_id' => $userB->id,
            'document_number' => '0900000002',
        ]);

        return [$doctor, $specialty, $patientA, $patientB];
    }
}
