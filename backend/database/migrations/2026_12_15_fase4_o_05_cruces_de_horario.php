<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table quote_items add column if not exists service_time time;
            comment on column quote_items.service_time is '[Incidencia 25, fase 4 O] Hora de inicio del servicio en la cotización. Vacía: se toma la primera hora del itinerario del producto. Pasa a la reserva al convertir.';

            alter table quote_quotes add column if not exists arrival_time time;
            alter table quote_quotes add column if not exists departure_time time;
            comment on column quote_quotes.arrival_time is '[Incidencia 25, fase 4 O] Hora de llegada del vuelo el primer día del viaje. Sirve para avisar si un tour empieza antes.';
            comment on column quote_quotes.departure_time is '[Incidencia 25, fase 4 O] Hora del vuelo de regreso el último día. Sirve para avisar si el traslado de salida sale después.';

            alter table quote_versions add column if not exists schedule_ack jsonb not null default '[]'::jsonb;
            comment on column quote_versions.schedule_ack is '[Incidencia 25, fase 4 O] Avisos de cruce de horario que el vendedor marcó como revisados (claves). Si el cruce cambia, la clave cambia y el aviso vuelve.';

            alter table booking_reservations add column if not exists arrival_time time;
            alter table booking_reservations add column if not exists departure_time time;
            alter table booking_reservations add column if not exists schedule_ack jsonb not null default '[]'::jsonb;
            comment on column booking_reservations.arrival_time is '[Incidencia 25, fase 4 O] Hora de llegada del vuelo el primer día (viene de la cotización o se edita en la reserva).';
            comment on column booking_reservations.departure_time is '[Incidencia 25, fase 4 O] Hora del vuelo de regreso el último día.';
            comment on column booking_reservations.schedule_ack is '[Incidencia 25, fase 4 O] Avisos de cruce de horario revisados en la reserva (claves).';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table booking_reservations drop column if exists schedule_ack;
            alter table booking_reservations drop column if exists departure_time;
            alter table booking_reservations drop column if exists arrival_time;
            alter table quote_versions drop column if exists schedule_ack;
            alter table quote_quotes drop column if exists departure_time;
            alter table quote_quotes drop column if exists arrival_time;
            alter table quote_items drop column if exists service_time;
        SQL);
    }
};
