<?php

namespace App\Modules\Appointments\Policies;

use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
{
    public function view(User $user, Appointment $appointment): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isPatient()) {
            return $user->patient?->id === $appointment->patient_id;
        }

        if ($user->isDoctor()) {
            return $user->doctor?->id === $appointment->doctor_id;
        }

        return false;
    }

    public function cancel(User $user, Appointment $appointment): bool
    {
        return $this->view($user, $appointment);
    }

    public function reschedule(User $user, Appointment $appointment): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isPatient() && $user->patient?->id === $appointment->patient_id;
    }

    public function updateStatus(User $user, Appointment $appointment): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isDoctor() && $user->doctor?->id === $appointment->doctor_id;
    }
}
