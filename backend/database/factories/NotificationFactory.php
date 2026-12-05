<?php

namespace Database\Factories;

use App\Models\Notification;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notification>
 */
class NotificationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'user_id' => fn (array $attributes) => User::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'type' => 'appointment.confirmed',
            'data' => [
                'appointment_id' => fake()->numberBetween(1, 500),
                'starts_at' => now()->addDays(2)->toIso8601String(),
            ],
            'read_at' => null,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn () => ['tenant_id' => $tenant->id]);
    }

    public function read(): static
    {
        return $this->state(fn () => ['read_at' => now()]);
    }
}
