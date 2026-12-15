<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Quotes\Actions\QuoteFollowUps;

final class RunQuoteFollowUps extends TenantJob
{
    public const QUEUE = 'notifications';

    protected function run(): string
    {
        $result = app(QuoteFollowUps::class)->run();
        $summary = self::summary([
            $result['steps'] > 0 ? self::plural($result['steps'], 'paso de seguimiento', 'pasos de seguimiento') : null,
            $result['reminders'] > 0 ? self::plural($result['reminders'], 'recordatorio al cliente', 'recordatorios al cliente') : null,
            $result['stopped'] > 0 ? self::plural($result['stopped'], 'cadencia detenida', 'cadencias detenidas') : null,
            $result['waiting'] > 0 ? self::plural($result['waiting'], 'paso espera el horario de atención', 'pasos esperan el horario de atención') : null,
        ], 'Sin cotizaciones por seguir');

        return $result['failed'] > 0 ? $this->warn($summary.' · '.self::plural($result['failed'], 'recordatorio fallido', 'recordatorios fallidos')) : $summary;
    }
}
