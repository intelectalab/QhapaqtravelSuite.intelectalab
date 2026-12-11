<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists crm_data_exports (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                code varchar(20) not null,
                client_id uuid not null,
                case_id uuid,
                status varchar(12) not null default 'en_cola' check (status in ('en_cola', 'procesando', 'disponible', 'fallido', 'vencido')),
                file_path varchar(500),
                size_bytes bigint check (size_bytes is null or size_bytes >= 0),
                checksum varchar(64),
                counts jsonb not null default '{}',
                requested_by uuid,
                expires_at timestamptz not null default (now() + interval '7 days'),
                finished_at timestamptz,
                error varchar(1000),
                created_at timestamptz not null default now(),
                constraint pk_crm_data_exports primary key (id),
                constraint uq_tid_crm_data_exports_id unique (tenant_id, id),
                constraint fk_crm_data_exports_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_crm_data_exports_client_id foreign key (tenant_id, client_id) references crm_clients (tenant_id, id),
                constraint fk_crm_data_exports_requested_by foreign key (tenant_id, requested_by) references iam_users (tenant_id, id)
            );
            create unique index if not exists uq_crm_data_exports_tenant_id_code on crm_data_exports (tenant_id, code);
            create index if not exists ix_crm_data_exports_tenant_id_client_id on crm_data_exports (tenant_id, client_id, created_at desc);
            create index if not exists ix_crm_data_exports_requested_by on crm_data_exports (requested_by);
            select app_enable_tenant_rls('crm_data_exports');
            comment on table crm_data_exports is '[Tanda 11-dic D] Paquete ARCO de acceso del cliente: ZIP con datos.json, resumen.pdf y sus documentos. Se arma en la cola y vence a los 7 días.';

            insert into addons (code, label, unit, quantity_allowed, price_month, billing_mode, price_once, available_plans, included_plans, grants)
            values ('ai_request_pack', 'Paquete de pedidos del asistente de IA', 'paquete', true, null, 'unico', 39, '{}', '{}', '{}')
            on conflict (code) do nothing;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop table if exists crm_data_exports;
            delete from addons where code = 'ai_request_pack' and not exists (select 1 from subscription_items where addon_code = 'ai_request_pack');
            SQL);
    }
};
