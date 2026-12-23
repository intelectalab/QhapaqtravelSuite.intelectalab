<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Tracking\Support\ConversionRetries;
use App\Domain\Tracking\Support\TagScope;

final class RetryPlatformConversions extends PlatformJob
{
    public const QUEUE = 'integrations';

    protected function run(): string
    {
        $count = app(ConversionRetries::class)->run(TagScope::platform());
        $text = self::summary([
            $count['sent'] ? self::plural($count['sent'], 'conversión enviada', 'conversiones enviadas') : null,
            $count['failed'] ? self::plural($count['failed'], 'envío fallido', 'envíos fallidos') : null,
            $count['purged'] ? self::plural($count['purged'], 'registro antiguo borrado', 'registros antiguos borrados') : null,
        ], 'Sin conversiones por reintentar');

        return $count['failed'] > 0 ? $this->warn($text) : $text;
    }
}
