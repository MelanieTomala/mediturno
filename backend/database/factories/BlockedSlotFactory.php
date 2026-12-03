<?php

namespace Database\Factories;

use App\Models\BlockedSlot;
use App\Models\Doctor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BlockedSlot>
 */
class BlockedSlotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addDays(fake()->numberBetween(2, 20))->setTime(14, 0);

        return [
            'doctor_id' => Doctor::factory(),
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHours(2),
            'reason' => fake()->sentence(4),
        ];
    }
}
