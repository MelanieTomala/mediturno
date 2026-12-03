<?php

namespace Tests\Feature;

use App\Models\Specialty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpecialtiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_listing_returns_only_active_specialties_ordered_by_name(): void
    {
        Specialty::factory()->create(['name' => 'Pediatría', 'is_active' => true]);
        Specialty::factory()->create(['name' => 'Cardiología', 'is_active' => true]);
        Specialty::factory()->inactive()->create(['name' => 'Alergología']);

        $response = $this->getJson('/api/v1/specialties?include_inactive=1');

        $response
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.name', 'Cardiología')
            ->assertJsonPath('1.name', 'Pediatría');
    }

    public function test_admin_can_list_inactive_specialties_when_requested(): void
    {
        Specialty::factory()->create(['name' => 'Cardiología', 'is_active' => true]);
        Specialty::factory()->inactive()->create(['name' => 'Alergología']);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/specialties?include_inactive=1')
            ->assertOk()
            ->assertJsonCount(2);
    }

    public function test_admin_can_create_update_deactivate_and_activate_specialty(): void
    {
        $admin = User::factory()->admin()->create();

        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/specialties', [
                'name' => 'Dermatología',
                'description' => 'Cuidado de la piel',
            ])
            ->assertCreated()
            ->assertJsonPath('name', 'Dermatología')
            ->assertJsonPath('is_active', true);

        $id = $created->json('id');

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/specialties/{$id}", [
                'name' => 'Dermatología Clínica',
            ])
            ->assertOk()
            ->assertJsonPath('name', 'Dermatología Clínica');

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/specialties/{$id}/deactivate")
            ->assertOk()
            ->assertJsonPath('is_active', false);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/specialties/{$id}/activate")
            ->assertOk()
            ->assertJsonPath('is_active', true);
    }

    public function test_duplicate_specialty_name_is_rejected_case_insensitively(): void
    {
        Specialty::factory()->create(['name' => 'Neurología']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/specialties', ['name' => 'neurología'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_non_admin_cannot_manage_specialties(): void
    {
        $specialty = Specialty::factory()->create();
        $patient = User::factory()->patient()->create();
        $doctor = User::factory()->doctor()->create();

        $this->actingAs($patient, 'sanctum')
            ->postJson('/api/v1/specialties', ['name' => 'Oncología'])
            ->assertForbidden();

        $this->actingAs($doctor, 'sanctum')
            ->putJson("/api/v1/specialties/{$specialty->id}", ['name' => 'Otro'])
            ->assertForbidden();

        $this->actingAs($doctor, 'sanctum')
            ->patchJson("/api/v1/specialties/{$specialty->id}/deactivate")
            ->assertForbidden();
    }
}
