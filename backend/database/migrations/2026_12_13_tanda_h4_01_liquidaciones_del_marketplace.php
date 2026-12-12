<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists platform_marketplace_settlements (
                id uuid not null default app_uuid_v7(),
                code varchar(30) not null,
                partnership_id uuid not null,
                seller_tenant_id uuid not null,
                reseller_tenant_id uuid not null,
                period_kind varchar(10) not null check (period_kind in ('mensual', 'quincenal', 'semanal')),
                period_from date not null,
                period_to date not null,
                currency char(3) not null,
                orders_count integer not null check (orders_count > 0),
                gross_amount numeric(14,2) not null check (gross_amount > 0),
                commission_amount numeric(14,2) not null check (commission_amount >= 0),
                net_amount numeric(14,2) not null check (net_amount >= 0),
                platform_fee_amount numeric(14,2) not null check (platform_fee_amount >= 0),
                fee_status varchar(14) not null default 'por_facturar' check (fee_status in ('por_facturar', 'facturada', 'sin_cargo', 'solo_registro')),
                fee_invoice_id uuid,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_platform_marketplace_settlements primary key (id),
                constraint ck_platform_marketplace_settlements_period check (period_to >= period_from),
                constraint ck_platform_marketplace_settlements_net check (net_amount = gross_amount - commission_amount),
                constraint ck_platform_marketplace_settlements_invoice check ((fee_status = 'facturada') = (fee_invoice_id is not null)),
                constraint fk_platform_marketplace_settlements_partnership_id foreign key (partnership_id) references platform_marketplace_partnerships (id),
                constraint fk_platform_marketplace_settlements_seller_tenant_id foreign key (seller_tenant_id) references tenants (id),
                constraint fk_platform_marketplace_settlements_reseller_tenant_id foreign key (reseller_tenant_id) references tenants (id),
                constraint fk_platform_marketplace_settlements_fee_invoice_id foreign key (fee_invoice_id) references platform_invoices (id)
            );
            create unique index if not exists uq_platform_marketplace_settlements_code on platform_marketplace_settlements (code);
            create unique index if not exists uq_platform_marketplace_settlements_period on platform_marketplace_settlements (partnership_id, currency, period_from, period_to);
            create index if not exists ix_platform_marketplace_settlements_seller on platform_marketplace_settlements (seller_tenant_id, period_from desc);
            create index if not exists ix_platform_marketplace_settlements_reseller on platform_marketplace_settlements (reseller_tenant_id, period_from desc);
            create index if not exists ix_platform_marketplace_settlements_fee on platform_marketplace_settlements (seller_tenant_id) where fee_status = 'por_facturar';
            create index if not exists ix_platform_marketplace_settlements_fee_invoice_id on platform_marketplace_settlements (fee_invoice_id) where fee_invoice_id is not null;
            alter table platform_marketplace_settlements disable row level security;
            revoke all on platform_marketplace_settlements from app_role;
            grant select, insert, update, delete on platform_marketplace_settlements to platform_role;
            comment on table platform_marketplace_settlements is '[Spec 19 §3.7 y SC-11, tanda 13-dic H4] [Plataforma] Liquidación periódica de una alianza del marketplace: agrupa las ventas confirmadas del periodo (mensual por defecto), totaliza lo que el revendedor debe al vendedor (bruto menos comisión) y la tarifa de plataforma que se factura en la suscripción del vendedor.';

            alter table platform_marketplace_orders add column if not exists settlement_id uuid;
            do $$ begin
                if not exists (select 1 from pg_constraint where conname = 'fk_platform_marketplace_orders_settlement_id') then
                    alter table platform_marketplace_orders add constraint fk_platform_marketplace_orders_settlement_id foreign key (settlement_id) references platform_marketplace_settlements (id);
                end if;
            end $$;
            create index if not exists ix_platform_marketplace_orders_settlement_id on platform_marketplace_orders (settlement_id) where settlement_id is not null;
            create index if not exists ix_platform_marketplace_orders_por_liquidar on platform_marketplace_orders (created_at) where status = 'confirmada' and settlement_id is null;
            comment on column platform_marketplace_orders.settlement_id is 'Liquidación que incluyó la venta (status liquidada).';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table platform_marketplace_orders drop constraint if exists fk_platform_marketplace_orders_settlement_id;
            drop index if exists ix_platform_marketplace_orders_por_liquidar;
            drop index if exists ix_platform_marketplace_orders_settlement_id;
            alter table platform_marketplace_orders drop column if exists settlement_id;
            drop table if exists platform_marketplace_settlements;
        SQL);
    }
};
