<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists ops_shared_departures (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                code varchar(30) not null,
                product_id uuid not null,
                service_kind varchar(20) not null check (service_kind in ('tour', 'traslado')),
                label varchar(200) not null,
                service_date date not null,
                service_time time,
                language char(2),
                guide_id uuid,
                driver_id uuid,
                vehicle_id uuid,
                capacity smallint check (capacity is null or capacity > 0),
                seats_taken integer not null default 0 check (seats_taken >= 0),
                min_pax smallint not null default 1 check (min_pax >= 1),
                status varchar(20) not null default 'abierta' check (status in ('abierta', 'cerrada', 'en_curso', 'completada', 'cancelada')),
                meeting_point varchar(200),
                notes text,
                shared_cost numeric(14,2) not null default 0 check (shared_cost >= 0),
                cost_currency char(3) not null default 'PEN' check (cost_currency in ('PEN', 'USD')),
                warnings_ack jsonb,
                lock_version integer not null default 0,
                created_by uuid,
                updated_by uuid,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_ops_shared_departures primary key (id),
                constraint fk_ops_shared_departures_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_ops_shared_departures_product_id foreign key (product_id) references catalog_products (id),
                constraint fk_ops_shared_departures_guide_id foreign key (guide_id) references ops_guides (id),
                constraint fk_ops_shared_departures_driver_id foreign key (driver_id) references ops_drivers (id),
                constraint fk_ops_shared_departures_vehicle_id foreign key (vehicle_id) references ops_vehicles (id)
            );
            create unique index if not exists uq_ops_shared_departures_tenant_id_code on ops_shared_departures (tenant_id, code);
            create index if not exists ix_ops_shared_departures_open on ops_shared_departures (tenant_id, product_id, service_date, service_kind) where status = 'abierta';
            create index if not exists ix_ops_shared_departures_tenant_id_service_date on ops_shared_departures (tenant_id, service_date);
            create index if not exists ix_ops_shared_departures_guide_id on ops_shared_departures (guide_id) where guide_id is not null;
            create index if not exists ix_ops_shared_departures_driver_id on ops_shared_departures (driver_id) where driver_id is not null;
            create index if not exists ix_ops_shared_departures_vehicle_id on ops_shared_departures (vehicle_id) where vehicle_id is not null;
            select app_enable_tenant_rls('ops_shared_departures', 'strict');
            comment on table ops_shared_departures is '[Incidencia 18, fase 1 S] Salida compartida (SIC): agrupa los servicios compartidos de reservas distintas con el mismo producto, tipo, fecha, hora e idioma en una sola salida operativa. Vehículo, conductor y guía se asignan una vez aquí y los heredan sus asignaciones. Las órdenes por reserva no cambian.';
            comment on column ops_shared_departures.capacity is 'Plazas del vehículo, copiadas al asignarlo. Nula mientras no hay vehículo.';
            comment on column ops_shared_departures.seats_taken is 'Pasajeros de las asignaciones enganchadas (sin las canceladas). Se recalcula en cada enganche o desenganche.';
            comment on column ops_shared_departures.min_pax is 'Mínimo de pasajeros para operar. Por defecto el mínimo del producto; se avisa a operaciones en la fecha de corte si no se alcanza.';
            comment on column ops_shared_departures.shared_cost is 'Costo del vehículo y del guía de la salida que no está en el costo de cada servicio. Se reparte entre las reservas enganchadas según sus pasajeros.';

            alter table ops_assignments add column if not exists shared_departure_id uuid;
            alter table ops_assignments add column if not exists shared_detached_at timestamptz;
            do $$ begin
                if not exists (select 1 from pg_constraint where conname = 'fk_ops_assignments_shared_departure_id') then
                    alter table ops_assignments add constraint fk_ops_assignments_shared_departure_id foreign key (shared_departure_id) references ops_shared_departures (id);
                end if;
            end $$;
            create index if not exists ix_ops_assignments_shared_departure_id on ops_assignments (shared_departure_id) where shared_departure_id is not null;
            comment on column ops_assignments.shared_departure_id is 'Salida compartida a la que pertenece. Nula: servicio privado, se comporta como siempre. Con valor: hereda guía, conductor y vehículo de la salida.';
            comment on column ops_assignments.shared_detached_at is 'Operaciones la desenganchó a mano de su salida compartida: la conformación automática ya no la vuelve a enganchar.';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table ops_assignments drop constraint if exists fk_ops_assignments_shared_departure_id;
            drop index if exists ix_ops_assignments_shared_departure_id;
            alter table ops_assignments drop column if exists shared_departure_id;
            alter table ops_assignments drop column if exists shared_detached_at;
            drop table if exists ops_shared_departures;
        SQL);
    }
};
