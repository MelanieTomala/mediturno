<?php

namespace Database\Factories;

use App\Models\Doctor;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Doctor>
 */
class DoctorFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'user_id' => fn (array $attributes) => User::factory()
                ->state(['tenant_id' => $attributes['tenant_id']])
                ->doctor()
                ->create()
                ->id,
            'license_number' => 'MSP-'.fake()->unique()->numerify('######'),
            'phone' => fake()->numerify('09########'),
            'bio' => fake()->sentence(12),
            'is_active' => true,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn () => ['tenant_id' => $tenant->id]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
