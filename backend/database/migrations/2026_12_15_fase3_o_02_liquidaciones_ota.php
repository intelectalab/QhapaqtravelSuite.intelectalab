<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table channel_ota_connections add column if not exists settlement_tolerance numeric(10,2) not null default 0.50;
            do $$ begin
                if not exists (select 1 from pg_constraint where conname = 'ck_channel_ota_connections_settlement_tolerance') then
                    alter table channel_ota_connections add constraint ck_channel_ota_connections_settlement_tolerance check (settlement_tolerance between 0 and 100);
                end if;
            end $$;
            comment on column channel_ota_connections.settlement_tolerance is '[Incidencia 14] Diferencia máxima, en la moneda de la liquidación, que se acepta como coincidencia al cruzar cada línea con su reserva.';

            create table if not exists channel_ota_settlements (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                code varchar(30) not null,
                connection_id uuid not null,
                source varchar(10) not null check (source in ('archivo', 'api')),
                payout_ref varchar(120),
                payout_date date,
                period_from date not null,
                period_to date not null,
                currency char(3) not null,
                declared_total numeric(14,2),
                lines_total numeric(14,2) not null default 0,
                lines_count integer not null default 0 check (lines_count >= 0),
                matched_count integer not null default 0 check (matched_count >= 0),
                open_count integer not null default 0 check (open_count >= 0),
                status varchar(12) not null default 'abierta' check (status in ('abierta', 'conciliada')),
                filename varchar(200),
                created_by uuid,
                updated_by uuid,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_channel_ota_settlements primary key (id),
                constraint ck_channel_ota_settlements_period check (period_to >= period_from),
                constraint fk_channel_ota_settlements_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_channel_ota_settlements_connection_id foreign key (connection_id) references channel_ota_connections (id)
            );
            create unique index if not exists uq_channel_ota_settlements_tenant_id_code on channel_ota_settlements (tenant_id, code);
            create unique index if not exists uq_channel_ota_settlements_payout on channel_ota_settlements (connection_id, payout_ref) where payout_ref is not null;
            create index if not exists ix_channel_ota_settlements_connection on channel_ota_settlements (tenant_id, connection_id, period_to desc);
            select app_enable_tenant_rls('channel_ota_settlements', 'strict');
            comment on table channel_ota_settlements is '[Incidencia 14] Liquidación (pago en lote) de una OTA importada por archivo o por API. Sus líneas se cruzan con las reservas del canal.';

            create table if not exists channel_ota_settlement_lines (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                settlement_id uuid not null,
                line_no integer not null check (line_no > 0),
                kind varchar(10) not null default 'linea' check (kind in ('linea', 'faltante')),
                ota_booking_ref varchar(120) not null,
                travel_date date,
                currency char(3) not null,
                gross_amount numeric(14,2),
                commission_amount numeric(14,2),
                net_amount numeric(14,2),
                booking_id uuid,
                reservation_id uuid,
                expected_gross numeric(14,2),
                expected_commission numeric(14,2),
                expected_net numeric(14,2),
                difference_amount numeric(14,2),
                status varchar(12) not null check (status in ('conciliada', 'diferencia', 'resuelta')),
                reason varchar(20) check (reason in ('no_encontrada', 'monto_distinto', 'comision_distinta', 'no_liquidada', 'cancelada', 'duplicada', 'moneda_distinta')),
                resolution varchar(20) check (resolution in ('aceptada', 'ajustada', 'descartada', 'liquidada_despues')),
                resolution_note text,
                resolved_by uuid,
                resolved_at timestamptz,
                settled_in_id uuid,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_channel_ota_settlement_lines primary key (id),
                constraint ck_channel_ota_settlement_lines_reason check ((status = 'conciliada') = (reason is null)),
                constraint ck_channel_ota_settlement_lines_resolution check ((status = 'resuelta') = (resolution is not null)),
                constraint fk_channel_ota_settlement_lines_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_channel_ota_settlement_lines_settlement_id foreign key (settlement_id) references channel_ota_settlements (id) on delete cascade,
                constraint fk_channel_ota_settlement_lines_booking_id foreign key (booking_id) references channel_ota_bookings (id),
                constraint fk_channel_ota_settlement_lines_reservation_id foreign key (reservation_id) references booking_reservations (id),
                constraint fk_channel_ota_settlement_lines_resolved_by foreign key (resolved_by) references iam_users (id),
                constraint fk_channel_ota_settlement_lines_settled_in_id foreign key (settled_in_id) references channel_ota_settlements (id) on delete set null
            );
            create unique index if not exists uq_channel_ota_settlement_lines_no on channel_ota_settlement_lines (settlement_id, line_no);
            create index if not exists ix_channel_ota_settlement_lines_open on channel_ota_settlement_lines (tenant_id, reason) where status = 'diferencia';
            create index if not exists ix_channel_ota_settlement_lines_booking on channel_ota_settlement_lines (booking_id) where booking_id is not null;
            create index if not exists ix_channel_ota_settlement_lines_reservation on channel_ota_settlement_lines (reservation_id) where reservation_id is not null;
            create index if not exists ix_channel_ota_settlement_lines_settled_in on channel_ota_settlement_lines (settled_in_id) where settled_in_id is not null;
            create index if not exists ix_channel_ota_settlement_lines_ref on channel_ota_settlement_lines (tenant_id, ota_booking_ref);
            select app_enable_tenant_rls('channel_ota_settlement_lines', 'strict');
            comment on table channel_ota_settlement_lines is '[Incidencia 14] Línea de una liquidación de OTA cruzada con su reserva, o reserva cobrada que la OTA no liquidó (kind faltante). Una diferencia queda abierta hasta que alguien la resuelve.';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop table if exists channel_ota_settlement_lines;
            drop table if exists channel_ota_settlements;
            alter table channel_ota_connections drop constraint if exists ck_channel_ota_connections_settlement_tolerance;
            alter table channel_ota_connections drop column if exists settlement_tolerance;
        SQL);
    }
};
