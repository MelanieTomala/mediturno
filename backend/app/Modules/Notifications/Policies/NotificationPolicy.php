<?php

namespace App\Modules\Notifications\Policies;

use App\Models\Notification;
use App\Models\User;

class NotificationPolicy
{
    public function markAsRead(User $user, Notification $notification): bool
    {
        return $user->id === $notification->user_id;
    }
}
