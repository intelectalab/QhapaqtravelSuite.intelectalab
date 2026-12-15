<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists quote_follow_ups (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                quote_id uuid not null,
                status varchar(20) not null default 'activa' check (status in ('activa', 'pausada', 'detenida', 'completada')),
                started_at timestamptz not null default now(),
                steps_done smallint not null default 0 check (steps_done >= 0),
                next_at timestamptz,
                stop_reason varchar(20) check (stop_reason is null or stop_reason in ('respuesta', 'actividad', 'aprobada', 'rechazada', 'vencida', 'nueva_version', 'eliminada', 'asesor')),
                stop_detail varchar(300),
                stopped_at timestamptz,
                stopped_by uuid,
                paused_at timestamptz,
                paused_by uuid,
                lock_version integer not null default 0,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_quote_follow_ups primary key (id),
                constraint fk_quote_follow_ups_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_quote_follow_ups_quote_id foreign key (quote_id) references quote_quotes (id),
                constraint fk_quote_follow_ups_stopped_by foreign key (stopped_by) references iam_users (id),
                constraint fk_quote_follow_ups_paused_by foreign key (paused_by) references iam_users (id)
            );
            create unique index if not exists uq_quote_follow_ups_quote_id on quote_follow_ups (quote_id);
            create index if not exists ix_quote_follow_ups_due on quote_follow_ups (tenant_id, next_at) where status = 'activa';
            select app_enable_tenant_rls('quote_follow_ups', 'strict');
            comment on table quote_follow_ups is '[Incidencia 35, fase 2 Q] Cadencia de seguimiento de una cotización enviada. Arranca sola al enviarla y vuelve a empezar en cada reenvío. Se detiene sola cuando el cliente responde, cuando la cotización se aprueba, rechaza o vence, o cuando el asesor registra una actividad con el cliente.';
            comment on column quote_follow_ups.started_at is 'Último envío de la cotización: los plazos y las señales de respuesta se miden desde aquí.';
            comment on column quote_follow_ups.next_at is 'Cuándo toca el siguiente paso. Nulo si la cadencia está detenida o completada.';

            create table if not exists quote_follow_up_steps (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                follow_up_id uuid not null,
                quote_id uuid not null,
                step_no smallint not null check (step_no >= 1),
                kind varchar(20) not null check (kind in ('no_vista', 'vista')),
                purpose varchar(20) not null check (purpose in ('servicio', 'comercial')),
                activity_id uuid,
                client_channel varchar(20) check (client_channel is null or client_channel in ('email', 'whatsapp')),
                client_status varchar(20) not null check (client_status in ('enviado', 'omitido', 'fallido', 'apagado')),
                client_detail varchar(300),
                executed_at timestamptz not null default now(),
                created_at timestamptz not null default now(),
                constraint pk_quote_follow_up_steps primary key (id),
                constraint fk_quote_follow_up_steps_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_quote_follow_up_steps_follow_up_id foreign key (follow_up_id) references quote_follow_ups (id) on delete cascade,
                constraint fk_quote_follow_up_steps_quote_id foreign key (quote_id) references quote_quotes (id),
                constraint fk_quote_follow_up_steps_activity_id foreign key (activity_id) references crm_activities (id) on delete set null
            );
            create index if not exists ix_quote_follow_up_steps_follow_up_id on quote_follow_up_steps (follow_up_id, step_no);
            create index if not exists ix_quote_follow_up_steps_activity_id on quote_follow_up_steps (activity_id) where activity_id is not null;
            select app_enable_tenant_rls('quote_follow_up_steps', 'strict');
            comment on table quote_follow_up_steps is '[Incidencia 35, fase 2 Q] Cada paso ejecutado de la cadencia: la actividad creada para el asesor y, si la agencia lo activó, el recordatorio al cliente.';
            comment on column quote_follow_up_steps.kind is 'no_vista: el cliente aún no abrió la propuesta (problema de entrega, se reenvía por otro canal). vista: la abrió y no respondió (problema de decisión, se pregunta qué le falta).';
            comment on column quote_follow_up_steps.purpose is 'Propósito fijado por el tipo de paso, nunca por un campo libre. El seguimiento de una cotización pedida por el cliente es de servicio: no lo filtra la baja de marketing.';

            do $$
            declare
                definition text;
                sections text[];
            begin
                select pg_get_constraintdef(oid) into definition from pg_constraint where conname = 'sys_settings_section_check';
                if definition is null or position('''quote_follow_up''' in definition) > 0 then
                    return;
                end if;
                select array_agg(m[1]) into sections from regexp_matches(definition, '''([a-z_]+)''', 'g') as m;
                alter table sys_settings drop constraint sys_settings_section_check;
                execute format('alter table sys_settings add constraint sys_settings_section_check check (section in (%s))', (select string_agg(quote_literal(s), ', ') from unnest(sections || array['quote_follow_up']) as s));
            end $$;

            insert into sys_scheduled_jobs (tenant_id, code, name, job_class, cron, cron_label, queue, paused, is_system, created_at, updated_at)
            select t.id, 'JOB-COT-1', 'Seguimiento de cotizaciones enviadas', 'App\Jobs\RunQuoteFollowUps', '10,40 * * * *', 'cada 30 min', 'notifications', false, true, now(), now()
            from tenants t
            where not exists (select 1 from sys_scheduled_jobs j where j.tenant_id = t.id and j.code = 'JOB-COT-1');
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            delete from sys_scheduled_jobs where code = 'JOB-COT-1';
            delete from sys_settings where section = 'quote_follow_up';
            do $$
            declare
                definition text;
                sections text[];
            begin
                select pg_get_constraintdef(oid) into definition from pg_constraint where conname = 'sys_settings_section_check';
                if definition is null or position('''quote_follow_up''' in definition) = 0 then
                    return;
                end if;
                select array_agg(m[1]) into sections from regexp_matches(definition, '''([a-z_]+)''', 'g') as m;
                alter table sys_settings drop constraint sys_settings_section_check;
                execute format('alter table sys_settings add constraint sys_settings_section_check check (section in (%s))', (select string_agg(quote_literal(s), ', ') from unnest(array_remove(sections, 'quote_follow_up')) as s));
            end $$;
            drop table if exists quote_follow_up_steps;
            drop table if exists quote_follow_ups;
        SQL);
    }
};
