<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        DB::connection('pgsql_owner')->unprepared(<<<'SQL'
            create table if not exists platform_support_sessions (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null,
                platform_user_id uuid not null,
                as_user_id uuid not null,
                token_id uuid not null,
                reason varchar(500) not null,
                ip inet,
                started_at timestamptz not null default now(),
                expires_at timestamptz not null,
                ended_at timestamptz,
                constraint pk_platform_support_sessions primary key (id),
                constraint uq_platform_support_sessions_token unique (token_id),
                constraint fk_platform_support_sessions_tenant foreign key (tenant_id) references tenants (id) on delete cascade,
                constraint fk_platform_support_sessions_user foreign key (platform_user_id) references platform_users (id),
                constraint ck_platform_support_sessions_expiry check (expires_at > started_at)
            );
            create index if not exists ix_platform_support_sessions_tenant on platform_support_sessions (tenant_id, started_at desc);
            create index if not exists ix_platform_support_sessions_user on platform_support_sessions (platform_user_id) where ended_at is null;
            comment on table platform_support_sessions is 'Accesos del Super Admin a una agencia: quién entró, con qué administrador, por qué motivo y hasta cuándo. Solo los lee la plataforma.';
            select app_enable_tenant_rls('platform_support_sessions', 'strict');
            revoke all on platform_support_sessions from app_role;
            grant select, insert, update, delete on platform_support_sessions to platform_role;
        SQL);
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('drop table if exists platform_support_sessions');
    }
};
