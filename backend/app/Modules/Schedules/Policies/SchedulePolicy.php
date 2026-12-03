<?php

namespace App\Modules\Schedules\Policies;

use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Schedule;
use App\Models\User;

class SchedulePolicy
{
    public function manageForDoctor(User $user, Doctor $doctor): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isDoctor() && $user->doctor?->id === $doctor->id;
    }

    public function manage(User $user, Schedule $schedule): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isDoctor() && $user->doctor?->id === $schedule->doctor_id;
    }

    public function manageBlockedSlot(User $user, BlockedSlot $blockedSlot): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isDoctor() && $user->doctor?->id === $blockedSlot->doctor_id;
    }
}
