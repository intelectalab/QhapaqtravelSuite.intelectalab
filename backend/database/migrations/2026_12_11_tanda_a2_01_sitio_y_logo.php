<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SECTIONS = ['site_defaults', 'site_logo'];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table site_design_images drop constraint if exists site_design_images_mime_check;
            alter table site_design_images add constraint site_design_images_mime_check check (mime in ('image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'));
            create index if not exists ix_site_design_images_deleted on site_design_images (deleted_at) where deleted_at is not null;
            SQL);

        $this->sections(fn (array $sections): array => array_values(array_unique([...$sections, ...self::SECTIONS])));
    }

    public function down(): void
    {
        DB::table('sys_settings')->whereIn('section', self::SECTIONS)->delete();
        $this->sections(fn (array $sections): array => array_values(array_diff($sections, self::SECTIONS)));

        DB::unprepared(<<<'SQL'
            drop index if exists ix_site_design_images_deleted;
            delete from site_design_images where mime = 'image/svg+xml';
            alter table site_design_images drop constraint if exists site_design_images_mime_check;
            alter table site_design_images add constraint site_design_images_mime_check check (mime in ('image/jpeg', 'image/png', 'image/webp'));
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
