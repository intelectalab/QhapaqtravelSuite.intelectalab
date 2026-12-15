<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table channel_ota_connections add column if not exists public_token varchar(24);
            update channel_ota_connections set public_token = substr(md5(random()::text || id::text), 1, 12) where public_token is null;
            alter table channel_ota_connections alter column public_token set not null;
            create unique index if not exists uq_channel_ota_connections_public_token on channel_ota_connections (public_token);
            alter table channel_ota_connections add column if not exists client_id uuid;
            do $$ begin
                if not exists (select 1 from pg_constraint where conname = 'fk_channel_ota_connections_client_id') then
                    alter table channel_ota_connections add constraint fk_channel_ota_connections_client_id foreign key (client_id) references crm_clients (id);
                end if;
            end $$;
            create index if not exists ix_channel_ota_connections_client_id on channel_ota_connections (client_id) where client_id is not null;
            alter table channel_ota_connections add column if not exists last_inbound_at timestamptz;
            comment on column channel_ota_connections.public_token is '[Incidencia 13] Identificador público de la conexión: enruta las llamadas de la OTA hacia la agencia (prefijo del código de producto en GetYourGuide).';
            comment on column channel_ota_connections.client_id is '[Incidencia 13] Cliente de la cartera que representa a la OTA. Se usa cuando el viajero no trae documento para identificarlo.';
            comment on column channel_ota_connections.last_inbound_at is '[Incidencia 13] Última llamada recibida de la OTA (disponibilidad, bloqueo, reserva o cancelación).';

            alter table channel_ota_product_mappings add column if not exists allotment smallint;
            alter table channel_ota_product_mappings add column if not exists stop_sale boolean not null default false;
            do $$ begin
                if not exists (select 1 from pg_constraint where conname = 'ck_channel_ota_product_mappings_allotment') then
                    alter table channel_ota_product_mappings add constraint ck_channel_ota_product_mappings_allotment check (allotment is null or allotment between 0 and 5000);
                end if;
            end $$;
            comment on column channel_ota_product_mappings.allotment is '[Incidencia 13] Cupo máximo por fecha que se ofrece en este canal. Vacío: todo el cupo libre (o 99 si el producto no trabaja por salidas).';
            comment on column channel_ota_product_mappings.stop_sale is '[Incidencia 13] Cierre de ventas del producto en este canal: la OTA ve cero cupos.';

            alter table channel_ota_bookings add column if not exists ota_alt_ref varchar(120);
            alter table channel_ota_bookings add column if not exists hold_id uuid;
            alter table channel_ota_bookings add column if not exists source varchar(10) not null default 'webhook';
            alter table channel_ota_bookings add column if not exists ota_cancel_status varchar(12);
            alter table channel_ota_bookings add column if not exists ota_cancel_note text;
            alter table channel_ota_bookings add column if not exists ota_cancel_at timestamptz;
            alter table channel_ota_bookings add column if not exists ota_cancel_by uuid;
            do $$ begin
                if not exists (select 1 from pg_constraint where conname = 'ck_channel_ota_bookings_source') then
                    alter table channel_ota_bookings add constraint ck_channel_ota_bookings_source check (source in ('webhook', 'api'));
                end if;
                if not exists (select 1 from pg_constraint where conname = 'ck_channel_ota_bookings_ota_cancel_status') then
                    alter table channel_ota_bookings add constraint ck_channel_ota_bookings_ota_cancel_status check (ota_cancel_status is null or ota_cancel_status in ('pendiente', 'hecha', 'confirmada'));
                end if;
                if not exists (select 1 from pg_constraint where conname = 'fk_channel_ota_bookings_hold_id') then
                    alter table channel_ota_bookings add constraint fk_channel_ota_bookings_hold_id foreign key (hold_id) references catalog_availability_holds (id);
                end if;
                if not exists (select 1 from pg_constraint where conname = 'fk_channel_ota_bookings_ota_cancel_by') then
                    alter table channel_ota_bookings add constraint fk_channel_ota_bookings_ota_cancel_by foreign key (ota_cancel_by) references iam_users (id);
                end if;
            end $$;
            create index if not exists ix_channel_ota_bookings_alt_ref on channel_ota_bookings (connection_id, ota_alt_ref) where ota_alt_ref is not null;
            create index if not exists ix_channel_ota_bookings_hold_id on channel_ota_bookings (hold_id) where hold_id is not null;
            create index if not exists ix_channel_ota_bookings_ota_cancel on channel_ota_bookings (tenant_id) where ota_cancel_status = 'pendiente';
            create index if not exists ix_channel_ota_bookings_reservation_id on channel_ota_bookings (reservation_id) where reservation_id is not null;
            comment on column channel_ota_bookings.ota_alt_ref is '[Incidencia 13] Segunda referencia de la OTA (por ejemplo, la del revendedor en OCTO) para cruzar la liquidación.';
            comment on column channel_ota_bookings.hold_id is '[Incidencia 13] Bloqueo de cupo que pidió la OTA antes de confirmar.';
            comment on column channel_ota_bookings.source is '[Incidencia 13] webhook: evento firmado genérico; api: llamada de la OTA a la API de proveedor.';
            comment on column channel_ota_bookings.ota_cancel_status is '[Incidencia 13] Cancelación hecha en la agencia que falta reflejar en la OTA: pendiente, hecha (la agencia la anuló en el extranet) o confirmada (la OTA avisó la cancelación).';

            create table if not exists channel_ota_events (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                connection_id uuid not null,
                event_key varchar(200) not null,
                kind varchar(30) not null,
                request jsonb not null,
                response jsonb,
                received_at timestamptz not null default now(),
                constraint pk_channel_ota_events primary key (id),
                constraint fk_channel_ota_events_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_channel_ota_events_connection_id foreign key (connection_id) references channel_ota_connections (id)
            );
            create unique index if not exists uq_channel_ota_events_key on channel_ota_events (connection_id, event_key);
            create index if not exists ix_channel_ota_events_received on channel_ota_events (tenant_id, received_at desc);
            select app_enable_tenant_rls('channel_ota_events', 'strict');
            comment on table channel_ota_events is '[Incidencia 13] Bandeja de idempotencia de las llamadas de la OTA que escriben (bloqueo, reserva y cancelación): un reintento con la misma clave recibe la misma respuesta.';

            create table if not exists platform_ota_routes (
                id uuid not null default app_uuid_v7(),
                ota varchar(20) not null,
                route_key varchar(200) not null,
                secret_hash char(64),
                tenant_id uuid not null,
                connection_code varchar(30) not null,
                active boolean not null default true,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_platform_ota_routes primary key (id),
                constraint fk_platform_ota_routes_tenant_id foreign key (tenant_id) references tenants (id)
            );
            create unique index if not exists uq_platform_ota_routes_key on platform_ota_routes (ota, route_key);
            create unique index if not exists uq_platform_ota_routes_connection on platform_ota_routes (tenant_id, connection_code);
            alter table platform_ota_routes disable row level security;
            revoke all on platform_ota_routes from app_role;
            grant select, insert, update, delete on platform_ota_routes to platform_role;
            comment on table platform_ota_routes is '[Plataforma] [Incidencia 13] Enrutamiento de las llamadas de cada OTA (que no traen la agencia) hacia la conexión que les corresponde: por proveedor en Viator, por token de la conexión en GetYourGuide y por token de acceso en Civitatis.';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop table if exists platform_ota_routes;
            drop table if exists channel_ota_events;
            alter table channel_ota_bookings drop constraint if exists fk_channel_ota_bookings_hold_id;
            alter table channel_ota_bookings drop constraint if exists fk_channel_ota_bookings_ota_cancel_by;
            alter table channel_ota_bookings drop constraint if exists ck_channel_ota_bookings_source;
            alter table channel_ota_bookings drop constraint if exists ck_channel_ota_bookings_ota_cancel_status;
            drop index if exists ix_channel_ota_bookings_reservation_id;
            alter table channel_ota_bookings drop column if exists ota_alt_ref, drop column if exists hold_id, drop column if exists source,
                drop column if exists ota_cancel_status, drop column if exists ota_cancel_note, drop column if exists ota_cancel_at, drop column if exists ota_cancel_by;
            alter table channel_ota_product_mappings drop constraint if exists ck_channel_ota_product_mappings_allotment;
            alter table channel_ota_product_mappings drop column if exists allotment, drop column if exists stop_sale;
            alter table channel_ota_connections drop constraint if exists fk_channel_ota_connections_client_id;
            drop index if exists uq_channel_ota_connections_public_token;
            alter table channel_ota_connections drop column if exists public_token, drop column if exists client_id, drop column if exists last_inbound_at;
        SQL);
    }
};
