<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $rlsTables = [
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
        $condition = "current_setting('app.current_tenant_id', true) IS NULL "
            ."OR current_setting('app.current_tenant_id', true) = '' "
            ."OR tenant_id = current_setting('app.current_tenant_id', true)::bigint";

        foreach ($this->rlsTables as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("CREATE POLICY tenant_isolation ON {$table} FOR ALL USING ({$condition}) WITH CHECK ({$condition})");
        }
    }

    public function down(): void
    {
        foreach ($this->rlsTables as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};
