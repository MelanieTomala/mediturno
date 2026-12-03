<?php

namespace App\Modules\Doctors\Policies;

use App\Models\Doctor;
use App\Models\User;

class DoctorPolicy
{
    public function update(User $user, Doctor $doctor): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isDoctor() && $user->doctor?->id === $doctor->id;
    }
}
