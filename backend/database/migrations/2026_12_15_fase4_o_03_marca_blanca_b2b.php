<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table channel_b2b_agencies
                add column if not exists brand_name varchar(120),
                add column if not exists brand_color char(7) check (brand_color is null or brand_color ~ '^#[0-9a-f]{6}$'),
                add column if not exists brand_phone varchar(40),
                add column if not exists brand_email varchar(150),
                add column if not exists brand_emergency_phone varchar(40),
                add column if not exists brand_logo_path varchar(400),
                add column if not exists brand_logo_mime varchar(40),
                add column if not exists brand_updated_at timestamptz,
                add column if not exists brand_updated_by uuid;
            comment on column channel_b2b_agencies.brand_name is '[Incidencia 22, fase 4 O] Marca con la que la agencia aliada entrega a su pasajero el itinerario y los vouchers en marca blanca. Vacía: usa su razón social.';
            comment on column channel_b2b_agencies.brand_logo_path is '[Incidencia 22, fase 4 O] Logo PNG o JPG de la agencia aliada (revisado con antivirus) que reemplaza al de la agencia en los documentos de marca blanca.';
            comment on column channel_b2b_agencies.brand_emergency_phone is '[Incidencia 22, fase 4 O] Teléfono de emergencias que ve el pasajero en marca blanca. Vacío: se muestra el teléfono de emergencias de la agencia receptiva, sin su nombre.';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table channel_b2b_agencies
                drop column if exists brand_name, drop column if exists brand_color, drop column if exists brand_phone, drop column if exists brand_email,
                drop column if exists brand_emergency_phone, drop column if exists brand_logo_path, drop column if exists brand_logo_mime,
                drop column if exists brand_updated_at, drop column if exists brand_updated_by;
        SQL);
    }
};
