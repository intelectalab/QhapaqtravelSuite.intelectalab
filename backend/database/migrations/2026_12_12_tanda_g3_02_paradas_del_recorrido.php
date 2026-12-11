<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists catalog_product_route_stops (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                product_id uuid not null,
                position smallint not null,
                name varchar(120) not null,
                lat numeric(9, 6),
                lng numeric(9, 6),
                created_by uuid,
                updated_by uuid,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_catalog_product_route_stops primary key (id),
                constraint fk_catalog_product_route_stops_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_catalog_product_route_stops_product foreign key (tenant_id, product_id) references catalog_products (tenant_id, id) on delete cascade,
                constraint ck_catalog_product_route_stops_lat check (lat is null or lat between -90 and 90),
                constraint ck_catalog_product_route_stops_lng check (lng is null or lng between -180 and 180),
                constraint ck_catalog_product_route_stops_pair check ((lat is null) = (lng is null)),
                constraint ck_catalog_product_route_stops_position check (position between 1 and 30)
            );
            create index if not exists ix_catalog_product_route_stops_product_id on catalog_product_route_stops (product_id, position);
            create index if not exists ix_catalog_product_route_stops_tenant_id on catalog_product_route_stops (tenant_id);
            select app_enable_tenant_rls('catalog_product_route_stops');
            comment on table catalog_product_route_stops is '[Propia] [Spec 23 §13.4] Paradas ordenadas del recorrido de un producto (nombre y coordenadas opcionales). Las usa la sección libre mapa_rutas del sitio: dibuja la línea sobre el mapa esquemático cuando todas las paradas con coordenadas están en el Perú; si no, muestra el recorrido en lista con «Cómo llegar».';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop table if exists catalog_product_route_stops;');
    }
};
