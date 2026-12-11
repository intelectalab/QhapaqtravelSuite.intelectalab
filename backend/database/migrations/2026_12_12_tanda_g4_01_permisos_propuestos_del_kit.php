<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ADOPTED = [
        ['quotes.reassign', 'Cotizaciones', 'Reasignar cotizaciones a otro asesor', 'crm.records.reassign'],
        ['reservations.reassign', 'Reservas', 'Reasignar reservas a otro asesor', 'crm.records.reassign'],
        ['reservations.approve_changes', 'Reservas', 'Aprobar o rechazar modificaciones de reservas', 'quotes.approve_internal'],
        ['channels.cms.edit', 'Canales', 'Crear y editar contenidos del sitio sin publicarlos', 'channels.cms.publish'],
    ];

    public function up(): void
    {
        foreach (self::ADOPTED as [$name, $module, $description, $from]) {
            DB::statement(
                'insert into permissions (name, guard_name, module, description) values (?, ?, ?, ?) on conflict (name, guard_name) do nothing',
                [$name, 'api', $module, $description],
            );
            DB::statement(
                'insert into role_has_permissions (permission_id, role_id)
                 select p.id, held.role_id
                 from role_has_permissions held
                 join permissions source on source.id = held.permission_id and source.name = ? and source.guard_name = ?
                 join roles r on r.id = held.role_id and r.tenant_id is not null
                 join permissions p on p.name = ? and p.guard_name = ?
                 on conflict do nothing',
                [$from, 'api', $name, 'api'],
            );
        }
    }

    public function down(): void {}
};
