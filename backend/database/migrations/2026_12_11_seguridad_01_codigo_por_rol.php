<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table sys_settings drop constraint if exists sys_settings_section_check;
            alter table sys_settings add constraint sys_settings_section_check check (section in ('general', 'currency', 'policies', 'operations', 'channels', 'notifications', 'travel_docs', 'ecommerce', 'own_reviews', 'rules', 'backups', 'security'));
            update iam_users u set mfa_required = false
             where u.mfa_required
               and exists (select 1 from model_has_roles m join roles r on r.id = m.role_id
                            where m.model_id = u.id and r.name in ('tenant_admin', 'manager', 'finance', 'accounting'));
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            delete from sys_settings where section = 'security';
            alter table sys_settings drop constraint if exists sys_settings_section_check;
            alter table sys_settings add constraint sys_settings_section_check check (section in ('general', 'currency', 'policies', 'operations', 'channels', 'notifications', 'travel_docs', 'ecommerce', 'own_reviews', 'rules', 'backups'));
            update iam_users u set mfa_required = true
             where exists (select 1 from model_has_roles m join roles r on r.id = m.role_id
                            where m.model_id = u.id and r.name in ('tenant_admin', 'manager', 'finance', 'accounting'));
            SQL);
    }
};
