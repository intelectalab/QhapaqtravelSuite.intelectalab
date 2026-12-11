<?php

declare(strict_types=1);

namespace App\Domain\Finance\Support;

final class DebtAging
{
    public const LABELS = ['Por vencer', '1 a 30 días', '31 a 60 días', '61 a 90 días', 'Más de 90 días'];

    public static function bucket(int $lateDays): string
    {
        return match (true) {
            $lateDays <= 0 => self::LABELS[0],
            $lateDays <= 30 => self::LABELS[1],
            $lateDays <= 60 => self::LABELS[2],
            $lateDays <= 90 => self::LABELS[3],
            default => self::LABELS[4],
        };
    }
}
