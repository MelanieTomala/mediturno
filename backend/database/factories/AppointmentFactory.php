<?php

namespace Database\Factories;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()
            ->addDays(fake()->numberBetween(1, 30))
            ->setTime(fake()->numberBetween(8, 16), fake()->randomElement([0, 30]));

        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'patient_id' => fn (array $attributes) => Patient::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'doctor_id' => fn (array $attributes) => Doctor::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'specialty_id' => fn (array $attributes) => Specialty::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
            'reason' => fake()->sentence(6),
            'cancelled_at' => null,
            'cancelled_by' => null,
            'cancellation_reason' => null,
            'previous_starts_at' => null,
            'reschedule_count' => 0,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn () => ['tenant_id' => $tenant->id]);
    }

    public function cancelled(?User $by = null, ?string $reason = 'Cancelled by user'): static
    {
        return $this->state(fn () => [
            'status' => AppointmentStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $by?->id,
            'cancellation_reason' => $reason,
        ]);
    }

    public function completed(): static
    {
        $start = now()->subDays(fake()->numberBetween(1, 15))->setTime(9, 0);

        return $this->state(fn () => [
            'starts_at' => $start,
            'ends_at' => $start->copy()->addMinutes(30),
            'status' => AppointmentStatus::Completed,
        ]);
    }

    public function noShow(): static
    {
        $start = now()->subDays(fake()->numberBetween(1, 15))->setTime(10, 0);

        return $this->state(fn () => [
            'starts_at' => $start,
            'ends_at' => $start->copy()->addMinutes(30),
            'status' => AppointmentStatus::NoShow,
        ]);
    }
}
