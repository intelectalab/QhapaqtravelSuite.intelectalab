<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists help_signals (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                day date not null,
                kind varchar(20) not null check (kind in ('panel', 'zero_search', 'article_open', 'article_quick_exit')),
                role varchar(40) not null,
                subject varchar(160) not null,
                source varchar(20) not null default '',
                hits integer not null default 1 check (hits >= 0),
                resolved_at timestamptz,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_help_signals primary key (id),
                constraint fk_help_signals_tenant_id foreign key (tenant_id) references tenants (id)
            );
            create unique index if not exists uq_help_signals_bucket on help_signals (tenant_id, day, kind, role, subject, source);
            create index if not exists ix_help_signals_tenant_kind_day on help_signals (tenant_id, kind, day desc);
            select app_enable_tenant_rls('help_signals');
            comment on table help_signals is '[Fase 4 A] Señales de uso de la ayuda agregadas por agencia, rol y día, sin usuario: pantallas donde se abre el panel de ayuda, búsquedas sin resultado y artículos abiertos o abandonados en pocos segundos.';
            comment on column help_signals.subject is '[Fase 4 A] Ruta de la pantalla (panel), texto buscado normalizado (zero_search) o slug del artículo (article_open, article_quick_exit).';
            comment on column help_signals.source is '[Fase 4 A] Dónde se buscó, solo en zero_search: centro (centro de ayuda), buscador (Ctrl K) o asistente.';
            comment on column help_signals.resolved_at is '[Fase 4 A] Cuándo la administración marcó como atendida la búsqueda sin resultado. Una búsqueda nueva con el mismo texto la vuelve a abrir.';

            create table if not exists help_first_steps (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                user_id uuid not null,
                dismissed_at timestamptz,
                completed_at timestamptz,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_help_first_steps primary key (id),
                constraint fk_help_first_steps_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_help_first_steps_user_id foreign key (user_id) references iam_users (id) on delete cascade
            );
            create unique index if not exists uq_help_first_steps_user on help_first_steps (tenant_id, user_id);
            select app_enable_tenant_rls('help_first_steps');
            comment on table help_first_steps is '[Fase 4 A] Estado de la lista de primeros pasos de cada usuario: descartada o completada. Una vez cualquiera de las dos, la lista no vuelve a aparecer.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop table if exists help_first_steps; drop table if exists help_signals;');
    }
};
