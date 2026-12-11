<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use Illuminate\Support\Collection;

final class LeadConversion
{
    public static function of(Collection $statuses): array
    {
        $valid = $statuses->reject(fn (string $status): bool => $status === 'duplicado');
        $converted = $valid->filter(fn (string $status): bool => $status === 'convertido')->count();

        return [
            'total' => $statuses->count(),
            'valid' => $valid->count(),
            'converted' => $converted,
            'rate' => $valid->isEmpty() ? null : round($converted / $valid->count() * 100, 1),
        ];
    }
}
