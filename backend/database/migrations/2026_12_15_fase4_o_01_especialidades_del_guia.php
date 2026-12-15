<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists ops_guide_specialties (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                name varchar(60) not null,
                description varchar(200),
                created_by uuid,
                updated_by uuid,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                deleted_at timestamptz,
                constraint pk_ops_guide_specialties primary key (id),
                constraint uq_tid_ops_guide_specialties_id unique (tenant_id, id),
                constraint fk_ops_guide_specialties_tenant_id foreign key (tenant_id) references tenants (id)
            );
            create unique index if not exists uq_ops_guide_specialties_name on ops_guide_specialties (tenant_id, lower(name)) where deleted_at is null;
            select app_enable_tenant_rls('ops_guide_specialties', 'strict');
            drop trigger if exists trg_ops_guide_specialties_updated_at on ops_guide_specialties;
            create trigger trg_ops_guide_specialties_updated_at before update on ops_guide_specialties for each row execute function app_set_updated_at();
            comment on table ops_guide_specialties is '[Incidencia 23, fase 4 O] Catálogo de especialidades de guía que define cada agencia (trekking, alta montaña, aviturismo…). No hay lista fija en el código.';

            alter table ops_guides add column if not exists specialties uuid[] not null default '{}'::uuid[];
            create index if not exists ix_ops_guides_specialties on ops_guides using gin (specialties);
            comment on column ops_guides.specialties is '[Incidencia 23, fase 4 O] Especialidades del guía (ids de ops_guide_specialties). Un guía puede tener varias.';

            alter table catalog_services add column if not exists guide_specialties uuid[] not null default '{}'::uuid[];
            comment on column catalog_services.guide_specialties is '[Incidencia 23, fase 4 O] Especialidades que pide el servicio al guía. El despacho ordena a los candidatos por coincidencia y avisa, nunca bloquea.';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table catalog_services drop column if exists guide_specialties;
            drop index if exists ix_ops_guides_specialties;
            alter table ops_guides drop column if exists specialties;
            drop table if exists ops_guide_specialties;
        SQL);
    }
};
