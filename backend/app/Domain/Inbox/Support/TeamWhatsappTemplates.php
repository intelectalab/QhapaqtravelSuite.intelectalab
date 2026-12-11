<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TeamWhatsappTemplates
{
    public const EVENTS = [
        'asignacion.creada' => ['name' => 'servicio_asignado', 'body' => 'Aviso de {{agencia}} sobre tus servicios: {{mensaje}} Revisa el detalle y confírmalo en la app de guías y conductores.'],
        'asignacion.reasignada' => ['name' => 'servicio_reasignado', 'body' => 'Aviso de {{agencia}} sobre tus servicios: {{mensaje}} Si tienes dudas, escribe a tu coordinador.'],
        'asignacion.liberada' => ['name' => 'servicio_liberado', 'body' => 'Aviso de {{agencia}} sobre tus servicios: {{mensaje}} Ya no necesitas presentarte a ese servicio.'],
        'incidencia.critica' => ['name' => 'incidencia_critica', 'body' => 'Alerta de {{agencia}}: se reportó una incidencia crítica. {{mensaje}} Revísala ahora en Operaciones.'],
    ];

    public const VARIABLES = ['agencia', 'mensaje'];

    public function __construct(private readonly AuditLogger $audit) {}

    public static function name(string $event): string
    {
        return self::EVENTS[$event]['name'] ?? str_replace('.', '_', $event);
    }

    public static function names(): array
    {
        return array_column(self::EVENTS, 'name');
    }

    public function ensure(string $accountId, ?string $actorId): array
    {
        $existing = DB::table('collab_whatsapp_templates')->where('channel_account_id', $accountId)->where('lang', 'es')->pluck('name')->all();
        $added = [];

        foreach (self::EVENTS as $template) {
            if (in_array($template['name'], $existing, true)) {
                continue;
            }

            DB::table('collab_whatsapp_templates')->insert([
                'id' => (string) Str::uuid7(),
                'channel_account_id' => $accountId,
                'name' => $template['name'],
                'lang' => 'es',
                'category' => 'utility',
                'purpose' => 'otro',
                'body' => $template['body'],
                'variables' => '{'.implode(',', self::VARIABLES).'}',
                'status' => 'borrador',
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);
            $added[] = $template['name'];
        }

        if ($added !== []) {
            $this->audit->log('Plantilla WhatsApp', 'Avisos al equipo', 'crear', null, implode(', ', $added).' · borradores listos para enviar a Meta');
        }

        return $added;
    }
}
