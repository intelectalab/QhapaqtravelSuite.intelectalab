<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table platform_users add column if not exists role varchar(20) not null default 'super_admin';
            alter table platform_users drop constraint if exists ck_platform_users_role;
            alter table platform_users add constraint ck_platform_users_role check (role in ('super_admin', 'contenidos'));
            alter table platform_users alter column mfa_secret drop not null;
            alter table platform_users drop constraint if exists platform_users_status_check;
            alter table platform_users add constraint platform_users_status_check check (status in ('invitado', 'activo', 'inactivo'));
            comment on column platform_users.role is 'Rol en la consola: super_admin (todo) o contenidos (solo el blog de Rutas Libres y el de la landing).';
            comment on column platform_users.mfa_secret is 'Clave TOTP cifrada. Vacía hasta que el usuario configura el código en su primer ingreso.';

            create table if not exists platform_user_invitations (
                id uuid not null default app_uuid_v7(),
                user_id uuid not null,
                token_hash char(64) not null,
                expires_at timestamptz not null,
                accepted_at timestamptz,
                created_by uuid,
                created_at timestamptz not null default now(),
                constraint pk_platform_user_invitations primary key (id),
                constraint uq_platform_user_invitations_token unique (token_hash),
                constraint fk_platform_user_invitations_user foreign key (user_id) references platform_users (id) on delete cascade,
                constraint fk_platform_user_invitations_created_by foreign key (created_by) references platform_users (id),
                constraint ck_platform_user_invitations_expiry check (expires_at >= created_at)
            );
            create index if not exists ix_platform_user_invitations_user on platform_user_invitations (user_id);
            comment on table platform_user_invitations is 'Invitaciones para activar una cuenta de la consola de plataforma. Solo se guarda el hash del enlace.';
            grant select, insert, update, delete on platform_user_invitations to platform_role;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop table if exists platform_user_invitations;
            update platform_users set status = 'inactivo' where status = 'invitado';
            alter table platform_users drop constraint if exists platform_users_status_check;
            alter table platform_users add constraint platform_users_status_check check (status in ('activo', 'inactivo'));
            alter table platform_users drop constraint if exists ck_platform_users_role;
            alter table platform_users drop column if exists role;
            SQL);
    }
};
