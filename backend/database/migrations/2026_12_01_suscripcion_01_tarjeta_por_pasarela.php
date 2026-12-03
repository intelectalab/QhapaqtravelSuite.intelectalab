<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table payment_methods add column if not exists gateway_provider varchar(16);
            alter table payment_methods drop constraint if exists ck_payment_methods_gateway_provider;
            alter table payment_methods add constraint ck_payment_methods_gateway_provider check (gateway_provider is null or gateway_provider in ('izipay', 'culqi', 'niubiz', 'mercadopago'));
            comment on column payment_methods.gateway_provider is 'Pasarela donde quedó guardada la tarjeta (Cobro de suscripciones en la consola). Vacío = tarjeta del simulador local, que no sirve en producción.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table payment_methods drop constraint if exists ck_payment_methods_gateway_provider;
            alter table payment_methods drop column if exists gateway_provider;
            SQL);
    }
};
