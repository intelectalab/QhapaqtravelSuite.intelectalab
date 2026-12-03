<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table fin_payments
                add column if not exists refund_source_id uuid,
                add column if not exists gateway_refund_ref varchar(120);

            alter table fin_payments drop constraint if exists fk_fin_payments_refund_source_id;
            alter table fin_payments add constraint fk_fin_payments_refund_source_id foreign key (refund_source_id) references fin_payments (id);
            alter table fin_payments drop constraint if exists ck_fin_payments_refund_source;
            alter table fin_payments add constraint ck_fin_payments_refund_source check (refund_source_id is null or kind = 'reembolso');

            create index if not exists ix_fin_payments_refund_source on fin_payments (tenant_id, refund_source_id) where refund_source_id is not null;

            comment on column fin_payments.refund_source_id is 'Cobro con tarjeta que se devolvió por la pasarela (Finanzas › Pagos › «Devolver por la pasarela»).';
            comment on column fin_payments.gateway_refund_ref is 'Identificador de la devolución o anulación que respondió la pasarela.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop index if exists ix_fin_payments_refund_source;
            alter table fin_payments drop constraint if exists ck_fin_payments_refund_source;
            alter table fin_payments drop constraint if exists fk_fin_payments_refund_source_id;
            alter table fin_payments drop column if exists gateway_refund_ref, drop column if exists refund_source_id;
            SQL);
    }
};
