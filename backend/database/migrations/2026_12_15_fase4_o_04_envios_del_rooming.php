<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists ops_rooming_sends (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                rooming_list_id uuid not null,
                version integer not null check (version >= 1),
                channel varchar(12) not null check (channel in ('correo', 'manual')),
                recipient_name varchar(150),
                recipient_email varchar(190),
                note varchar(300),
                guests integer not null default 0,
                rooms integer not null default 0,
                message_id uuid,
                sent_at timestamptz not null default now(),
                sent_by uuid,
                created_at timestamptz not null default now(),
                constraint pk_ops_rooming_sends primary key (id),
                constraint fk_ops_rooming_sends_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_ops_rooming_sends_list foreign key (tenant_id, rooming_list_id) references ops_rooming_lists (tenant_id, id),
                constraint ck_ops_rooming_sends_recipient check (channel = 'manual' or recipient_email is not null)
            );
            create index if not exists ix_ops_rooming_sends_list on ops_rooming_sends (tenant_id, rooming_list_id, sent_at desc);
            select app_enable_tenant_rls('ops_rooming_sends', 'strict');
            comment on table ops_rooming_sends is '[Incidencia 24, fase 4 O] Registro de envíos del rooming list al hotel: versión, a quién, por qué medio y cuándo. Resuelve la discusión de qué versión tiene el hotel.';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop table if exists ops_rooming_sends;');
    }
};
