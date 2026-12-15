<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Finance\Actions\ThirdPartyReconciliation;

final class ReconcileThirdPartyBookings extends TenantJob
{
    public const QUEUE = 'integrations';

    protected function run(): string
    {
        $summary = app(ThirdPartyReconciliation::class)->run();

        if ($summary['checked'] === 0) {
            return 'Sin reservas con proveedores externos por conciliar';
        }

        return implode(' · ', array_filter([
            self::plural($summary['checked'], 'reserva revisada', 'reservas revisadas'),
            $summary['conciliada'] > 0 ? self::plural($summary['conciliada'], 'conciliada', 'conciliadas') : null,
            $summary['diferencia'] > 0 ? self::plural($summary['diferencia'], 'con diferencia', 'con diferencia') : null,
            $summary['sin_proveedor'] > 0 ? self::plural($summary['sin_proveedor'], 'sin proveedor vinculado', 'sin proveedor vinculado') : null,
            $summary['errores'] > 0 ? self::plural($summary['errores'], 'sin respuesta del proveedor', 'sin respuesta del proveedor') : null,
        ]));
    }
}
