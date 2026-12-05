<?php

namespace Database\Factories;

use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Tenant;
use App\Modules\Tenancy\Services\TenantContext;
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
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'doctor_id' => fn (array $attributes) => Doctor::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHours(2),
            'reason' => fake()->sentence(4),
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn () => ['tenant_id' => $tenant->id]);
    }
}
