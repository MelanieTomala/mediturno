<?php

namespace Database\Factories;

use App\Models\Doctor;
use App\Models\Schedule;
use App\Models\Tenant;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Schedule>
 */
class ScheduleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'doctor_id' => fn (array $attributes) => Doctor::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'weekday' => fake()->numberBetween(1, 5),
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'slot_minutes' => 30,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn () => ['tenant_id' => $tenant->id]);
    }
}
