<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Admin\Support\StaffNotices;
use App\Domain\Tracking\Support\ConversionRetries;
use App\Domain\Tracking\Support\TagScope;

final class RetryFailedConversions extends TenantJob
{
    public const QUEUE = 'integrations';

    protected function run(): string
    {
        $count = app(ConversionRetries::class)->run(TagScope::tenant());

        if ($count['alerts'] > 0) {
            app(StaffNotices::class)->toRoles(['tenant_admin'], 'conversiones.fallidas', 'Hay conversiones que no se pudieron enviar', 'Tras 3 intentos el proveedor sigue rechazando '.self::plural($count['alerts'], 'conversión', 'conversiones').'. Revisa la etiqueta y su token en Canales › Seguimiento.', 'Conversión', null);
        }

        $text = self::summary([
            $count['sent'] ? self::plural($count['sent'], 'conversión enviada', 'conversiones enviadas') : null,
            $count['failed'] ? self::plural($count['failed'], 'envío fallido', 'envíos fallidos') : null,
            $count['purged'] ? self::plural($count['purged'], 'registro antiguo borrado', 'registros antiguos borrados') : null,
        ], 'Sin conversiones por reintentar');

        return $count['failed'] > 0 ? $this->warn($text) : $text;
    }
}
