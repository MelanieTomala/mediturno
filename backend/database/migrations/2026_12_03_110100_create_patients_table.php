<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('document_number', 20)->unique();
            $table->date('birth_date')->nullable();
            $table->string('phone', 20)->nullable();
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE patients ADD CONSTRAINT patients_birth_date_check CHECK (birth_date IS NULL OR birth_date <= CURRENT_DATE)');
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
