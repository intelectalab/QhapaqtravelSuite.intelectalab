<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table ops_assignments add column if not exists pickup_point varchar(200);
            alter table ops_assignments add column if not exists pickup_address varchar(200);
            alter table ops_assignments add column if not exists pickup_time time;
            comment on column ops_assignments.pickup_point is '[Incidencia 19, fase 2 D] Hotel o punto donde se recoge a los pasajeros de esta reserva. Vacío: el del sitio, el hotel del rooming de esa noche o el punto de encuentro de la salida.';
            comment on column ops_assignments.pickup_address is '[Incidencia 19, fase 2 D] Dirección del punto de recojo, para el conductor.';
            comment on column ops_assignments.pickup_time is '[Incidencia 19, fase 2 D] Hora de recojo en ese punto. Vacía: la hora del servicio.';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table ops_assignments drop column if exists pickup_point;
            alter table ops_assignments drop column if exists pickup_address;
            alter table ops_assignments drop column if exists pickup_time;
        SQL);
    }
};
