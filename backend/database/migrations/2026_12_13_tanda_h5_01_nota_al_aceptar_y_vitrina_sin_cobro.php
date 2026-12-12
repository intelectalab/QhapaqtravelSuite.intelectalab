<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists fin_credit_note_requests (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                reservation_id uuid not null,
                currency char(3) not null,
                amount numeric(14,2) not null,
                pending_amount numeric(14,2) not null,
                penalty numeric(14,2) not null default 0,
                status varchar(20) not null default 'pendiente',
                issued_numbers varchar(500),
                requested_by uuid,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_fin_credit_note_requests primary key (id),
                constraint fk_fin_credit_note_requests_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_fin_credit_note_requests_reservation foreign key (tenant_id, reservation_id) references booking_reservations (tenant_id, id) on delete cascade,
                constraint ck_fin_credit_note_requests_amount check (amount > 0 and pending_amount >= 0 and pending_amount <= amount),
                constraint ck_fin_credit_note_requests_status check (status in ('pendiente', 'emitida'))
            );
            create index if not exists ix_fin_credit_note_requests_reservation_id on fin_credit_note_requests (reservation_id, status);
            create index if not exists ix_fin_credit_note_requests_tenant_id on fin_credit_note_requests (tenant_id);
            select app_enable_tenant_rls('fin_credit_note_requests');
            comment on table fin_credit_note_requests is '[Propia] [Spec 04 §4.6 paso 6] Notas de crédito por cancelación que esperan a que el OSE acepte la factura o boleta de la reserva. Solo se crean con el ajuste «Emitir la nota cuando el OSE acepte»; al aceptarse el comprobante se emiten solas y la fila pasa a emitida.';

            alter table platform_showcase_bookings add column if not exists fee_waived_at timestamptz;
            comment on column platform_showcase_bookings.fee_waived_at is '[Ampliación v3.0] Momento en que la plataforma dejó de cobrar el cargo de esta reserva porque la agencia no tenía cuenta o suscripción (ajuste de consola «Agencias sin cuenta o suscripción»). Nula si el cargo sigue por facturar o ya se facturó.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table platform_showcase_bookings drop column if exists fee_waived_at;
            drop table if exists fin_credit_note_requests;
            SQL);
    }
};
