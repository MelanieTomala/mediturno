<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Doctor;
use App\Models\Schedule;
use App\Models\Specialty;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EndToEndAppointmentFlowTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Guayaquil';

    public function test_complete_patient_and_doctor_appointment_lifecycle(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 08:00:00', self::TZ);
        $this->travelTo($now);

        $appointmentDay = $now->addDays(2); // Wednesday 2026-12-09
        $dateString = $appointmentDay->format('Y-m-d');

        // Seed specialty, doctor, and schedule
        $specialty = Specialty::factory()->create(['name' => 'Cardiology']);
        $doctor = Doctor::factory()->create();
        $doctor->specialties()->attach($specialty->id);

        Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => $appointmentDay->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '11:00:00',
            'slot_minutes' => 30,
        ]);

        // 1. Register patient via API
        $registerResponse = $this->postJson('/api/v1/auth/register', [
            'name' => 'Elena Morales',
            'email' => 'elena@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'document_number' => '1799990001',
            'birth_date' => '1992-04-15',
            'phone' => '0998887776',
        ])->assertCreated();

        $patientToken = (string) $registerResponse->json('token');
        $patientHeaders = ['Authorization' => "Bearer {$patientToken}"];

        // 2. Browse public catalog (specialties & doctors)
        $this->getJson('/api/v1/specialties')
            ->assertOk()
            ->assertJsonFragment(['id' => $specialty->id, 'name' => 'Cardiology']);

        $this->getJson("/api/v1/doctors?specialty_id={$specialty->id}")
            ->assertOk()
            ->assertJsonFragment(['id' => $doctor->id]);

        // 3. Check availability
        $availability = $this->withHeaders($patientHeaders)
            ->getJson("/api/v1/doctors/{$doctor->id}/availability?date={$dateString}")
            ->assertOk();

        $slots = $availability->json('slots');
        $this->assertCount(6, $slots);
        $firstSlot = $slots[0]['starts_at'];
        $secondSlot = $slots[1]['starts_at'];
        $thirdSlot = $slots[2]['starts_at'];

        // 4. Book appointment on first slot
        $booking = $this->withHeaders($patientHeaders)
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $firstSlot,
                'reason' => 'Initial cardiology consultation',
            ])
            ->assertCreated()
            ->assertJsonPath('status', AppointmentStatus::Confirmed->value);

        $appointmentId = (int) $booking->json('id');

        // 5. Reschedule to second slot
        $this->withHeaders($patientHeaders)
            ->patchJson("/api/v1/appointments/{$appointmentId}/reschedule", [
                'starts_at' => $secondSlot,
            ])
            ->assertOk()
            ->assertJsonPath('starts_at', $secondSlot)
            ->assertJsonPath('previous_starts_at', $firstSlot)
            ->assertJsonPath('reschedule_count', 1);

        // 6. Cancel the rescheduled appointment
        $this->withHeaders($patientHeaders)
            ->patchJson("/api/v1/appointments/{$appointmentId}/cancel", [
                'cancellation_reason' => 'Need a later slot',
            ])
            ->assertOk()
            ->assertJsonPath('status', AppointmentStatus::Cancelled->value);

        // 7. Rebook on third slot
        $secondBooking = $this->withHeaders($patientHeaders)
            ->postJson('/api/v1/appointments', [
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $thirdSlot,
                'reason' => 'Rescheduled consultation',
            ])
            ->assertCreated();

        $secondAppointmentId = (int) $secondBooking->json('id');

        // 8. Travel past appointment start time and let doctor mark it completed
        $this->travelTo(CarbonImmutable::parse($thirdSlot, self::TZ)->addMinutes(15));

        $this->actingAs($doctor->user, 'sanctum')
            ->patchJson("/api/v1/appointments/{$secondAppointmentId}/status", [
                'status' => AppointmentStatus::Completed->value,
            ])
            ->assertOk()
            ->assertJsonPath('status', AppointmentStatus::Completed->value);

        // 9. Patient checks notifications (confirmed + rescheduled + cancelled + confirmed + completed = 5)
        $notificationsResponse = $this->withHeaders($patientHeaders)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 5);

        $latestNotificationId = (int) $notificationsResponse->json('data.0.id');

        $this->withHeaders($patientHeaders)
            ->patchJson("/api/v1/notifications/{$latestNotificationId}/read")
            ->assertOk();

        $this->withHeaders($patientHeaders)
            ->patchJson('/api/v1/notifications/read-all')
            ->assertNoContent();

        $this->withHeaders($patientHeaders)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 0);
    }
}
