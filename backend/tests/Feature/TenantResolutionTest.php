<?php

namespace Tests\Feature;

use App\Models\Specialty;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantResolutionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $autoTenant = false;

    public function test_resolves_tenant_via_header(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'clinica-norte']);
        Specialty::factory()->forTenant($tenant)->create(['name' => 'Cardiología']);

        $this->withHeader('X-Tenant-Slug', 'clinica-norte')
            ->getJson('/api/v1/specialties')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Cardiología');
    }

    public function test_resolves_tenant_via_subdomain(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'clinica-sur']);
        Specialty::factory()->forTenant($tenant)->create(['name' => 'Pediatría']);

        $this->getJson('http://clinica-sur.mediturno.test/api/v1/specialties')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Pediatría');

        $this->getJson('http://clinica-sur.localhost/api/v1/specialties')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Pediatría');
    }

    public function test_returns_400_tenant_required_when_missing_or_reserved_subdomain(): void
    {
        $this->getJson('/api/v1/specialties')
            ->assertStatus(400)
            ->assertJsonPath('code', 'TENANT_REQUIRED');

        $this->getJson('http://www.mediturno.test/api/v1/specialties')
            ->assertStatus(400)
            ->assertJsonPath('code', 'TENANT_REQUIRED');
    }

    public function test_returns_404_tenant_not_found_for_unknown_slug(): void
    {
        $this->withHeader('X-Tenant-Slug', 'non-existent-clinic')
            ->getJson('/api/v1/specialties')
            ->assertStatus(404)
            ->assertJsonPath('code', 'TENANT_NOT_FOUND');
    }

    public function test_returns_403_tenant_suspended_for_suspended_tenant(): void
    {
        $tenant = Tenant::factory()->suspended()->create(['slug' => 'clinica-pausada']);

        $this->withHeader('X-Tenant-Slug', $tenant->slug)
            ->getJson('/api/v1/specialties')
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_SUSPENDED');
    }

    public function test_get_tenant_returns_public_metadata_and_branding(): void
    {
        $tenant = Tenant::factory()->create([
            'name' => 'Clínica Norte',
            'slug' => 'clinica-norte',
            'timezone' => 'America/Bogota',
            'settings' => [
                'branding' => [
                    'primary_color' => '#0f766e',
                    'logo_url' => 'https://example.com/logo.png',
                ],
            ],
        ]);

        $this->withHeader('X-Tenant-Slug', $tenant->slug)
            ->getJson('/api/v1/tenant')
            ->assertOk()
            ->assertExactJson([
                'id' => $tenant->id,
                'name' => 'Clínica Norte',
                'slug' => 'clinica-norte',
                'timezone' => 'America/Bogota',
                'branding' => [
                    'primary_color' => '#0f766e',
                    'logo_url' => 'https://example.com/logo.png',
                ],
            ]);
    }

    public function test_health_endpoint_does_not_require_tenant(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }
}
