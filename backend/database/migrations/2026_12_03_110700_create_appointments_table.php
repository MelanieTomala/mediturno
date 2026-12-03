<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained('doctors')->restrictOnDelete();
            $table->foreignId('specialty_id')->constrained('specialties')->restrictOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('status', 12)->default('confirmed');
            $table->text('reason')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->timestampTz('previous_starts_at')->nullable();
            $table->smallInteger('reschedule_count')->default(0);
            $table->timestampsTz();

            $table->index(['doctor_id', 'starts_at'], 'appointments_doctor_starts_index');
            $table->index(['patient_id', 'starts_at'], 'appointments_patient_starts_index');
            $table->index('status', 'appointments_status_index');
        });

        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_status_check CHECK (status IN ('confirmed', 'cancelled', 'completed', 'no_show'))");
        DB::statement('ALTER TABLE appointments ADD CONSTRAINT appointments_range_check CHECK (starts_at < ends_at)');
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_cancellation_coherence_check CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))");
        DB::statement('ALTER TABLE appointments ADD CONSTRAINT appointments_reschedule_count_check CHECK (reschedule_count >= 0)');
        DB::statement("CREATE UNIQUE INDEX appointments_doctor_slot_unique ON appointments (doctor_id, starts_at) WHERE status = 'confirmed'");
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
