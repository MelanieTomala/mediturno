<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Doctor;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DoctorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_listing_filters_by_specialty_and_avoids_n_plus_one_queries(): void
    {
        $cardio = Specialty::factory()->create(['name' => 'Cardiología']);
        $pediatrics = Specialty::factory()->create(['name' => 'Pediatría']);

        $doctors = Doctor::factory()->count(12)->create();
        $doctors->each(fn (Doctor $d) => $d->syncSpecialties([$cardio->id, $pediatrics->id]));

        // Inactive doctor must not appear publicly
        $inactiveDoctor = Doctor::factory()->inactive()->create();
        $inactiveDoctor->syncSpecialties([$cardio->id]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->getJson("/api/v1/doctors?specialty_id={$cardio->id}&per_page=15");

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response
            ->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonStructure([
                'data' => [['id', 'name', 'license_number', 'phone', 'bio', 'is_active', 'specialties']],
                'links',
                'meta',
            ]);

        // Constant query count (tenant + count + doctors + users + specialties + tenant eager-load), never proportional to 12 doctors.
        $this->assertLessThanOrEqual(7, count($queries), 'Detected N+1 queries on GET /doctors');
        $this->assertArrayNotHasKey('email', $response->json('data.0'));
    }

    public function test_admin_can_register_doctor_with_specialties(): void
    {
        $admin = User::factory()->admin()->create();
        $s1 = Specialty::factory()->create();
        $s2 = Specialty::factory()->create();

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/doctors', [
            'name' => 'Dr. Carlos Ruiz',
            'email' => 'cruiz@example.com',
            'password' => 'secret123',
            'license_number' => 'MSP-77777',
            'phone' => '0998887777',
            'bio' => 'Cardiólogo clínico',
            'specialty_ids' => [$s1->id, $s2->id],
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('name', 'Dr. Carlos Ruiz')
            ->assertJsonPath('license_number', 'MSP-77777')
            ->assertJsonCount(2, 'specialties');

        $this->assertDatabaseHas('users', [
            'email' => 'cruiz@example.com',
            'role' => Role::Doctor->value,
        ]);
    }

    public function test_register_doctor_rejects_duplicate_license_or_empty_or_inactive_specialties(): void
    {
        $admin = User::factory()->admin()->create();
        $active = Specialty::factory()->create();
        $inactive = Specialty::factory()->inactive()->create();
        Doctor::factory()->create(['license_number' => 'MSP-99999']);

        // Duplicate license
        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/doctors', [
            'name' => 'Dr. A',
            'email' => 'dra@example.com',
            'password' => 'secret123',
            'license_number' => 'MSP-99999',
            'specialty_ids' => [$active->id],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['license_number']);

        // Empty specialty_ids
        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/doctors', [
            'name' => 'Dr. B',
            'email' => 'drb@example.com',
            'password' => 'secret123',
            'license_number' => 'MSP-88888',
            'specialty_ids' => [],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['specialty_ids']);

        // Inactive specialty
        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/doctors', [
            'name' => 'Dr. C',
            'email' => 'drc@example.com',
            'password' => 'secret123',
            'license_number' => 'MSP-88887',
            'specialty_ids' => [$inactive->id],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['specialty_ids.0']);
    }

    public function test_admin_can_update_doctor_and_sync_specialties(): void
    {
        $admin = User::factory()->admin()->create();
        $s1 = Specialty::factory()->create();
        $s2 = Specialty::factory()->create();
        $doctor = Doctor::factory()->create();
        $doctor->syncSpecialties([$s1->id]);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/doctors/{$doctor->id}", [
                'name' => 'Dr. Renombrado',
                'specialty_ids' => [$s2->id],
            ])
            ->assertOk()
            ->assertJsonPath('name', 'Dr. Renombrado')
            ->assertJsonCount(1, 'specialties')
            ->assertJsonPath('specialties.0.id', $s2->id);
    }

    public function test_doctor_can_update_only_own_phone_and_bio_and_cannot_edit_another_doctor(): void
    {
        $doctorA = Doctor::factory()->create(['license_number' => 'MSP-11111']);
        $doctorB = Doctor::factory()->create();
        $specialty = Specialty::factory()->create();
        $doctorA->syncSpecialties([$specialty->id]);

        // Own profile: phone & bio updated, license_number ignored
        $this->actingAs($doctorA->user, 'sanctum')
            ->putJson("/api/v1/doctors/{$doctorA->id}", [
                'phone' => '0911111111',
                'bio' => 'Nueva biografía',
                'license_number' => 'HACK-000',
            ])
            ->assertOk()
            ->assertJsonPath('phone', '0911111111')
            ->assertJsonPath('bio', 'Nueva biografía')
            ->assertJsonPath('license_number', 'MSP-11111');

        // Another doctor: forbidden
        $this->actingAs($doctorB->user, 'sanctum')
            ->putJson("/api/v1/doctors/{$doctorA->id}", [
                'bio' => 'No autorizado',
            ])
            ->assertForbidden();
    }
}
