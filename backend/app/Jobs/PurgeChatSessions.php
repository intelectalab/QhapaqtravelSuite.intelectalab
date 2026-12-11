<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Landing\Support\LandingChatSessions;
use App\Domain\Landing\Support\LandingChatSettings;

final class PurgeChatSessions extends PlatformJob
{
    public const QUEUE = 'low';

    protected function run(): string
    {
        $days = app(LandingChatSettings::class)->values()['retention_days'];
        $deleted = app(LandingChatSessions::class)->purge($days);

        return $deleted === 0 ? 'Sin conversaciones de Kipu por borrar' : self::plural($deleted, 'conversación de Kipu borrada', 'conversaciones de Kipu borradas')." (más de {$days} días)";
    }
}
