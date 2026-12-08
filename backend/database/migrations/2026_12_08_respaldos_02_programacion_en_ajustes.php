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
            alter table sys_settings add constraint sys_settings_section_check check (section in ('general', 'currency', 'policies', 'operations', 'channels', 'notifications', 'travel_docs', 'ecommerce', 'own_reviews', 'rules', 'backups'));
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            delete from sys_settings where section = 'backups';
            alter table sys_settings drop constraint if exists sys_settings_section_check;
            alter table sys_settings add constraint sys_settings_section_check check (section in ('general', 'currency', 'policies', 'operations', 'channels', 'notifications', 'travel_docs', 'ecommerce', 'own_reviews', 'rules'));
            SQL);
    }
};
