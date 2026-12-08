<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists platform_backups (
                id uuid not null default app_uuid_v7(),
                kind varchar(24) not null check (kind in ('diaria', 'pitr_completa', 'pitr_diferencial', 'extraccion', 'prueba', 'previa_actualizacion')),
                status varchar(12) not null default 'procesando' check (status in ('procesando', 'ok', 'fallido')),
                started_at timestamptz not null default now(),
                finished_at timestamptz,
                size_bytes bigint check (size_bytes is null or size_bytes >= 0),
                checksum varchar(64),
                local_path varchar(500),
                remote_status varchar(12) not null default 'sin_destino' check (remote_status in ('sin_destino', 'pendiente', 'subido', 'fallido')),
                tenant_id uuid,
                details jsonb not null default '{}',
                error varchar(1000),
                requested_by uuid,
                expires_at timestamptz,
                created_at timestamptz not null default now(),
                constraint pk_platform_backups primary key (id),
                constraint ck_platform_backups_tenant check ((kind = 'extraccion') = (tenant_id is not null)),
                constraint ck_platform_backups_finished check (finished_at is null or finished_at >= started_at),
                constraint fk_platform_backups_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_platform_backups_requested_by foreign key (requested_by) references platform_users (id)
            );
            create index if not exists ix_platform_backups_kind_started_at on platform_backups (kind, started_at desc);
            create index if not exists ix_platform_backups_tenant_id on platform_backups (tenant_id) where tenant_id is not null;
            create index if not exists ix_platform_backups_requested_by on platform_backups (requested_by);
            alter table platform_backups disable row level security;
            revoke all on platform_backups from app_role;
            grant select, insert, update, delete on platform_backups to platform_role;
            comment on table platform_backups is '[Diseño 2026-12-08 §7.3 + GUIA §17] [Plataforma] Registro de copias de la plataforma: diaria (pg_dump + archivos), PITR completa o diferencial, extracción de una agencia, prueba de restauración y copia previa a una actualización. remote_status dice si la copia salió del servidor.';

            create table if not exists tenant_backups (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                code varchar(20) not null,
                trigger varchar(12) not null check (trigger in ('manual', 'programado', 'cancelacion', 'extraccion')),
                status varchar(12) not null default 'en_cola' check (status in ('en_cola', 'procesando', 'disponible', 'fallido', 'vencido')),
                size_bytes bigint check (size_bytes is null or size_bytes >= 0),
                file_path varchar(500),
                checksum varchar(64),
                counts jsonb not null default '{}',
                requested_by uuid,
                idempotency_key varchar(80),
                expires_at timestamptz not null default (now() + interval '7 days'),
                finished_at timestamptz,
                error varchar(1000),
                created_at timestamptz not null default now(),
                constraint pk_tenant_backups primary key (id),
                constraint uq_tid_tenant_backups_id unique (tenant_id, id),
                constraint fk_tenant_backups_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_tenant_backups_requested_by foreign key (tenant_id, requested_by) references iam_users (tenant_id, id)
            );
            create unique index if not exists uq_tenant_backups_tenant_id_code on tenant_backups (tenant_id, code);
            create unique index if not exists uq_tenant_backups_tenant_id_idempotency_key_p on tenant_backups (tenant_id, idempotency_key) where idempotency_key is not null;
            create unique index if not exists uq_tenant_backups_tenant_id_en_curso_p on tenant_backups (tenant_id) where status in ('en_cola', 'procesando');
            create index if not exists ix_tenant_backups_tenant_id_created_at_desc on tenant_backups (tenant_id, created_at desc);
            create index if not exists ix_tenant_backups_requested_by on tenant_backups (requested_by);
            select app_enable_tenant_rls('tenant_backups');
            comment on table tenant_backups is '[Diseño 2026-12-08 §7.1 + GUIA §17] [Fase 3] Respaldo descargable de la agencia: ZIP con datos.xlsx, sus archivos y LEEME.txt. Una sola copia en curso por agencia; el archivo vence a los 7 días.';

            insert into permissions (name, guard_name, module, description)
            values ('admin.backups.manage', 'api', 'Administración', 'Descargar respaldos y restaurar desde la papelera')
            on conflict (name, guard_name) do nothing;

            insert into role_has_permissions (permission_id, role_id)
            select p.id, r.id
            from roles r
            join permissions p on p.name = 'admin.backups.manage' and p.guard_name = 'api'
            where r.name = 'tenant_admin' and r.guard_name = 'api' and r.tenant_id is not null
            on conflict do nothing;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            delete from role_has_permissions where permission_id in (select id from permissions where name = 'admin.backups.manage');
            delete from permissions where name = 'admin.backups.manage';
            drop table if exists tenant_backups;
            drop table if exists platform_backups;
            SQL);
    }
};
