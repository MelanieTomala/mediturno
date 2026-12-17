<?php

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendAppointmentNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 5;

    /**
     * @param  array<string, mixed>  $extraData
     */
    public function __construct(
        public readonly int $appointmentId,
        public readonly string $type,
        public readonly array $extraData = [],
    ) {}

    public function handle(NotificationService $notificationService): void
    {
        $created = $notificationService->persistAppointmentEvent(
            $this->appointmentId,
            $this->type,
            $this->extraData,
        );

        Log::info('Processed appointment notification job.', [
            'appointment_id' => $this->appointmentId,
            'type' => $this->type,
            'notifications_created' => $created,
            'queue_connection' => config('queue.default'),
        ]);
    }
}
