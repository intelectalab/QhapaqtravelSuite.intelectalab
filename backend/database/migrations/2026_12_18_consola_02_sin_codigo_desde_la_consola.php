<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            comment on column platform_users.mfa_exempt is 'La cuenta entra a la consola solo con correo y contraseña, sin código. Lo activa o lo quita un Super Admin con «Entrar sin código» al invitar o editar al usuario, o desde el servidor con consola:super-admin --sin-codigo / --con-codigo.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            comment on column platform_users.mfa_exempt is 'Excepción puntual: la cuenta entra a la consola solo con correo y contraseña, sin código. Se activa únicamente desde el servidor con consola:super-admin --sin-codigo.';
            SQL);
    }
};
