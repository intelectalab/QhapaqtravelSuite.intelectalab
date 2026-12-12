<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Landing\Support\LandingChatSessions;
use App\Domain\Landing\Support\LandingChatSettings;
use App\Domain\Platform\Support\ProductName;

final class PurgeChatSessions extends PlatformJob
{
    public const QUEUE = 'low';

    protected function run(): string
    {
        $days = app(LandingChatSettings::class)->values()['retention_days'];
        $deleted = app(LandingChatSessions::class)->purge($days);

        return $deleted === 0 ? ProductName::text('Sin conversaciones de {asistente} por borrar') : self::plural($deleted, ProductName::text('conversación de {asistente} borrada'), ProductName::text('conversaciones de {asistente} borradas'))." (más de {$days} días)";
    }
}
