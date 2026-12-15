<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const KINDS = ['lead_source', 'lead_channel', 'lead_interest'];

    private const COLUMNS = ['channel_code', 'source_code', 'interest_code'];

    private const SECTION = 'crm_leads';

    public function up(): void
    {
        foreach (self::COLUMNS as $column) {
            DB::statement("alter table crm_leads alter column {$column} set default 'sin_clasificar'");
            DB::statement("comment on column crm_leads.{$column} is '[Fase 2 C, incidencia 26] Código del catálogo; sin_clasificar cuando se registró sin elegirlo.'");
        }

        foreach (self::KINDS as $kind) {
            DB::statement(
                "insert into crm_catalog_items (tenant_id, kind, code, label, requires_detail, sort_order, is_active)
                 select t.id, ?, 'sin_clasificar', 'Sin clasificar', false, 0, true from tenants t
                 where not exists (select 1 from crm_catalog_items c where c.tenant_id = t.id and c.kind = ? and c.code = 'sin_clasificar')",
                [$kind, $kind],
            );
        }

        DB::statement("alter table crm_activities add column if not exists kind varchar(12) not null default 'programada'");
        DB::statement('alter table crm_activities drop constraint if exists ck_crm_activities_kind');
        DB::statement("alter table crm_activities add constraint ck_crm_activities_kind check (kind in ('programada', 'registrada') and (kind = 'programada' or (status = 'completada' and result is not null)))");
        DB::statement("comment on column crm_activities.kind is '[Fase 2 C, incidencia 27] programada: tiene vencimiento; registrada: ya ocurrió, due_at es el momento en que ocurrió y nace completada.'");

        DB::statement('create index if not exists ix_crm_leads_sin_primer_contacto on crm_leads (tenant_id, created_at) where first_contact_at is null and deleted_at is null');
        $this->sections(fn (array $sections): array => array_values(array_unique([...$sections, self::SECTION])));
    }

    public function down(): void
    {
        DB::table('sys_settings')->where('section', self::SECTION)->delete();
        $this->sections(fn (array $sections): array => array_values(array_diff($sections, [self::SECTION])));
        DB::statement('drop index if exists ix_crm_leads_sin_primer_contacto');
        DB::statement('alter table crm_activities drop constraint if exists ck_crm_activities_kind');
        DB::statement('alter table crm_activities drop column if exists kind');

        foreach (self::COLUMNS as $column) {
            DB::statement("alter table crm_leads alter column {$column} drop default");
        }

        DB::statement("delete from crm_catalog_items c where c.code = 'sin_clasificar' and c.kind in ('lead_source', 'lead_channel', 'lead_interest') and not exists (select 1 from crm_leads l where l.tenant_id = c.tenant_id and 'sin_clasificar' in (l.channel_code, l.source_code, l.interest_code))");
    }

    private function sections(callable $change): void
    {
        $definition = (string) (DB::selectOne("select pg_get_constraintdef(oid) as definition from pg_constraint where conname = 'sys_settings_section_check'")->definition ?? '');
        preg_match_all("/'([a-z_]+)'/", $definition, $found);
        $list = implode(', ', array_map(fn (string $section): string => "'{$section}'", $change($found[1])));

        DB::unprepared("alter table sys_settings drop constraint if exists sys_settings_section_check; alter table sys_settings add constraint sys_settings_section_check check (section in ({$list}));");
    }
};
