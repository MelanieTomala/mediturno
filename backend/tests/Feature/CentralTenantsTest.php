<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\TenantStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CentralTenantsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $autoTenant = false;

    public function test_central_login_succeeds_for_super_admin_and_rejects_clinic_users(): void
    {
        $superAdmin = User::factory()->superAdmin()->create([
            'email' => 'superadmin@mediturno.test',
            'password' => 'secret123',
        ]);

        $tenant = Tenant::factory()->create();
        User::factory()->admin()->forTenant($tenant)->create([
            'email' => 'clinicadmin@mediturno.test',
            'password' => 'secret123',
        ]);

        $this->postJson('/api/v1/central/auth/login', [
            'email' => 'superadmin@mediturno.test',
            'password' => 'secret123',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'user'])
            ->assertJsonPath('user.id', $superAdmin->id)
            ->assertJsonPath('user.role', Role::SuperAdmin->value);

        $this->postJson('/api/v1/central/auth/login', [
            'email' => 'clinicadmin@mediturno.test',
            'password' => 'secret123',
        ])->assertStatus(403);

        $this->postJson('/api/v1/central/auth/login', [
            'email' => 'superadmin@mediturno.test',
            'password' => 'wrong-password',
        ])->assertStatus(401);
    }

    public function test_super_admin_can_create_tenant_atomically_with_initial_admin_who_can_log_in(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $token = $superAdmin->createToken('central-api')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/v1/central/tenants', [
                'name' => 'Clínica Este',
                'slug' => 'clinica-este',
                'timezone' => 'America/Guayaquil',
                'settings' => [
                    'cancellation_min_hours' => 3,
                    'booking_max_days_ahead' => 45,
                    'branding' => ['primary_color' => '#1d4ed8'],
                ],
                'admin' => [
                    'name' => 'Admin Este',
                    'email' => 'admin@clinicaeste.test',
                    'password' => 'password123',
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('slug', 'clinica-este')
            ->assertJsonPath('status', TenantStatus::Active->value)
            ->assertJsonPath('settings.cancellation_min_hours', 3);

        $tenantId = $response->json('id');

        $this->assertDatabaseHas('users', [
            'tenant_id' => $tenantId,
            'email' => 'admin@clinicaeste.test',
            'role' => Role::Admin->value,
        ]);

        // Newly created clinic admin can immediately authenticate under the new tenant.
        $this->withHeader('X-Tenant-Slug', 'clinica-este')
            ->postJson('/api/v1/auth/login', [
                'email' => 'admin@clinicaeste.test',
                'password' => 'password123',
            ])
            ->assertOk()
            ->assertJsonPath('user.email', 'admin@clinicaeste.test')
            ->assertJsonPath('user.role', Role::Admin->value);
    }

    public function test_reserved_and_duplicate_slugs_are_rejected_with_422(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $token = $superAdmin->createToken('central-api')->plainTextToken;

        Tenant::factory()->create(['slug' => 'clinica-existente']);

        foreach (['www', 'api', 'admin', 'central', 'localhost', 'clinica-existente'] as $slug) {
            $this->withToken($token)
                ->postJson('/api/v1/central/tenants', [
                    'name' => 'Invalid Clinic',
                    'slug' => $slug,
                    'admin' => [
                        'name' => 'Admin',
                        'email' => "admin-{$slug}@test.com",
                        'password' => 'password123',
                    ],
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['slug']);
        }
    }

    public function test_super_admin_can_update_tenant_and_merge_settings_cleanly(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $token = $superAdmin->createToken('central-api')->plainTextToken;

        $tenant = Tenant::factory()->create([
            'timezone' => 'America/Guayaquil',
            'settings' => [
                'cancellation_min_hours' => 2,
                'booking_max_days_ahead' => 60,
                'branding' => ['primary_color' => '#696cff', 'logo_url' => null],
            ],
        ]);

        $this->withToken($token)
            ->putJson("/api/v1/central/tenants/{$tenant->id}", [
                'timezone' => 'America/Bogota',
                'settings' => [
                    'cancellation_min_hours' => 6,
                    'branding' => ['primary_color' => '#0f766e'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('timezone', 'America/Bogota')
            ->assertJsonPath('settings.cancellation_min_hours', 6)
            ->assertJsonPath('settings.booking_max_days_ahead', 60)
            ->assertJsonPath('settings.branding.primary_color', '#0f766e');
    }

    public function test_super_admin_can_suspend_and_reactivate_tenant_with_immediate_effect(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $token = $superAdmin->createToken('central-api')->plainTextToken;

        $tenant = Tenant::factory()->create(['slug' => 'clinica-toggle']);

        $this->withToken($token)
            ->patchJson("/api/v1/central/tenants/{$tenant->id}/suspend")
            ->assertOk()
            ->assertJsonPath('status', TenantStatus::Suspended->value);

        $this->withHeader('X-Tenant-Slug', $tenant->slug)
            ->getJson('/api/v1/tenant')
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_SUSPENDED');

        $this->withToken($token)
            ->patchJson("/api/v1/central/tenants/{$tenant->id}/activate")
            ->assertOk()
            ->assertJsonPath('status', TenantStatus::Active->value);

        $this->withHeader('X-Tenant-Slug', $tenant->slug)
            ->getJson('/api/v1/tenant')
            ->assertOk()
            ->assertJsonPath('slug', $tenant->slug);
    }

    public function test_central_metrics_returns_platform_wide_aggregates(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $token = $superAdmin->createToken('central-api')->plainTextToken;

        $activeTenant = Tenant::factory()->create();
        Tenant::factory()->suspended()->create();

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        $context->runFor($activeTenant, function () use ($activeTenant): void {
            $specialty = Specialty::factory()->forTenant($activeTenant)->create();
            $doctor = Doctor::factory()->forTenant($activeTenant)->create();
            $doctor->syncSpecialties([$specialty->id]);
            $patient = Patient::factory()->forTenant($activeTenant)->create();
            Appointment::factory()->forTenant($activeTenant)->create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
            ]);
        });

        $this->withToken($token)
            ->getJson('/api/v1/central/metrics')
            ->assertOk()
            ->assertJsonPath('totals.tenants', 2)
            ->assertJsonPath('totals.active_tenants', 1)
            ->assertJsonPath('totals.suspended_tenants', 1)
            ->assertJsonPath('totals.doctors', 1)
            ->assertJsonPath('totals.patients', 1)
            ->assertJsonPath('totals.appointments', 1);
    }

    public function test_clinic_roles_cannot_access_central_endpoints(): void
    {
        $tenant = Tenant::factory()->create();

        $users = [
            User::factory()->admin()->forTenant($tenant)->create(),
            User::factory()->doctor()->forTenant($tenant)->create(),
            User::factory()->patient()->forTenant($tenant)->create(),
        ];

        foreach ($users as $user) {
            $token = $user->createToken('api')->plainTextToken;

            $this->withToken($token)
                ->getJson('/api/v1/central/tenants')
                ->assertStatus(403);
        }
    }
}
