<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Enums\TenantStatus;
use App\Models\Appointment;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Notification;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Tenancy\Services\TenantContext;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with unified marketplace multi-tenant demo data.
     *
     * Central account (password: "password"):
     * - Super Admin: superadmin@mediturno.test
     *
     * Global patient account (password: "password"):
     * - Patient: patient@mediturno.test (appointments across both Clínica Norte & Clínica Sur)
     *
     * Clinic 1 — clinica-norte (password: "password"):
     * - Admin:  admin@mediturno.test
     * - Doctor: doctor@mediturno.test
     *
     * Clinic 2 — clinica-sur (password: "password"):
     * - Admin:  admin@clinicasur.test
     * - Doctor: doctor@clinicasur.test
     */
    public function run(): void
    {
        // 1. Central platform super administrator (tenant_id = null)
        User::factory()->superAdmin()->create([
            'name' => 'Super Admin MediTurno',
            'email' => 'superadmin@mediturno.test',
        ]);

        // 2. Global marketplace patients (tenant_id = null)
        $demoPatientUser = User::factory()->patient()->create([
            'name' => 'Ana Torres',
            'email' => 'patient@mediturno.test',
        ]);

        $demoPatient = Patient::factory()->for($demoPatientUser)->create([
            'document_number' => '0912345678',
        ]);

        /** @var Collection<int, Patient> $globalPatients */
        $globalPatients = collect([$demoPatient])
            ->merge(Patient::factory()->count(50)->create());

        // 3. Clinics (Tenants)
        $norte = Tenant::create([
            'name' => 'Clínica MediTurno Norte',
            'slug' => 'clinica-norte',
            'status' => TenantStatus::Active,
            'timezone' => 'America/Guayaquil',
            'settings' => [
                'cancellation_min_hours' => 2,
                'booking_max_days_ahead' => 60,
                'allow_patient_overlap' => false,
                'slot_minutes' => [15, 20, 30, 45, 60],
                'branding' => [
                    'primary_color' => '#696cff',
                    'logo_url' => null,
                ],
            ],
        ]);

        $sur = Tenant::create([
            'name' => 'Clínica MediTurno Sur',
            'slug' => 'clinica-sur',
            'status' => TenantStatus::Active,
            'timezone' => 'America/Guayaquil',
            'settings' => [
                'cancellation_min_hours' => 4,
                'booking_max_days_ahead' => 45,
                'allow_patient_overlap' => false,
                'slot_minutes' => [15, 20, 30, 45, 60],
                'branding' => [
                    'primary_color' => '#0f766e',
                    'logo_url' => null,
                ],
            ],
        ]);

        /** @var TenantContext $tenantContext */
        $tenantContext = app(TenantContext::class);

        $tenantContext->runFor($norte, function () use ($norte, $globalPatients): void {
            $this->seedClinic(
                tenant: $norte,
                adminEmail: 'admin@mediturno.test',
                adminName: 'Administrador Clínica Norte',
                doctorEmail: 'doctor@mediturno.test',
                doctorName: 'Dr. Luis Mena',
                doctorLicense: 'MSP-100001',
                specialtyCount: 10,
                doctorCount: 20,
                patients: $globalPatients,
                distribution: [
                    AppointmentStatus::Confirmed->value => 90,
                    AppointmentStatus::Cancelled->value => 30,
                    AppointmentStatus::Completed->value => 60,
                    AppointmentStatus::NoShow->value => 20,
                ],
                blockedSlotDoctors: 5,
                notificationLimit: 10,
                demoSlotOffsetDays: 2,
            );
        });

        $tenantContext->runFor($sur, function () use ($sur, $globalPatients): void {
            $this->seedClinic(
                tenant: $sur,
                adminEmail: 'admin@clinicasur.test',
                adminName: 'Administrador Clínica Sur',
                doctorEmail: 'doctor@clinicasur.test',
                doctorName: 'Dra. Sofía Paredes',
                doctorLicense: 'MSP-200001',
                specialtyCount: 5,
                doctorCount: 5,
                patients: $globalPatients,
                distribution: [
                    AppointmentStatus::Confirmed->value => 14,
                    AppointmentStatus::Cancelled->value => 4,
                    AppointmentStatus::Completed->value => 9,
                    AppointmentStatus::NoShow->value => 3,
                ],
                blockedSlotDoctors: 2,
                notificationLimit: 6,
                demoSlotOffsetDays: 5,
            );
        });
    }

    /**
     * @param  Collection<int, Patient>  $patients
     * @param  array<string, int>  $distribution
     */
    private function seedClinic(
        Tenant $tenant,
        string $adminEmail,
        string $adminName,
        string $doctorEmail,
        string $doctorName,
        string $doctorLicense,
        int $specialtyCount,
        int $doctorCount,
        Collection $patients,
        array $distribution,
        int $blockedSlotDoctors,
        int $notificationLimit,
        int $demoSlotOffsetDays,
    ): void {
        // 1. Clinic admin
        User::factory()->admin()->forTenant($tenant)->create([
            'name' => $adminName,
            'email' => $adminEmail,
        ]);

        // 2. Specialties
        $specialtyCatalog = [
            ['name' => 'Medicina General', 'description' => 'Atención primaria y prevención integral.'],
            ['name' => 'Cardiología', 'description' => 'Diagnóstico y control del sistema cardiovascular.'],
            ['name' => 'Pediatría', 'description' => 'Atención médica para niños y adolescentes.'],
            ['name' => 'Dermatología', 'description' => 'Cuidado de la piel, cabello y uñas.'],
            ['name' => 'Ginecología', 'description' => 'Salud integral de la mujer.'],
            ['name' => 'Traumatología', 'description' => 'Lesiones musculoesqueléticas y articulaciones.'],
            ['name' => 'Oftalmología', 'description' => 'Salud visual y enfermedades oculares.'],
            ['name' => 'Neurología', 'description' => 'Trastornos del sistema nervioso.'],
            ['name' => 'Odontología', 'description' => 'Salud bucal y preventiva.'],
            ['name' => 'Psicología', 'description' => 'Acompañamiento emocional y salud mental.'],
        ];

        $specialties = collect(array_slice($specialtyCatalog, 0, $specialtyCount))->map(
            fn (array $item) => Specialty::create([
                'tenant_id' => $tenant->id,
                ...$item,
            ])
        );

        // 3. Doctors with specialties, weekly schedules, and sample blocked slots
        $demoDoctorUser = User::factory()->doctor()->forTenant($tenant)->create([
            'name' => $doctorName,
            'email' => $doctorEmail,
        ]);

        $doctors = collect([
            Doctor::factory()->forTenant($tenant)->for($demoDoctorUser)->create([
                'license_number' => $doctorLicense,
                'bio' => 'Especialista en Medicina General y Cardiología con 12 años de experiencia.',
            ]),
        ])->merge(Doctor::factory()->forTenant($tenant)->count(max(0, $doctorCount - 1))->create());

        $doctors->each(function (Doctor $doctor, int $index) use ($tenant, $specialties, $blockedSlotDoctors): void {
            $assigned = $index === 0
                ? $specialties->take(2)
                : $specialties->random(rand(1, min(2, $specialties->count())));

            $doctor->syncSpecialties($assigned->pluck('id')->all());

            // Monday (1) to Friday (5), 08:00-12:00 with 30-min slots
            for ($weekday = 1; $weekday <= 5; $weekday++) {
                Schedule::create([
                    'tenant_id' => $tenant->id,
                    'doctor_id' => $doctor->id,
                    'weekday' => $weekday,
                    'start_time' => '08:00:00',
                    'end_time' => '12:00:00',
                    'slot_minutes' => 30,
                ]);
            }

            if ($index < $blockedSlotDoctors) {
                $blockStart = $this->nextWeekday(now()->addDays(15 + $index))->setTime(10, 0);
                BlockedSlot::create([
                    'tenant_id' => $tenant->id,
                    'doctor_id' => $doctor->id,
                    'starts_at' => $blockStart,
                    'ends_at' => $blockStart->copy()->addHours(2),
                    'reason' => 'Congreso médico',
                ]);
            }
        });

        // 4. Appointments across all statuses using global patients
        $doctors = Doctor::with('specialties')->get();
        $usedConfirmedSlots = [];
        $notificationsCreated = 0;

        foreach ($distribution as $statusValue => $count) {
            $status = AppointmentStatus::from($statusValue);

            for ($i = 0; $i < $count; $i++) {
                /** @var Doctor $doctor */
                $doctor = $i === 0 ? $doctors->first() : $doctors->random();
                /** @var Patient $patient */
                $patient = $i === 0 ? $patients->first() : $patients->random();
                /** @var Specialty $specialty */
                $specialty = $doctor->specialties->random();

                // Place confirmed appointments on deterministic days for the demo patient & doctor
                // so the demo patient immediately has a consolidated non-overlapping multi-clinic history.
                if ($status === AppointmentStatus::Confirmed && $i === 0) {
                    $demoSlot = $this->nextWeekday(now()->addDays($demoSlotOffsetDays))->setTime(9, 0, 0);
                    $key = $doctor->id.'|'.$demoSlot->toIso8601String();
                    $start = isset($usedConfirmedSlots[$key])
                        ? $this->pickSlot($doctor->id, $status, $usedConfirmedSlots)
                        : $demoSlot;
                    $usedConfirmedSlots[$doctor->id.'|'.$start->toIso8601String()] = true;
                } elseif ($status === AppointmentStatus::Confirmed && $i === 1) {
                    $todaySlot = now()->setTime(10, 0, 0);
                    $key = $doctor->id.'|'.$todaySlot->toIso8601String();
                    $start = isset($usedConfirmedSlots[$key])
                        ? $this->pickSlot($doctor->id, $status, $usedConfirmedSlots)
                        : $todaySlot;
                    $usedConfirmedSlots[$doctor->id.'|'.$start->toIso8601String()] = true;
                } else {
                    $start = $this->pickSlot($doctor->id, $status, $usedConfirmedSlots);
                }

                $end = $start->copy()->addMinutes(30);
                $isCancelled = $status === AppointmentStatus::Cancelled;

                $appointment = Appointment::create([
                    'tenant_id' => $tenant->id,
                    'patient_id' => $patient->id,
                    'doctor_id' => $doctor->id,
                    'specialty_id' => $specialty->id,
                    'starts_at' => $start,
                    'ends_at' => $end,
                    'status' => $status,
                    'reason' => 'Consulta de control',
                    'cancelled_at' => $isCancelled ? now()->subHours(rand(1, 24)) : null,
                    'cancelled_by' => $isCancelled ? $patient->user_id : null,
                    'cancellation_reason' => $isCancelled ? 'Imprevisto personal' : null,
                    'previous_starts_at' => null,
                    'reschedule_count' => 0,
                ]);

                if ($notificationsCreated < $notificationLimit) {
                    Notification::create([
                        'tenant_id' => $tenant->id,
                        'user_id' => $patient->user_id,
                        'type' => "appointment.{$status->value}",
                        'data' => [
                            'appointment_id' => $appointment->id,
                            'doctor_id' => $doctor->id,
                            'starts_at' => $start->toIso8601String(),
                        ],
                        'read_at' => $notificationsCreated < (int) floor($notificationLimit / 2) ? now() : null,
                    ]);
                    $notificationsCreated++;
                }
            }
        }
    }

    /**
     * Picks a valid Monday-Friday 08:00-11:30 slot and tracks confirmed slots per doctor.
     *
     * @param  array<string, true>  $usedConfirmedSlots
     */
    private function pickSlot(int $doctorId, AppointmentStatus $status, array &$usedConfirmedSlots): Carbon
    {
        $isFuture = in_array($status, [AppointmentStatus::Confirmed, AppointmentStatus::Cancelled], true);

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $dayOffset = $isFuture ? rand(1, 14) : -rand(1, 30);
            $date = $this->nextWeekday(now()->addDays($dayOffset));
            $hour = rand(8, 11);
            $minute = rand(0, 1) * 30;
            $slot = $date->copy()->setTime($hour, $minute, 0);

            $key = $doctorId.'|'.$slot->toIso8601String();
            if ($status === AppointmentStatus::Confirmed && isset($usedConfirmedSlots[$key])) {
                continue;
            }

            if ($status === AppointmentStatus::Confirmed) {
                $usedConfirmedSlots[$key] = true;
            }

            return $slot;
        }

        // Deterministic fallback if random attempts collide
        $fallback = $this->nextWeekday(now()->addDays(25 + count($usedConfirmedSlots)))->setTime(8, 0, 0);
        if ($status === AppointmentStatus::Confirmed) {
            $usedConfirmedSlots[$doctorId.'|'.$fallback->toIso8601String()] = true;
        }

        return $fallback;
    }

    private function nextWeekday(Carbon $date): Carbon
    {
        $copy = $date->copy();
        while ($copy->isWeekend()) {
            $copy->addDay();
        }

        return $copy;
    }
}
