<?php

namespace Tests\Unit;

use App\Models\Schedule;
use App\Modules\Schedules\Services\SlotGenerator;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class SlotGeneratorTest extends TestCase
{
    private SlotGenerator $generator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->generator = new SlotGenerator;
    }

    public function test_generates_exact_slots_for_matching_weekday_and_ignores_incomplete_tail(): void
    {
        // 2026-12-07 is a Monday (dayOfWeek = 1)
        $schedules = [
            new Schedule([
                'weekday' => 1,
                'start_time' => '08:00:00',
                'end_time' => '09:15:00',
                'slot_minutes' => 30,
            ]),
            new Schedule([
                'weekday' => 2, // Tuesday - should be ignored
                'start_time' => '08:00:00',
                'end_time' => '12:00:00',
                'slot_minutes' => 30,
            ]),
        ];

        $slots = $this->generator->generateForDate($schedules, '2026-12-07');

        $this->assertCount(2, $slots);
        $this->assertSame('2026-12-07T08:00:00-05:00', $slots[0]['starts_at']->toIso8601String());
        $this->assertSame('2026-12-07T08:30:00-05:00', $slots[0]['ends_at']->toIso8601String());
        $this->assertSame('2026-12-07T08:30:00-05:00', $slots[1]['starts_at']->toIso8601String());
        $this->assertSame('2026-12-07T09:00:00-05:00', $slots[1]['ends_at']->toIso8601String());
    }

    public function test_merges_and_sorts_multiple_blocks_on_the_same_day(): void
    {
        $schedules = [
            new Schedule([
                'weekday' => 1,
                'start_time' => '14:00:00',
                'end_time' => '15:00:00',
                'slot_minutes' => 60,
            ]),
            new Schedule([
                'weekday' => 1,
                'start_time' => '08:00:00',
                'end_time' => '09:00:00',
                'slot_minutes' => 30,
            ]),
        ];

        $slots = $this->generator->generateForDate($schedules, '2026-12-07');

        $this->assertCount(3, $slots);
        $this->assertSame('08:00', $slots[0]['starts_at']->format('H:i'));
        $this->assertSame('08:30', $slots[1]['starts_at']->format('H:i'));
        $this->assertSame('14:00', $slots[2]['starts_at']->format('H:i'));
    }

    public function test_returns_empty_list_on_days_without_schedule(): void
    {
        $schedules = [
            new Schedule([
                'weekday' => 1,
                'start_time' => '08:00:00',
                'end_time' => '12:00:00',
                'slot_minutes' => 30,
            ]),
        ];

        // 2026-12-06 is Sunday (0)
        $this->assertSame([], $this->generator->generateForDate($schedules, '2026-12-06'));
    }

    public function test_find_matching_slot_distinguishes_exact_grid_from_off_grid(): void
    {
        $schedules = [
            new Schedule([
                'weekday' => 1,
                'start_time' => '08:00:00',
                'end_time' => '10:00:00',
                'slot_minutes' => 30,
            ]),
        ];

        $exact = $this->generator->findMatchingSlot(
            $schedules,
            CarbonImmutable::parse('2026-12-07T08:30:00-05:00'),
        );
        $offGrid = $this->generator->findMatchingSlot(
            $schedules,
            CarbonImmutable::parse('2026-12-07T08:15:00-05:00'),
        );

        $this->assertNotNull($exact);
        $this->assertSame('2026-12-07T09:00:00-05:00', $exact['ends_at']->toIso8601String());
        $this->assertNull($offGrid);
    }

    public function test_generates_exact_boundary_slots_for_all_allowed_durations(): void
    {
        $cases = [
            ['end' => '09:00:00', 'minutes' => 15, 'expected_count' => 4, 'expected_last_end' => '09:00'],
            ['end' => '09:00:00', 'minutes' => 20, 'expected_count' => 3, 'expected_last_end' => '09:00'],
            ['end' => '09:00:00', 'minutes' => 30, 'expected_count' => 2, 'expected_last_end' => '09:00'],
            ['end' => '09:30:00', 'minutes' => 45, 'expected_count' => 2, 'expected_last_end' => '09:30'],
            ['end' => '10:00:00', 'minutes' => 60, 'expected_count' => 2, 'expected_last_end' => '10:00'],
        ];

        foreach ($cases as $case) {
            $schedules = [
                new Schedule([
                    'weekday' => 1,
                    'start_time' => '08:00:00',
                    'end_time' => $case['end'],
                    'slot_minutes' => $case['minutes'],
                ]),
            ];

            $slots = $this->generator->generateForDate($schedules, '2026-12-07');

            $this->assertCount($case['expected_count'], $slots, "Failed for {$case['minutes']} min");
            $this->assertSame('08:00', $slots[0]['starts_at']->format('H:i'));
            $this->assertSame($case['expected_last_end'], $slots[array_key_last($slots)]['ends_at']->format('H:i'));
        }
    }

    public function test_preserves_system_timezone_when_given_carbon_in_another_timezone(): void
    {
        $schedules = [
            new Schedule([
                'weekday' => 1,
                'start_time' => '08:00:00',
                'end_time' => '09:00:00',
                'slot_minutes' => 30,
            ]),
        ];

        // 2026-12-07T18:00:00Z is Monday 13:00 in America/Guayaquil (-05:00)
        $utcDate = CarbonImmutable::parse('2026-12-07T18:00:00+00:00');
        $slots = $this->generator->generateForDate($schedules, $utcDate);

        $this->assertCount(2, $slots);
        $this->assertSame('America/Guayaquil', $slots[0]['starts_at']->getTimezone()->getName());
        $this->assertSame('2026-12-07T08:00:00-05:00', $slots[0]['starts_at']->toIso8601String());
        $this->assertSame('2026-12-07T08:30:00-05:00', $slots[0]['ends_at']->toIso8601String());
    }
}
