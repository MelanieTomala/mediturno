<?php

namespace App\Modules\Notifications\Services;

use App\Models\Appointment;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Notifications\Jobs\SendAppointmentNotificationJob;
use App\Modules\Tenancy\Services\TenantContext;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationService
{
    public function __construct(
        private readonly TenantSettingsResolver $settings,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * Dispatches an asynchronous job to persist notifications for both the patient and doctor.
     * Failures are logged and never propagated so appointment transactions are never blocked.
     *
     * @param  array<string, mixed>  $extraData
     */
    public function notifyAppointmentEvent(Appointment $appointment, string $type, array $extraData = []): void
    {
        try {
            SendAppointmentNotificationJob::dispatch($appointment->id, $type, $extraData);
        } catch (Throwable $e) {
            Log::error('Failed to dispatch appointment notification job.', [
                'appointment_id' => $appointment->id,
                'type' => $type,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Persists in-app notifications for an appointment event (invoked by the queue worker).
     *
     * @param  array<string, mixed>  $extraData
     */
    public function persistAppointmentEvent(int $appointmentId, string $type, array $extraData = []): int
    {
        $appointment = Appointment::withoutTenantScope()
            ->with('tenant:id,name,slug,timezone,status,settings')
            ->find($appointmentId);

        if ($appointment === null || $appointment->tenant === null) {
            return 0;
        }

        return $this->tenantContext->runFor($appointment->tenant, function () use ($appointment, $type, $extraData): int {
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
                'tenant' => $appointment->tenant?->name,
                ...$extraData,
            ];

            $recipientIds = array_filter([
                $appointment->patient?->user_id,
                $appointment->doctor?->user_id,
            ], static fn (?int $id): bool => $id !== null);

            $created = 0;

            foreach ($recipientIds as $userId) {
                Notification::create([
                    'tenant_id' => $appointment->tenant_id,
                    'user_id' => $userId,
                    'type' => $type,
                    'data' => $data,
                ]);
                $created++;
            }

            return $created;
        });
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
