<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QueryBudgetTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Guayaquil';

    public function test_critical_listings_stay_within_constant_query_budget_without_n_plus_one(): void
    {
        $now = CarbonImmutable::parse('2026-12-07 08:00:00', self::TZ);
        $this->travelTo($now);

        $admin = User::factory()->admin()->create();
        $specialties = Specialty::factory()->count(3)->create();
        $doctors = Doctor::factory()->count(10)->create();
        $patients = Patient::factory()->count(10)->create();

        foreach ($doctors as $index => $doctor) {
            $specialty = $specialties[$index % $specialties->count()];
            $doctor->syncSpecialties([$specialty->id]);

            Schedule::create([
                'doctor_id' => $doctor->id,
                'weekday' => $now->dayOfWeek,
                'start_time' => '08:00:00',
                'end_time' => '12:00:00',
                'slot_minutes' => 30,
            ]);

            Appointment::create([
                'patient_id' => $patients[$index]->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $specialty->id,
                'starts_at' => $now->setTime(9, 0),
                'ends_at' => $now->setTime(9, 30),
                'status' => AppointmentStatus::Confirmed,
            ]);
        }

        // 1. GET /doctors (10 doctors with users, specialties & tenant)
        $doctorQueries = $this->countQueries(fn () => $this->getJson('/api/v1/doctors')->assertOk());
        $this->assertLessThanOrEqual(7, $doctorQueries, "GET /doctors executed {$doctorQueries} queries");

        // 2. GET /appointments (10 appointments across 10 doctors, 10 patients & tenant eager-load)
        $appointmentQueries = $this->countQueries(
            fn () => $this->actingAs($admin, 'sanctum')->getJson('/api/v1/appointments')->assertOk()
        );
        $this->assertLessThanOrEqual(11, $appointmentQueries, "GET /appointments executed {$appointmentQueries} queries");

        // 3. GET /admin/dashboard (aggregate counts only)
        $dashboardQueries = $this->countQueries(
            fn () => $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/dashboard')->assertOk()
        );
        $this->assertLessThanOrEqual(9, $dashboardQueries, "GET /admin/dashboard executed {$dashboardQueries} queries");

        // 4. GET /admin/occupancy (10 doctors, 1 aggregate appointment query + eager loads)
        $occupancyQueries = $this->countQueries(
            fn () => $this->actingAs($admin, 'sanctum')
                ->getJson('/api/v1/admin/occupancy?from=2026-12-07&to=2026-12-07')
                ->assertOk()
                ->assertJsonCount(10, 'data')
        );
        $this->assertLessThanOrEqual(9, $occupancyQueries, "GET /admin/occupancy executed {$occupancyQueries} queries");
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $callback();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }
}
