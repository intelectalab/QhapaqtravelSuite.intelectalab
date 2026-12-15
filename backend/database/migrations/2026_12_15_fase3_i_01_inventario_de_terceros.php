<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table quote_external_offers alter column offer_ref type varchar(1000);
            alter table quote_external_offers add column if not exists provider_currency char(3);
            alter table quote_external_offers add column if not exists provider_net_amount numeric(14,2);
            alter table quote_external_offers add column if not exists fx_rate numeric(12,6);
            alter table quote_external_offers add column if not exists markup_pct numeric(6,2);
            alter table quote_external_offers add column if not exists cancellation_policies jsonb not null default '[]'::jsonb;
            alter table quote_external_offers add column if not exists reservation_service_id uuid;
            alter table quote_external_offers add column if not exists cancelled_at timestamptz;
            alter table quote_external_offers add column if not exists cancellation_ref varchar(60);
            alter table quote_external_offers add column if not exists penalty_amount numeric(14,2);
            alter table quote_external_offers add column if not exists penalty_payable_id uuid;
            alter table quote_external_offers add column if not exists reconciliation_status varchar(20);
            alter table quote_external_offers add column if not exists provider_confirmed_net numeric(14,2);
            alter table quote_external_offers add column if not exists reconciliation_note varchar(300);
            alter table quote_external_offers add column if not exists reconciled_at timestamptz;

            alter table quote_external_offers drop constraint if exists quote_external_offers_status_check;
            alter table quote_external_offers drop constraint if exists ck_quote_external_offers_status;
            alter table quote_external_offers add constraint ck_quote_external_offers_status check (status in ('cotizada', 'retenida', 'emitida', 'vencida', 'cancelada', 'error', 'anulada'));
            alter table quote_external_offers drop constraint if exists ck_quote_external_offers_reconciliation;
            alter table quote_external_offers add constraint ck_quote_external_offers_reconciliation check (reconciliation_status is null or reconciliation_status in ('pendiente', 'conciliada', 'diferencia', 'sin_proveedor'));
            alter table quote_external_offers drop constraint if exists ck_quote_external_offers_provider_currency;
            alter table quote_external_offers add constraint ck_quote_external_offers_provider_currency check (provider_currency is null or provider_currency in ('PEN', 'USD'));
            alter table quote_external_offers drop constraint if exists ck_quote_external_offers_penalty;
            alter table quote_external_offers add constraint ck_quote_external_offers_penalty check (penalty_amount is null or penalty_amount >= 0);

            create index if not exists ix_quote_external_offers_reservation_service_id on quote_external_offers (reservation_service_id);
            create index if not exists ix_quote_external_offers_tenant_id_reconciliation on quote_external_offers (tenant_id, reconciliation_status) where status = 'emitida';

            comment on column quote_external_offers.provider_currency is '[Incidencia 15, fase 3 I] Moneda en la que el proveedor cobra la tarifa neta.';
            comment on column quote_external_offers.provider_net_amount is '[Incidencia 15, fase 3 I] Tarifa neta del proveedor en su moneda: es la base de la cuenta por pagar.';
            comment on column quote_external_offers.fx_rate is '[Incidencia 15, fase 3 I] Tipo de cambio de la cotización usado para pasar la tarifa neta a la moneda de la cotización. Vacío si ambas monedas coinciden.';
            comment on column quote_external_offers.markup_pct is '[Incidencia 15, fase 3 I] Margen de la agencia sobre la tarifa neta al agregar la oferta.';
            comment on column quote_external_offers.cancellation_policies is '[Incidencia 15, fase 3 I] Políticas del proveedor: desde qué momento cobra y cuánto, en su moneda.';
            comment on column quote_external_offers.reconciliation_status is '[Incidencia 15, fase 3 I] Conciliación del costo con el proveedor: pendiente, conciliada, diferencia o sin_proveedor.';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop index if exists ix_quote_external_offers_reservation_service_id;
            drop index if exists ix_quote_external_offers_tenant_id_reconciliation;
            alter table quote_external_offers drop constraint if exists ck_quote_external_offers_reconciliation;
            alter table quote_external_offers drop constraint if exists ck_quote_external_offers_provider_currency;
            alter table quote_external_offers drop constraint if exists ck_quote_external_offers_penalty;
            alter table quote_external_offers drop column if exists provider_currency;
            alter table quote_external_offers drop column if exists provider_net_amount;
            alter table quote_external_offers drop column if exists fx_rate;
            alter table quote_external_offers drop column if exists markup_pct;
            alter table quote_external_offers drop column if exists cancellation_policies;
            alter table quote_external_offers drop column if exists reservation_service_id;
            alter table quote_external_offers drop column if exists cancelled_at;
            alter table quote_external_offers drop column if exists cancellation_ref;
            alter table quote_external_offers drop column if exists penalty_amount;
            alter table quote_external_offers drop column if exists penalty_payable_id;
            alter table quote_external_offers drop column if exists reconciliation_status;
            alter table quote_external_offers drop column if exists provider_confirmed_net;
            alter table quote_external_offers drop column if exists reconciliation_note;
            alter table quote_external_offers drop column if exists reconciled_at;
        SQL);
    }
};
