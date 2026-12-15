<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists ops_cash_advances (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                code varchar(20) not null,
                guide_id uuid not null,
                order_id uuid,
                shared_departure_id uuid,
                service_date date not null,
                account_id uuid not null,
                currency char(3) not null check (currency in ('PEN', 'USD')),
                amount numeric(14,2) not null check (amount > 0),
                expected_amount numeric(14,2) check (expected_amount is null or expected_amount >= 0),
                purpose varchar(200) not null,
                status varchar(20) not null default 'entregado' check (status in ('entregado', 'rendido_parcial', 'rendido', 'saldo_devuelto', 'anulado')),
                delivery_movement_id uuid,
                settlement_movement_id uuid,
                spent_amount numeric(14,2) not null default 0 check (spent_amount >= 0),
                returned_amount numeric(14,2) not null default 0 check (returned_amount >= 0),
                reimbursed_amount numeric(14,2) not null default 0 check (reimbursed_amount >= 0),
                warnings_ack jsonb,
                note varchar(300),
                settled_at timestamptz,
                settled_by uuid,
                voided_at timestamptz,
                voided_by uuid,
                void_reason varchar(300),
                lock_version integer not null default 0,
                created_by uuid,
                updated_by uuid,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_ops_cash_advances primary key (id),
                constraint uq_tid_ops_cash_advances_id unique (tenant_id, id),
                constraint uq_ops_cash_advances_code unique (tenant_id, code),
                constraint fk_ops_cash_advances_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_ops_cash_advances_guide foreign key (tenant_id, guide_id) references ops_guides (tenant_id, id),
                constraint fk_ops_cash_advances_order foreign key (tenant_id, order_id) references ops_orders (tenant_id, id),
                constraint fk_ops_cash_advances_departure foreign key (shared_departure_id) references ops_shared_departures (id),
                constraint fk_ops_cash_advances_account foreign key (tenant_id, account_id) references fin_treasury_accounts (tenant_id, id),
                constraint ck_ops_cash_advances_target check (order_id is not null or shared_departure_id is not null),
                constraint ck_ops_cash_advances_void check (status <> 'anulado' or (voided_at is not null and void_reason is not null))
            );
            create index if not exists ix_ops_cash_advances_guide on ops_cash_advances (tenant_id, guide_id, status);
            create index if not exists ix_ops_cash_advances_order on ops_cash_advances (order_id) where order_id is not null;
            create index if not exists ix_ops_cash_advances_departure on ops_cash_advances (shared_departure_id) where shared_departure_id is not null;
            select app_enable_tenant_rls('ops_cash_advances', 'strict');
            drop trigger if exists trg_ops_cash_advances_updated_at on ops_cash_advances;
            create trigger trg_ops_cash_advances_updated_at before update on ops_cash_advances for each row execute function app_set_updated_at();
            comment on table ops_cash_advances is '[Incidencia 21, fase 4 O] Viáticos: efectivo que se entrega a un guía para una salida concreta (orden operativa o salida compartida) y que él rinde con comprobantes. La entrega y la devolución son movimientos de tesorería; los gastos rendidos no mueven caja otra vez.';
            comment on column ops_cash_advances.expected_amount is 'Costo previsto en efectivo de la salida al entregar el anticipo (entradas, alimentación y otros pagos en destino). Base del tope por anticipo.';
            comment on column ops_cash_advances.status is 'entregado: sin gastos rendidos; rendido_parcial: con gastos y saldo por rendir; rendido: cerrado sin saldo; saldo_devuelto: cerrado con devolución en caja; anulado.';

            create table if not exists ops_cash_advance_expenses (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                advance_id uuid not null,
                category varchar(60) not null,
                description varchar(200),
                amount numeric(14,2) not null check (amount > 0),
                spent_on date not null,
                receipt_type varchar(20) check (receipt_type is null or receipt_type in ('invoice', 'sales_receipt', 'ticket', 'fee_receipt', 'mobility_sheet', 'sworn_statement')),
                series_number varchar(40),
                supplier_name varchar(150),
                evidence_id uuid,
                source varchar(10) not null default 'web' check (source in ('web', 'app')),
                captured_at timestamptz,
                captured_offline boolean not null default false,
                latitude numeric(9,6),
                longitude numeric(9,6),
                client_action_id uuid,
                removed_at timestamptz,
                removed_by uuid,
                created_by uuid,
                updated_by uuid,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_ops_cash_advance_expenses primary key (id),
                constraint fk_ops_cash_advance_expenses_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_ops_cash_advance_expenses_advance foreign key (tenant_id, advance_id) references ops_cash_advances (tenant_id, id),
                constraint fk_ops_cash_advance_expenses_evidence foreign key (evidence_id) references ops_evidences (id)
            );
            create index if not exists ix_ops_cash_advance_expenses_advance on ops_cash_advance_expenses (tenant_id, advance_id) where removed_at is null;
            create unique index if not exists uq_ops_cash_advance_expenses_action on ops_cash_advance_expenses (tenant_id, client_action_id) where client_action_id is not null;
            select app_enable_tenant_rls('ops_cash_advance_expenses', 'strict');
            drop trigger if exists trg_ops_cash_advance_expenses_updated_at on ops_cash_advance_expenses;
            create trigger trg_ops_cash_advance_expenses_updated_at before update on ops_cash_advance_expenses for each row execute function app_set_updated_at();
            comment on table ops_cash_advance_expenses is '[Incidencia 21, fase 4 O] Gastos rendidos contra un anticipo de viáticos. La foto del comprobante es una evidencia de la orden (mismo camino que la app del operador usa para cerrar servicios), con su fecha y, si se captura, su ubicación.';

            alter table fin_treasury_movements drop constraint if exists fin_treasury_movements_type_check;
            alter table fin_treasury_movements add constraint fin_treasury_movements_type_check check (type in ('collection', 'collection_reversal', 'supplier_payment', 'transfer', 'petty_expense', 'replenishment', 'gateway_settlement', 'gateway_fee', 'count_adjustment', 'other_income', 'other_expense', 'guide_advance', 'guide_advance_return', 'guide_advance_reimbursement'));
            alter table fin_treasury_movements drop constraint if exists fin_treasury_movements_source_type_check;
            alter table fin_treasury_movements add constraint fin_treasury_movements_source_type_check check (source_type in ('payment', 'payment_reversal', 'payout', 'payable', 'transfer', 'expense', 'replenishment', 'gateway', 'cash_count', 'manual', 'cash_advance'));
            comment on constraint fin_treasury_movements_type_check on fin_treasury_movements is '[Incidencia 21, fase 4 O] Suma guide_advance (entrega de viáticos), guide_advance_return (devolución del saldo) y guide_advance_reimbursement (reembolso al guía si gastó más).';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop table if exists ops_cash_advance_expenses;
            drop table if exists ops_cash_advances;
            alter table fin_treasury_movements drop constraint if exists fin_treasury_movements_source_type_check;
            alter table fin_treasury_movements add constraint fin_treasury_movements_source_type_check check (source_type in ('payment', 'payment_reversal', 'payout', 'payable', 'transfer', 'expense', 'replenishment', 'gateway', 'cash_count', 'manual'));
            alter table fin_treasury_movements drop constraint if exists fin_treasury_movements_type_check;
            alter table fin_treasury_movements add constraint fin_treasury_movements_type_check check (type in ('collection', 'collection_reversal', 'supplier_payment', 'transfer', 'petty_expense', 'replenishment', 'gateway_settlement', 'gateway_fee', 'count_adjustment', 'other_income', 'other_expense'));
        SQL);
    }
};
