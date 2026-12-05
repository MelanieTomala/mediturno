<?php

namespace App\Modules\Schedules\Services;

use App\Models\Schedule;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Pure domain service that derives discrete appointment slots for a given date
 * from a doctor's weekly schedule blocks.
 */
class SlotGenerator
{
    public function __construct(
        private readonly ?TenantSettingsResolver $settings = null,
    ) {}

    /**
     * Generates sorted [starts_at, ends_at) slots for the given date in tenant timezone.
     *
     * @param  iterable<Schedule>  $schedules
     * @return list<array{starts_at: CarbonImmutable, ends_at: CarbonImmutable}>
     */
    public function generateForDate(iterable $schedules, CarbonInterface|string $date): array
    {
        $timezone = $this->timezone();
        $targetDate = $date instanceof CarbonInterface
            ? CarbonImmutable::instance($date)->setTimezone($timezone)->startOfDay()
            : CarbonImmutable::parse($date, $timezone)->startOfDay();

        $weekday = $targetDate->dayOfWeek; // 0 = Sunday .. 6 = Saturday
        $slots = [];

        $matching = Collection::wrap($schedules)
            ->filter(fn (Schedule $schedule) => $schedule->weekday === $weekday)
            ->sortBy('start_time');

        foreach ($matching as $schedule) {
            $blockStart = $this->combineDateAndTime($targetDate, $schedule->start_time, $timezone);
            $blockEnd = $this->combineDateAndTime($targetDate, $schedule->end_time, $timezone);
            $minutes = $schedule->slot_minutes;

            if ($minutes <= 0 || $blockStart->gte($blockEnd)) {
                continue;
            }

            $cursor = $blockStart;
            while ($cursor->addMinutes($minutes)->lte($blockEnd)) {
                $slotEnd = $cursor->addMinutes($minutes);
                $slots[] = [
                    'starts_at' => $cursor,
                    'ends_at' => $slotEnd,
                ];
                $cursor = $slotEnd;
            }
        }

        usort($slots, fn (array $a, array $b) => $a['starts_at']->getTimestamp() <=> $b['starts_at']->getTimestamp());

        return $slots;
    }

    /**
     * Checks whether a given start timestamp matches an exact generated slot and returns its end.
     *
     * @param  iterable<Schedule>  $schedules
     */
    public function findMatchingSlot(iterable $schedules, CarbonInterface $startsAt): ?array
    {
        $timezone = $this->timezone();
        $target = CarbonImmutable::instance($startsAt)->setTimezone($timezone);

        foreach ($this->generateForDate($schedules, $target) as $slot) {
            if ($slot['starts_at']->equalTo($target)) {
                return $slot;
            }
        }

        return null;
    }

    private function timezone(): string
    {
        if ($this->settings !== null) {
            return $this->settings->timezone();
        }

        if (function_exists('app') && app()->bound(TenantSettingsResolver::class)) {
            return app(TenantSettingsResolver::class)->timezone();
        }

        return (string) config('mediturno.timezone', 'America/Guayaquil');
    }

    private function combineDateAndTime(CarbonImmutable $date, string $time, string $timezone): CarbonImmutable
    {
        $normalizedTime = strlen($time) === 5 ? $time.':00' : $time;

        return CarbonImmutable::parse($date->format('Y-m-d').' '.$normalizedTime, $timezone);
    }
}
