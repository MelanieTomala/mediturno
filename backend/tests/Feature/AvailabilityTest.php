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

class AvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Guayaquil';

    public function test_returns_available_slots_excluding_past_blocked_and_confirmed_appointments(): void
    {
        // Freeze time on a Monday at 08:45 so 08:00 and 08:30 are in the past.
        $now = CarbonImmutable::parse('2026-12-07 08:45:00', self::TZ);
        $this->travelTo($now);

        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create();
        $specialty = Specialty::factory()->create();

        // Monday 08:00-11:00 in 30-min slots: 08:00, 08:30, 09:00, 09:30, 10:00, 10:30
        Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => $now->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '11:00:00',
            'slot_minutes' => 30,
        ]);

        // Block 09:00-09:30
        BlockedSlot::create([
            'doctor_id' => $doctor->id,
            'starts_at' => $now->setTime(9, 0),
            'ends_at' => $now->setTime(9, 30),
            'reason' => 'Internal meeting',
        ]);

        // Confirmed appointment at 09:30-10:00 (excluded)
        Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $now->setTime(9, 30),
            'ends_at' => $now->setTime(10, 0),
            'status' => AppointmentStatus::Confirmed,
        ]);

        // Cancelled appointment at 10:00-10:30 (remains available)
        Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'starts_at' => $now->setTime(10, 0),
            'ends_at' => $now->setTime(10, 30),
            'status' => AppointmentStatus::Cancelled,
            'cancelled_at' => $now->subHour(),
            'cancelled_by' => $patient->user_id,
        ]);

        $response = $this->actingAs($patient->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctor->id}/availability?date=2026-12-07")
            ->assertOk()
            ->assertJsonPath('doctor_id', $doctor->id)
            ->assertJsonPath('date', '2026-12-07')
            ->assertJsonPath('timezone', self::TZ);

        $slots = $response->json('slots');
        $this->assertCount(2, $slots);
        $this->assertSame('2026-12-07T10:00:00-05:00', $slots[0]['starts_at']);
        $this->assertSame('2026-12-07T10:30:00-05:00', $slots[0]['ends_at']);
        $this->assertSame('2026-12-07T10:30:00-05:00', $slots[1]['starts_at']);
        $this->assertSame('2026-12-07T11:00:00-05:00', $slots[1]['ends_at']);
    }

    public function test_returns_empty_slots_when_doctor_has_no_schedule_or_is_inactive(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 07:00:00', self::TZ);
        $this->travelTo($now);

        $patient = Patient::factory()->create();

        // Active doctor with no schedules on Monday
        $doctorNoSchedule = Doctor::factory()->create();

        $this->actingAs($patient->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctorNoSchedule->id}/availability?date=2026-12-07")
            ->assertOk()
            ->assertJsonPath('slots', []);

        // Inactive doctor with a Monday schedule
        $inactiveDoctor = Doctor::factory()->inactive()->create();
        Schedule::create([
            'doctor_id' => $inactiveDoctor->id,
            'weekday' => $now->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        $this->actingAs($patient->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$inactiveDoctor->id}/availability?date=2026-12-07")
            ->assertOk()
            ->assertJsonPath('slots', []);

        // Doctor whose user account is inactive
        $inactiveUser = User::factory()->doctor()->inactive()->create();
        $doctorInactiveUser = Doctor::factory()->create(['user_id' => $inactiveUser->id]);
        Schedule::create([
            'doctor_id' => $doctorInactiveUser->id,
            'weekday' => $now->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        $this->actingAs($patient->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctorInactiveUser->id}/availability?date=2026-12-07")
            ->assertOk()
            ->assertJsonPath('slots', []);
    }

    public function test_rejects_past_dates_and_dates_beyond_booking_max_days_ahead(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 09:00:00', self::TZ);
        $this->travelTo($now);

        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create();

        $yesterday = $now->subDay()->format('Y-m-d');
        $beyondLimit = $now->addDays(61)->format('Y-m-d');
        $atLimit = $now->addDays(60)->format('Y-m-d');

        $this->actingAs($patient->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctor->id}/availability?date={$yesterday}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['date']);

        $this->actingAs($patient->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctor->id}/availability?date={$beyondLimit}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['date']);

        $this->actingAs($patient->user, 'sanctum')
            ->getJson("/api/v1/doctors/{$doctor->id}/availability?date={$atLimit}")
            ->assertOk();
    }

    public function test_rejects_unauthenticated_availability_requests(): void
    {
        $doctor = Doctor::factory()->create();

        $this->getJson("/api/v1/doctors/{$doctor->id}/availability?date=2026-12-07")
            ->assertUnauthorized();
    }
}
