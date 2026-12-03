<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\Notification;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Guayaquil';

    public function test_user_lists_own_notifications_with_unread_count_and_filter(): void
    {
        $user = User::factory()->patient()->create();
        $otherUser = User::factory()->patient()->create();

        $olderUnread = Notification::factory()->create([
            'user_id' => $user->id,
            'type' => 'appointment.confirmed',
            'created_at' => now()->subMinutes(10),
        ]);

        $readNotification = Notification::factory()->read()->create([
            'user_id' => $user->id,
            'type' => 'appointment.completed',
            'created_at' => now()->subMinutes(5),
        ]);

        $newestUnread = Notification::factory()->create([
            'user_id' => $user->id,
            'type' => 'appointment.cancelled',
            'created_at' => now()->subMinute(),
        ]);

        // Another user's notification must not appear
        Notification::factory()->create(['user_id' => $otherUser->id]);

        // List all (newest first)
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.unread_count', 2)
            ->assertJsonPath('data.0.id', $newestUnread->id)
            ->assertJsonPath('data.1.id', $readNotification->id)
            ->assertJsonPath('data.2.id', $olderUnread->id);

        // Filter ?unread=1
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/notifications?unread=1')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.unread_count', 2);
    }

    public function test_mark_single_notification_as_read_and_forbid_other_user(): void
    {
        $owner = User::factory()->patient()->create();
        $intruder = User::factory()->patient()->create();

        $notification = Notification::factory()->create([
            'user_id' => $owner->id,
            'read_at' => null,
        ]);

        // Another user receives 403
        $this->actingAs($intruder, 'sanctum')
            ->patchJson("/api/v1/notifications/{$notification->id}/read")
            ->assertForbidden();

        // Owner marks as read -> 200 with non-null read_at and unread_count = 0
        $response = $this->actingAs($owner, 'sanctum')
            ->patchJson("/api/v1/notifications/{$notification->id}/read")
            ->assertOk()
            ->assertJsonPath('id', $notification->id);

        $this->assertNotNull($response->json('read_at'));

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 0);
    }

    public function test_mark_all_as_read_affects_only_authenticated_user(): void
    {
        $user = User::factory()->patient()->create();
        $otherUser = User::factory()->patient()->create();

        Notification::factory()->count(3)->create(['user_id' => $user->id, 'read_at' => null]);
        Notification::factory()->count(2)->create(['user_id' => $otherUser->id, 'read_at' => null]);

        $this->actingAs($user, 'sanctum')
            ->patchJson('/api/v1/notifications/read-all')
            ->assertNoContent();

        $this->assertSame(0, $user->notifications()->unread()->count());
        $this->assertSame(2, $otherUser->notifications()->unread()->count());
    }

    public function test_notification_persistence_failure_never_blocks_appointment_booking(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 07:00:00', self::TZ);
        $this->travelTo($now);

        $targetDay = $now->addDays(2);
        $doctor = Doctor::factory()->create();
        $specialty = Specialty::factory()->create();
        $doctor->specialties()->attach($specialty->id);
        $patient = Patient::factory()->create();

        Schedule::create([
            'doctor_id' => $doctor->id,
            'weekday' => $targetDay->dayOfWeek,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ]);

        // Force Notification creation to throw; NotificationService must catch and log without blocking booking.
        Notification::creating(function (): void {
            throw new RuntimeException('Simulated notification write failure');
        });

        try {
            $slotStart = $targetDay->setTime(9, 0);

            $this->actingAs($patient->user, 'sanctum')
                ->postJson('/api/v1/appointments', [
                    'doctor_id' => $doctor->id,
                    'specialty_id' => $specialty->id,
                    'starts_at' => $slotStart->toIso8601String(),
                ])
                ->assertCreated()
                ->assertJsonPath('status', 'confirmed');
        } finally {
            Event::forget('eloquent.creating: '.Notification::class);
        }

        $this->assertDatabaseHas('appointments', [
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
        ]);
        $this->assertSame(0, Notification::count());
    }
}
