<?php

namespace App\Enums;

enum AppointmentStatus: string
{
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case NoShow = 'no_show';

    /**
     * Only confirmed appointments can transition to a terminal state.
     */
    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Confirmed => in_array($target, [
                self::Cancelled,
                self::Completed,
                self::NoShow,
            ], true),
            self::Cancelled, self::Completed, self::NoShow => false,
        };
    }

    public function isTerminal(): bool
    {
        return $this !== self::Confirmed;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
