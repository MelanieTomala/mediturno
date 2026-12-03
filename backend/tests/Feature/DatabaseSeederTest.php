<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_populates_expected_volumes_and_demo_accounts(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', [
            'email' => 'admin@mediturno.test',
            'role' => Role::Admin->value,
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'doctor@mediturno.test',
            'role' => Role::Doctor->value,
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'patient@mediturno.test',
            'role' => Role::Patient->value,
        ]);

        $this->assertSame(10, Specialty::count());
        $this->assertSame(20, Doctor::count());
        $this->assertSame(50, Patient::count());
        $this->assertSame(100, Schedule::count());
        $this->assertSame(200, Appointment::count());

        $this->assertSame(90, Appointment::where('status', AppointmentStatus::Confirmed)->count());
        $this->assertSame(30, Appointment::where('status', AppointmentStatus::Cancelled)->count());
        $this->assertSame(60, Appointment::where('status', AppointmentStatus::Completed)->count());
        $this->assertSame(20, Appointment::where('status', AppointmentStatus::NoShow)->count());

        // Every doctor has at least one specialty assigned.
        $this->assertSame(0, Doctor::doesntHave('specialties')->count());
    }
}
