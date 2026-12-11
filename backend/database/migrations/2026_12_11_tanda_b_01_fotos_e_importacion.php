<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table catalog_product_media add column if not exists wizard_pending_at timestamptz;
            create index if not exists ix_catalog_product_media_wizard_pending on catalog_product_media (wizard_pending_at) where wizard_pending_at is not null;
            alter table catalog_import_jobs add column if not exists source_name varchar(255);
            SQL);

        $this->sections(fn (array $sections): array => array_values(array_unique([...$sections, 'catalog'])));
    }

    public function down(): void
    {
        DB::table('sys_settings')->where('section', 'catalog')->delete();
        $this->sections(fn (array $sections): array => array_values(array_diff($sections, ['catalog'])));

        DB::unprepared(<<<'SQL'
            drop index if exists ix_catalog_product_media_wizard_pending;
            alter table catalog_product_media drop column if exists wizard_pending_at;
            alter table catalog_import_jobs drop column if exists source_name;
            SQL);
    }

    private function sections(callable $change): void
    {
        $definition = (string) (DB::selectOne("select pg_get_constraintdef(oid) as definition from pg_constraint where conname = 'sys_settings_section_check'")->definition ?? '');
        preg_match_all("/'([a-z_]+)'/", $definition, $found);
        $list = implode(', ', array_map(fn (string $section): string => "'{$section}'", $change($found[1])));

        DB::unprepared("alter table sys_settings drop constraint if exists sys_settings_section_check; alter table sys_settings add constraint sys_settings_section_check check (section in ({$list}));");
    }
};
