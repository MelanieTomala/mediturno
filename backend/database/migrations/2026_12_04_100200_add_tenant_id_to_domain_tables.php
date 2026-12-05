<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $domainTables = [
        'patients',
        'doctors',
        'specialties',
        'doctor_specialty',
        'schedules',
        'blocked_slots',
        'appointments',
        'notifications',
    ];

    public function up(): void
    {
        $allTables = ['users', ...$this->domainTables];

        foreach ($allTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('tenant_id')->nullable();
            });
        }

        // Idempotent backfill: only create the default tenant when existing rows are present,
        // keeping fresh test databases (RefreshDatabase) clean with zero tenants.
        $hasExistingData = false;
        foreach ($allTables as $tableName) {
            if (DB::table($tableName)->exists()) {
                $hasExistingData = true;
                break;
            }
        }

        if ($hasExistingData) {
            $defaultTenantId = DB::table('tenants')
                ->whereRaw('lower(slug) = ?', ['default'])
                ->value('id');

            if ($defaultTenantId === null) {
                $now = now();
                $defaultTenantId = DB::table('tenants')->insertGetId([
                    'name' => 'Clínica MediTurno',
                    'slug' => 'default',
                    'status' => 'active',
                    'timezone' => 'America/Guayaquil',
                    'settings' => '{}',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('users')
                ->whereNull('tenant_id')
                ->where('role', '<>', 'super_admin')
                ->update(['tenant_id' => $defaultTenantId]);

            foreach ($this->domainTables as $tableName) {
                DB::table($tableName)
                    ->whereNull('tenant_id')
                    ->update(['tenant_id' => $defaultTenantId]);
            }
        }

        // Widen users.role to accommodate 'super_admin' (11 chars) and update CHECK constraints.
        DB::statement('ALTER TABLE users ALTER COLUMN role TYPE VARCHAR(20)');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('super_admin', 'admin', 'doctor', 'patient'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_tenant_role_coherence_check CHECK ((role = 'super_admin' AND tenant_id IS NULL) OR (role <> 'super_admin' AND tenant_id IS NOT NULL))");

        foreach ($this->domainTables as $tableName) {
            DB::statement("ALTER TABLE {$tableName} ALTER COLUMN tenant_id SET NOT NULL");
        }

        foreach ($allTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->foreign('tenant_id', "{$tableName}_tenant_id_foreign")
                    ->references('id')
                    ->on('tenants')
                    ->cascadeOnDelete();

                $table->index('tenant_id', "{$tableName}_tenant_id_index");
            });
        }

        // Replace global unique indexes/constraints with tenant-scoped equivalents.
        DB::statement('DROP INDEX IF EXISTS users_email_lower_unique');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_email_unique');
        DB::statement('DROP INDEX IF EXISTS users_email_unique');
        DB::statement('CREATE UNIQUE INDEX users_tenant_email_lower_unique ON users (tenant_id, lower(email)) WHERE tenant_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX users_central_email_lower_unique ON users (lower(email)) WHERE tenant_id IS NULL');

        DB::statement('DROP INDEX IF EXISTS specialties_name_lower_unique');
        DB::statement('CREATE UNIQUE INDEX specialties_tenant_name_lower_unique ON specialties (tenant_id, lower(name))');

        DB::statement('ALTER TABLE patients DROP CONSTRAINT IF EXISTS patients_document_number_unique');
        DB::statement('DROP INDEX IF EXISTS patients_document_number_unique');
        DB::statement('CREATE UNIQUE INDEX patients_tenant_document_unique ON patients (tenant_id, document_number)');

        DB::statement('ALTER TABLE doctors DROP CONSTRAINT IF EXISTS doctors_license_number_unique');
        DB::statement('DROP INDEX IF EXISTS doctors_license_number_unique');
        DB::statement('CREATE UNIQUE INDEX doctors_tenant_license_unique ON doctors (tenant_id, license_number)');

        DB::statement('DROP INDEX IF EXISTS appointments_doctor_slot_unique');
        DB::statement("CREATE UNIQUE INDEX appointments_tenant_doctor_slot_unique ON appointments (tenant_id, doctor_id, starts_at) WHERE status = 'confirmed'");
    }

    public function down(): void
    {
        $allTables = ['users', ...$this->domainTables];

        // Restore global unique indexes/constraints.
        DB::statement('DROP INDEX IF EXISTS appointments_tenant_doctor_slot_unique');
        DB::statement("CREATE UNIQUE INDEX appointments_doctor_slot_unique ON appointments (doctor_id, starts_at) WHERE status = 'confirmed'");

        DB::statement('DROP INDEX IF EXISTS doctors_tenant_license_unique');
        DB::statement('ALTER TABLE doctors ADD CONSTRAINT doctors_license_number_unique UNIQUE (license_number)');

        DB::statement('DROP INDEX IF EXISTS patients_tenant_document_unique');
        DB::statement('ALTER TABLE patients ADD CONSTRAINT patients_document_number_unique UNIQUE (document_number)');

        DB::statement('DROP INDEX IF EXISTS specialties_tenant_name_lower_unique');
        DB::statement('CREATE UNIQUE INDEX specialties_name_lower_unique ON specialties (lower(name))');

        DB::statement('DROP INDEX IF EXISTS users_tenant_email_lower_unique');
        DB::statement('DROP INDEX IF EXISTS users_central_email_lower_unique');
        DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (lower(email))');

        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_tenant_role_coherence_check');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin', 'doctor', 'patient'))");
        DB::statement('ALTER TABLE users ALTER COLUMN role TYPE VARCHAR(10)');

        foreach ($allTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropForeign("{$tableName}_tenant_id_foreign");
                $table->dropIndex("{$tableName}_tenant_id_index");
                $table->dropColumn('tenant_id');
            });
        }
    }
};
