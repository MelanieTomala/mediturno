<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
            $table->smallInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->smallInteger('slot_minutes');
            $table->timestampsTz();

            $table->index(['doctor_id', 'weekday'], 'schedules_doctor_weekday_index');
        });

        DB::statement('ALTER TABLE schedules ADD CONSTRAINT schedules_weekday_check CHECK (weekday BETWEEN 0 AND 6)');
        DB::statement('ALTER TABLE schedules ADD CONSTRAINT schedules_time_range_check CHECK (start_time < end_time)');
        DB::statement('ALTER TABLE schedules ADD CONSTRAINT schedules_slot_minutes_check CHECK (slot_minutes IN (15, 20, 30, 45, 60))');
    }

    public function down(): void
    {
        Schema::dropIfExists('schedules');
    }
};
