<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 63);
            $table->string('status', 20)->default('active');
            $table->string('timezone', 64)->default('America/Guayaquil');
            $table->jsonb('settings')->default(DB::raw("'{}'::jsonb"));
            $table->timestampsTz();

            $table->index('status', 'tenants_status_index');
        });

        DB::statement('CREATE UNIQUE INDEX tenants_slug_lower_unique ON tenants (lower(slug))');
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_status_check CHECK (status IN ('active', 'suspended'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
