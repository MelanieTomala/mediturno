<?php

namespace App\Modules\Notifications\Services;

use App\Models\Appointment;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationService
{
    public function __construct(
        private readonly TenantSettingsResolver $settings,
    ) {}

    /**
     * Persists in-app notifications for both the patient and the doctor involved in an appointment event.
     * Failures are logged and never propagated so appointment transactions are never blocked.
     *
     * @param  array<string, mixed>  $extraData
     */
    public function notifyAppointmentEvent(Appointment $appointment, string $type, array $extraData = []): void
    {
        try {
            $appointment->loadMissing([
                'patient.user:id,name',
                'doctor.user:id,name',
                'specialty:id,name',
            ]);

            $tz = $this->settings->timezone();

            $data = [
                'appointment_id' => $appointment->id,
                'starts_at' => $appointment->starts_at->copy()->setTimezone($tz)->toIso8601String(),
                'ends_at' => $appointment->ends_at->copy()->setTimezone($tz)->toIso8601String(),
                'doctor' => $appointment->doctor?->user?->name,
                'patient' => $appointment->patient?->user?->name,
                'specialty' => $appointment->specialty?->name,
                ...$extraData,
            ];

            $recipientIds = array_filter([
                $appointment->patient?->user_id,
                $appointment->doctor?->user_id,
            ], static fn (?int $id): bool => $id !== null);

            foreach ($recipientIds as $userId) {
                Notification::create([
                    'tenant_id' => $appointment->tenant_id,
                    'user_id' => $userId,
                    'type' => $type,
                    'data' => $data,
                ]);
            }
        } catch (Throwable $e) {
            Log::error('Failed to persist appointment notifications.', [
                'appointment_id' => $appointment->id,
                'type' => $type,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{paginator: LengthAwarePaginator, unread_count: int}
     */
    public function listForUser(User $user, array $filters): array
    {
        $query = $user->notifications()
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($filters['unread']) && filter_var($filters['unread'], FILTER_VALIDATE_BOOLEAN)) {
            $query->unread();
        }

        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return [
            'paginator' => $query->paginate($perPage),
            'unread_count' => $user->notifications()->unread()->count(),
        ];
    }

    public function markAsRead(Notification $notification): Notification
    {
        if ($notification->read_at === null) {
            $tz = $this->settings->timezone();

            $notification->update([
                'read_at' => CarbonImmutable::now($tz),
            ]);
        }

        return $notification;
    }

    public function markAllAsRead(User $user): void
    {
        $tz = $this->settings->timezone();

        $user->notifications()
            ->unread()
            ->update([
                'read_at' => CarbonImmutable::now($tz),
            ]);
    }
}
