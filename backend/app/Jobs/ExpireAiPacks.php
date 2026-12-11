<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\SiteTemplates\Support\AiCredits;
use App\Domain\SiteTemplates\Support\AiPackExpiry;

final class ExpireAiPacks extends TenantJob
{
    public const QUEUE = 'low';

    protected function run(): string
    {
        $expired = app(AiPackExpiry::class)->run();

        return self::summary(array_map(
            fn (string $kind, int $credits): string => self::plural($credits, 'crédito de '.mb_strtolower(AiCredits::KINDS[$kind]).' vencido', 'créditos de '.mb_strtolower(AiCredits::KINDS[$kind]).' vencidos'),
            array_keys($expired),
            array_values($expired),
        ), 'Ningún paquete de IA cumplió 12 meses');
    }
}
