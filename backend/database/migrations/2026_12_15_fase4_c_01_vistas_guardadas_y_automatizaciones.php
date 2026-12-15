<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists crm_saved_views (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                list varchar(20) not null check (list in ('leads', 'opportunities', 'activities')),
                name varchar(60) not null,
                scope varchar(10) not null default 'private' check (scope in ('private', 'team')),
                owner_id uuid not null,
                query jsonb not null default '{}'::jsonb,
                hidden_columns jsonb not null default '[]'::jsonb,
                lock_version integer not null default 0,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_crm_saved_views primary key (id),
                constraint fk_crm_saved_views_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_crm_saved_views_owner_id foreign key (owner_id) references iam_users (id)
            );
            create unique index if not exists uq_crm_saved_views_private_name on crm_saved_views (tenant_id, list, owner_id, lower(name)) where scope = 'private';
            create unique index if not exists uq_crm_saved_views_team_name on crm_saved_views (tenant_id, list, lower(name)) where scope = 'team';
            create index if not exists ix_crm_saved_views_list on crm_saved_views (tenant_id, list);
            select app_enable_tenant_rls('crm_saved_views', 'strict');
            comment on table crm_saved_views is '[Incidencia 29, fase 4 C] Vistas guardadas de las listas del CRM: filtros, orden y columnas visibles con nombre. Privada del usuario o compartida con el equipo. La vista define el filtro, no el acceso: cada usuario ve solo las filas que su rol le permite.';
            comment on column crm_saved_views.query is 'Búsqueda, tarjeta, filtros y orden de la lista. El valor __me en un filtro significa el usuario que abre la vista.';
            comment on column crm_saved_views.hidden_columns is 'Columnas de la tabla que la vista oculta.';

            create table if not exists crm_saved_view_defaults (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                user_id uuid not null,
                list varchar(20) not null check (list in ('leads', 'opportunities', 'activities')),
                view_key varchar(60) not null,
                updated_at timestamptz not null default now(),
                constraint pk_crm_saved_view_defaults primary key (id),
                constraint fk_crm_saved_view_defaults_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_crm_saved_view_defaults_user_id foreign key (user_id) references iam_users (id)
            );
            create unique index if not exists uq_crm_saved_view_defaults_user_list on crm_saved_view_defaults (tenant_id, user_id, list);
            select app_enable_tenant_rls('crm_saved_view_defaults', 'strict');
            comment on table crm_saved_view_defaults is '[Incidencia 29, fase 4 C] Vista con la que abre cada lista para cada usuario: una vista guardada (su id) o una de fábrica (fabrica:<clave>).';

            update mkt_automations set delay_minutes = -10080 where key = 'birthday' and delay_minutes is null;
            update mkt_automations set delay_minutes = 525600 where key = 'reactivation' and delay_minutes is null;
            update mkt_automations set delay_minutes = case key when 'welcome' then 0 when 'cart' then 60 when 'pretrip' then -4320 when 'survey' then 1440 end
                where delay_minutes is null and key in ('welcome', 'cart', 'pretrip', 'survey');
            update mkt_automations set purpose = case when key in ('pretrip', 'survey') then 'servicio' else 'comercial' end;
            alter table mkt_automations drop constraint if exists ck_mkt_automations_purpose_by_key;
            alter table mkt_automations add constraint ck_mkt_automations_purpose_by_key check ((key in ('pretrip', 'survey')) = (purpose = 'servicio'));
            comment on column mkt_automations.delay_minutes is '[Incidencia 37, fase 4 C] Cuánto antes (negativo) o después (positivo) del hecho que la dispara sale el mensaje, en minutos. Lo configura cada agencia; los valores de fábrica son los de AutomationDirectory::DELAY_MINUTES.';
            comment on constraint ck_mkt_automations_purpose_by_key on mkt_automations is '[Incidencia 37, fase 4 C] El propósito queda fijado por el tipo: solo pre-viaje y encuesta son de servicio, para que nadie marque publicidad como servicio y se salte la baja.';

            do $$
            declare
                definition text;
                sections text[];
            begin
                select pg_get_constraintdef(oid) into definition from pg_constraint where conname = 'sys_settings_section_check';
                if definition is null or position('''mkt_automations''' in definition) > 0 then
                    return;
                end if;
                select array_agg(m[1]) into sections from regexp_matches(definition, '''([a-z_]+)''', 'g') as m;
                alter table sys_settings drop constraint sys_settings_section_check;
                execute format('alter table sys_settings add constraint sys_settings_section_check check (section in (%s))', (select string_agg(quote_literal(s), ', ') from unnest(sections || array['mkt_automations']) as s));
            end $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            delete from sys_settings where section = 'mkt_automations';
            do $$
            declare
                definition text;
                sections text[];
            begin
                select pg_get_constraintdef(oid) into definition from pg_constraint where conname = 'sys_settings_section_check';
                if definition is null or position('''mkt_automations''' in definition) = 0 then
                    return;
                end if;
                select array_agg(m[1]) into sections from regexp_matches(definition, '''([a-z_]+)''', 'g') as m;
                alter table sys_settings drop constraint sys_settings_section_check;
                execute format('alter table sys_settings add constraint sys_settings_section_check check (section in (%s))', (select string_agg(quote_literal(s), ', ') from unnest(array_remove(sections, 'mkt_automations')) as s));
            end $$;
            alter table mkt_automations drop constraint if exists ck_mkt_automations_purpose_by_key;
            drop table if exists crm_saved_view_defaults;
            drop table if exists crm_saved_views;
        SQL);
    }
};
