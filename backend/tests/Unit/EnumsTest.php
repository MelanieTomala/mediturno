<?php

namespace Tests\Unit;

use App\Enums\AppointmentStatus;
use App\Enums\Role;
use PHPUnit\Framework\TestCase;

class EnumsTest extends TestCase
{
    public function test_role_values_match_expected_roles(): void
    {
        $this->assertSame(['super_admin', 'admin', 'doctor', 'patient'], Role::values());
    }

    public function test_confirmed_appointment_can_transition_to_terminal_states(): void
    {
        $this->assertTrue(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::Cancelled));
        $this->assertTrue(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::Completed));
        $this->assertTrue(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::NoShow));
        $this->assertFalse(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::Confirmed));
        $this->assertFalse(AppointmentStatus::Confirmed->isTerminal());
    }

    public function test_terminal_states_cannot_transition_anywhere(): void
    {
        $terminals = [
            AppointmentStatus::Cancelled,
            AppointmentStatus::Completed,
            AppointmentStatus::NoShow,
        ];

        foreach ($terminals as $from) {
            $this->assertTrue($from->isTerminal());

            foreach (AppointmentStatus::cases() as $to) {
                $this->assertFalse(
                    $from->canTransitionTo($to),
                    "Expected {$from->value} -> {$to->value} to be forbidden.",
                );
            }
        }
    }
}
