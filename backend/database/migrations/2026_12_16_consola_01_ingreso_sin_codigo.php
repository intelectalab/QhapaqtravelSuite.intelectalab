<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table platform_users add column if not exists mfa_exempt boolean not null default false;
            comment on column platform_users.mfa_exempt is 'Excepción puntual: la cuenta entra a la consola solo con correo y contraseña, sin código. Se activa únicamente desde el servidor con consola:super-admin --sin-codigo.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('alter table platform_users drop column if exists mfa_exempt;');
    }
};
