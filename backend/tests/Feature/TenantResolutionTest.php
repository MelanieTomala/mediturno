<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantResolutionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $autoTenant = false;

    public function test_public_marketplace_catalog_works_without_tenant_header_and_hides_suspended_clinics(): void
    {
        $norte = Tenant::factory()->create(['name' => 'Clínica Norte', 'slug' => 'clinica-norte']);
        $sur = Tenant::factory()->create(['name' => 'Clínica Sur', 'slug' => 'clinica-sur']);
        $suspended = Tenant::factory()->suspended()->create(['name' => 'Clínica Pausada', 'slug' => 'clinica-pausada']);

        $specNorte = Specialty::factory()->forTenant($norte)->create(['name' => 'Cardiología Norte']);
        $specSur = Specialty::factory()->forTenant($sur)->create(['name' => 'Pediatría Sur']);
        Specialty::factory()->forTenant($suspended)->create(['name' => 'Dermatología Pausada']);

        $docNorte = Doctor::factory()->forTenant($norte)->create();
        $docNorte->syncSpecialties([$specNorte->id]);
        $docSur = Doctor::factory()->forTenant($sur)->create();
        $docSur->syncSpecialties([$specSur->id]);
        Doctor::factory()->forTenant($suspended)->create();

        // GET /tenants returns only active clinics
        $this->getJson('/api/v1/tenants')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonMissing(['slug' => 'clinica-pausada']);

        // GET /specialties returns all active clinics' specialties with tenant metadata
        $this->getJson('/api/v1/specialties')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonMissing(['name' => 'Dermatología Pausada'])
            ->assertJsonStructure([['id', 'name', 'tenant' => ['id', 'name', 'slug']]]);

        // GET /doctors returns all active clinics' doctors with tenant metadata
        $this->getJson('/api/v1/doctors')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure(['data' => [['id', 'name', 'tenant' => ['id', 'name', 'slug']]]]);
    }

    public function test_resolves_optional_tenant_via_header_query_param_and_subdomain(): void
    {
        $norte = Tenant::factory()->create(['slug' => 'clinica-norte']);
        $sur = Tenant::factory()->create(['slug' => 'clinica-sur']);

        Specialty::factory()->forTenant($norte)->create(['name' => 'Cardiología']);
        Specialty::factory()->forTenant($sur)->create(['name' => 'Pediatría']);

        $this->getJson('/api/v1/specialties', ['X-Tenant-Slug' => 'clinica-norte'])
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Cardiología');

        $this->getJson('/api/v1/specialties?tenant_slug=clinica-sur')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Pediatría');

        $this->getJson('http://clinica-sur.mediturno.test/api/v1/specialties')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Pediatría');

        $this->getJson('http://clinica-sur.localhost/api/v1/specialties')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Pediatría');
    }

    public function test_returns_404_tenant_not_found_and_403_tenant_suspended_for_explicit_slug(): void
    {
        $suspended = Tenant::factory()->suspended()->create(['slug' => 'clinica-pausada']);

        $this->getJson('/api/v1/specialties', ['X-Tenant-Slug' => 'non-existent-clinic'])
            ->assertStatus(404)
            ->assertJsonPath('code', 'TENANT_NOT_FOUND');

        $this->getJson('/api/v1/specialties?tenant_slug=clinica-pausada')
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_SUSPENDED');

        $this->getJson('/api/v1/specialties', ['X-Tenant-Slug' => $suspended->slug])
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_SUSPENDED');
    }

    public function test_get_tenant_works_with_explicit_slug_or_authenticated_clinic_staff_and_rejects_guest_without_slug(): void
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

        // Guest without slug or reserved subdomain -> 400 TENANT_REQUIRED
        $this->getJson('/api/v1/tenant')
            ->assertStatus(400)
            ->assertJsonPath('code', 'TENANT_REQUIRED');

        $this->getJson('http://www.mediturno.test/api/v1/tenant')
            ->assertStatus(400)
            ->assertJsonPath('code', 'TENANT_REQUIRED');

        // Explicit X-Tenant-Slug
        $this->getJson('/api/v1/tenant', ['X-Tenant-Slug' => $tenant->slug])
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

        // Authenticated clinic admin without X-Tenant-Slug -> auto-resolved
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $token = $admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/tenant')
            ->assertOk()
            ->assertJsonPath('slug', 'clinica-norte');
    }

    public function test_unified_login_authenticates_all_four_roles_without_tenant_header(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'clinica-norte']);

        $superAdmin = User::factory()->superAdmin()->create(['email' => 'sa@test.com', 'password' => 'secret123']);
        $admin = User::factory()->admin()->forTenant($tenant)->create(['email' => 'admin@test.com', 'password' => 'secret123']);
        $doctorUser = User::factory()->doctor()->forTenant($tenant)->create(['email' => 'doc@test.com', 'password' => 'secret123']);
        Doctor::factory()->forTenant($tenant)->for($doctorUser)->create();
        $patientUser = User::factory()->patient()->create(['email' => 'pat@test.com', 'password' => 'secret123']);
        Patient::factory()->for($patientUser)->create();

        $this->postJson('/api/v1/auth/login', ['email' => 'sa@test.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('user.id', $superAdmin->id)
            ->assertJsonPath('user.role', Role::SuperAdmin->value)
            ->assertJsonPath('user.tenant', null);

        $this->postJson('/api/v1/auth/login', ['email' => 'admin@test.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('user.id', $admin->id)
            ->assertJsonPath('user.role', Role::Admin->value)
            ->assertJsonPath('user.tenant.slug', 'clinica-norte');

        $this->postJson('/api/v1/auth/login', ['email' => 'doc@test.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('user.id', $doctorUser->id)
            ->assertJsonPath('user.role', Role::Doctor->value)
            ->assertJsonPath('user.tenant.slug', 'clinica-norte');

        $this->postJson('/api/v1/auth/login', ['email' => 'pat@test.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('user.id', $patientUser->id)
            ->assertJsonPath('user.role', Role::Patient->value)
            ->assertJsonPath('user.tenant', null);
    }

    public function test_clinic_staff_suspended_or_mismatched_header_returns_403(): void
    {
        $activeTenant = Tenant::factory()->create(['slug' => 'clinic-active']);
        $otherTenant = Tenant::factory()->create(['slug' => 'clinic-other']);
        $suspendedTenant = Tenant::factory()->suspended()->create(['slug' => 'clinic-suspended']);

        $suspendedAdmin = User::factory()->admin()->forTenant($suspendedTenant)->create([
            'email' => 'suspended@test.com',
            'password' => 'secret123',
        ]);

        // Suspended clinic staff cannot log in
        $this->postJson('/api/v1/auth/login', [
            'email' => 'suspended@test.com',
            'password' => 'secret123',
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_SUSPENDED');

        // Suspended clinic staff with existing token gets 403 TENANT_SUSPENDED on authenticated requests
        $suspendedToken = $suspendedAdmin->createToken('api')->plainTextToken;
        $this->withToken($suspendedToken)
            ->getJson('/api/v1/me')
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_SUSPENDED');

        auth()->forgetGuards();

        // Active clinic staff sending conflicting X-Tenant-Slug header gets 403 TENANT_MISMATCH
        $activeAdmin = User::factory()->admin()->forTenant($activeTenant)->create();
        $activeToken = $activeAdmin->createToken('api')->plainTextToken;

        $this->withHeader('X-Tenant-Slug', $otherTenant->slug)
            ->withToken($activeToken)
            ->getJson('/api/v1/me')
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_MISMATCH');
    }

    public function test_health_endpoint_does_not_require_tenant(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }
}
