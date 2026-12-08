<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Users: allow global patient accounts (tenant_id IS NULL) and enforce global unique emails.
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_tenant_role_coherence_check');

        // Deduplicate any cross-tenant email collisions before creating the global unique index.
        DB::statement(<<<'SQL'
            UPDATE users u
            SET email = split_part(u.email, '@', 1) || '+' || u.id || '@' || split_part(u.email, '@', 2)
            FROM (
                SELECT id, ROW_NUMBER() OVER (PARTITION BY lower(email) ORDER BY id) AS rn
                FROM users
            ) dup
            WHERE u.id = dup.id AND dup.rn > 1
        SQL);

        DB::statement("UPDATE users SET tenant_id = NULL WHERE role = 'patient'");

        DB::statement(<<<'SQL'
            ALTER TABLE users
            ADD CONSTRAINT users_tenant_role_coherence_check
            CHECK (
                (role IN ('super_admin', 'patient') AND tenant_id IS NULL)
                OR (role IN ('admin', 'doctor') AND tenant_id IS NOT NULL)
            )
        SQL);

        DB::statement('DROP INDEX IF EXISTS users_tenant_email_lower_unique');
        DB::statement('DROP INDEX IF EXISTS users_central_email_lower_unique');
        DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (lower(email))');

        // 2. Patients: make global (nullable tenant_id, global unique document_number, disable RLS).
        DB::statement('ALTER TABLE patients ALTER COLUMN tenant_id DROP NOT NULL');

        DB::statement(<<<'SQL'
            UPDATE patients p
            SET document_number = LEFT(p.document_number, 12) || '-' || p.id
            FROM (
                SELECT id, ROW_NUMBER() OVER (PARTITION BY document_number ORDER BY id) AS rn
                FROM patients
            ) dup
            WHERE p.id = dup.id AND dup.rn > 1
        SQL);

        DB::statement('UPDATE patients SET tenant_id = NULL');

        DB::statement('DROP INDEX IF EXISTS patients_tenant_document_unique');
        DB::statement('CREATE UNIQUE INDEX patients_document_number_unique ON patients (document_number)');

        DB::statement('DROP POLICY IF EXISTS tenant_isolation ON patients');
        DB::statement('ALTER TABLE patients DISABLE ROW LEVEL SECURITY');

        // 3. Notifications: allow nullable tenant_id and disable RLS so patients can read consolidated notifications.
        DB::statement('ALTER TABLE notifications ALTER COLUMN tenant_id DROP NOT NULL');
        DB::statement('DROP POLICY IF EXISTS tenant_isolation ON notifications');
        DB::statement('ALTER TABLE notifications DISABLE ROW LEVEL SECURITY');
    }

    public function down(): void
    {
        $condition = "current_setting('app.current_tenant_id', true) IS NULL "
            ."OR current_setting('app.current_tenant_id', true) = '' "
            ."OR tenant_id = current_setting('app.current_tenant_id', true)::bigint";

        // Restore RLS on notifications and patients.
        DB::statement('ALTER TABLE notifications ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON notifications FOR ALL USING ({$condition}) WITH CHECK ({$condition})");

        DB::statement('ALTER TABLE patients ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON patients FOR ALL USING ({$condition}) WITH CHECK ({$condition})");

        // Restore tenant-scoped unique index on patients.
        DB::statement('DROP INDEX IF EXISTS patients_document_number_unique');
        DB::statement('CREATE UNIQUE INDEX patients_tenant_document_unique ON patients (tenant_id, document_number)');

        // Restore tenant-scoped unique indexes and CHECK constraint on users.
        DB::statement('DROP INDEX IF EXISTS users_email_lower_unique');
        DB::statement('CREATE UNIQUE INDEX users_tenant_email_lower_unique ON users (tenant_id, lower(email)) WHERE tenant_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX users_central_email_lower_unique ON users (lower(email)) WHERE tenant_id IS NULL');

        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_tenant_role_coherence_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_tenant_role_coherence_check CHECK ((role = 'super_admin' AND tenant_id IS NULL) OR (role <> 'super_admin' AND tenant_id IS NOT NULL))");
    }
};
