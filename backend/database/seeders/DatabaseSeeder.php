<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Notification;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\Specialty;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with realistic academic demo data.
     *
     * Demo accounts (password: "password"):
     * - Admin:   admin@mediturno.test
     * - Doctor:  doctor@mediturno.test
     * - Patient: patient@mediturno.test
     */
    public function run(): void
    {
        // 1. Admin
        User::factory()->admin()->create([
            'name' => 'Administrador MediTurno',
            'email' => 'admin@mediturno.test',
        ]);

        // 2. Specialties (10)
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

        $specialties = collect($specialtyCatalog)->map(
            fn (array $item) => Specialty::create($item)
        );

        // 3. Doctors (20) with specialties, weekly schedules and sample blocked slots
        $demoDoctorUser = User::factory()->doctor()->create([
            'name' => 'Dr. Luis Mena',
            'email' => 'doctor@mediturno.test',
        ]);

        $doctors = collect([
            Doctor::factory()->for($demoDoctorUser)->create([
                'license_number' => 'MSP-100001',
                'bio' => 'Especialista en Medicina General y Cardiología con 12 años de experiencia.',
            ]),
        ])->merge(Doctor::factory()->count(19)->create());

        $doctors->each(function (Doctor $doctor, int $index) use ($specialties): void {
            $assigned = $index === 0
                ? $specialties->take(2)
                : $specialties->random(rand(1, 2));

            $doctor->specialties()->sync($assigned->pluck('id')->all());

            // Monday (1) to Friday (5), 08:00-12:00 with 30-min slots
            for ($weekday = 1; $weekday <= 5; $weekday++) {
                Schedule::create([
                    'doctor_id' => $doctor->id,
                    'weekday' => $weekday,
                    'start_time' => '08:00:00',
                    'end_time' => '12:00:00',
                    'slot_minutes' => 30,
                ]);
            }

            if ($index < 5) {
                $blockStart = $this->nextWeekday(now()->addDays(15 + $index))->setTime(10, 0);
                BlockedSlot::create([
                    'doctor_id' => $doctor->id,
                    'starts_at' => $blockStart,
                    'ends_at' => $blockStart->copy()->addHours(2),
                    'reason' => 'Congreso médico',
                ]);
            }
        });

        // 4. Patients (50)
        $demoPatientUser = User::factory()->patient()->create([
            'name' => 'Ana Torres',
            'email' => 'patient@mediturno.test',
        ]);

        $patients = collect([
            Patient::factory()->for($demoPatientUser)->create([
                'document_number' => '0912345678',
            ]),
        ])->merge(Patient::factory()->count(49)->create());

        // 5. Appointments (200 across all statuses without violating unique partial index)
        $doctors = Doctor::with('specialties')->get();
        $usedConfirmedSlots = [];

        $distribution = [
            AppointmentStatus::Confirmed->value => 90,
            AppointmentStatus::Cancelled->value => 30,
            AppointmentStatus::Completed->value => 60,
            AppointmentStatus::NoShow->value => 20,
        ];

        $demoNotificationsCreated = 0;

        foreach ($distribution as $statusValue => $count) {
            $status = AppointmentStatus::from($statusValue);

            for ($i = 0; $i < $count; $i++) {
                /** @var Doctor $doctor */
                $doctor = $i === 0 ? $doctors->first() : $doctors->random();
                /** @var Patient $patient */
                $patient = $i === 0 ? $patients->first() : $patients->random();
                /** @var Specialty $specialty */
                $specialty = $doctor->specialties->random();

                $start = $this->pickSlot($doctor->id, $status, $usedConfirmedSlots);
                $end = $start->copy()->addMinutes(30);

                $isCancelled = $status === AppointmentStatus::Cancelled;

                $appointment = Appointment::create([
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

                if ($demoNotificationsCreated < 10) {
                    Notification::create([
                        'user_id' => $patient->user_id,
                        'type' => "appointment.{$status->value}",
                        'data' => [
                            'appointment_id' => $appointment->id,
                            'doctor_id' => $doctor->id,
                            'starts_at' => $start->toIso8601String(),
                        ],
                        'read_at' => $demoNotificationsCreated < 4 ? now() : null,
                    ]);
                    $demoNotificationsCreated++;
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
