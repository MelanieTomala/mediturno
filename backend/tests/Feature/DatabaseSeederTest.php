<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Tenancy\Services\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    protected bool $autoTenant = false;

    public function test_database_seeder_populates_expected_volumes_and_demo_accounts(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, Tenant::count());

        // Global super_admin & global patients (tenant_id IS NULL)
        $this->assertDatabaseHas('users', [
            'email' => 'superadmin@mediturno.test',
            'role' => Role::SuperAdmin->value,
            'tenant_id' => null,
        ]);

        $this->assertDatabaseHas('users', [
            'email' => 'patient@mediturno.test',
            'role' => Role::Patient->value,
            'tenant_id' => null,
        ]);

        $this->assertSame(51, Patient::count());
        $this->assertSame(0, Patient::whereNotNull('tenant_id')->count());

        /** @var Tenant $norte */
        $norte = Tenant::where('slug', 'clinica-norte')->firstOrFail();
        /** @var Tenant $sur */
        $sur = Tenant::where('slug', 'clinica-sur')->firstOrFail();

        /** @var User $demoPatientUser */
        $demoPatientUser = User::withoutTenantScope()
            ->where('email', 'patient@mediturno.test')
            ->with('patient')
            ->firstOrFail();

        // Demo patient has consolidated appointments across BOTH clinica-norte and clinica-sur.
        $demoPatientTenants = Appointment::withoutTenantScope()
            ->where('patient_id', $demoPatientUser->patient->id)
            ->pluck('tenant_id')
            ->unique()
            ->values()
            ->all();

        $this->assertContains($norte->id, $demoPatientTenants);
        $this->assertContains($sur->id, $demoPatientTenants);

        /** @var TenantContext $tenantContext */
        $tenantContext = app(TenantContext::class);

        $tenantContext->runFor($norte, function () use ($norte): void {
            $this->assertDatabaseHas('users', [
                'tenant_id' => $norte->id,
                'email' => 'admin@mediturno.test',
                'role' => Role::Admin->value,
            ]);
            $this->assertDatabaseHas('users', [
                'tenant_id' => $norte->id,
                'email' => 'doctor@mediturno.test',
                'role' => Role::Doctor->value,
            ]);

            $this->assertSame(10, Specialty::count());
            $this->assertSame(20, Doctor::count());
            $this->assertSame(100, Schedule::count());
            $this->assertSame(200, Appointment::count());

            $this->assertSame(90, Appointment::where('status', AppointmentStatus::Confirmed)->count());
            $this->assertSame(30, Appointment::where('status', AppointmentStatus::Cancelled)->count());
            $this->assertSame(60, Appointment::where('status', AppointmentStatus::Completed)->count());
            $this->assertSame(20, Appointment::where('status', AppointmentStatus::NoShow)->count());

            // Every doctor has at least one specialty assigned.
            $this->assertSame(0, Doctor::doesntHave('specialties')->count());
        });

        $tenantContext->runFor($sur, function () use ($sur): void {
            $this->assertDatabaseHas('users', [
                'tenant_id' => $sur->id,
                'email' => 'admin@clinicasur.test',
                'role' => Role::Admin->value,
            ]);
            $this->assertDatabaseHas('users', [
                'tenant_id' => $sur->id,
                'email' => 'doctor@clinicasur.test',
                'role' => Role::Doctor->value,
            ]);

            $this->assertSame(5, Specialty::count());
            $this->assertSame(5, Doctor::count());
            $this->assertSame(30, Appointment::count());
            $this->assertSame(0, Doctor::doesntHave('specialties')->count());
        });
    }
}
