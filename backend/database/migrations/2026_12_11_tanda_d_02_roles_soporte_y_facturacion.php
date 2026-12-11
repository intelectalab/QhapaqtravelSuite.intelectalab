<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table platform_users drop constraint if exists ck_platform_users_role;
            alter table platform_users add constraint ck_platform_users_role check (role in ('super_admin', 'contenidos', 'soporte', 'facturacion'));
            comment on column platform_users.role is 'Rol en la consola: super_admin (todo), contenidos (blogs), soporte (agencias en consulta, demos e integraciones) o facturacion (facturación y cobranza; planes en consulta).';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            update platform_users set role = 'contenidos', status = 'inactivo' where role in ('soporte', 'facturacion');
            alter table platform_users drop constraint if exists ck_platform_users_role;
            alter table platform_users add constraint ck_platform_users_role check (role in ('super_admin', 'contenidos'));
            SQL);
    }
};
