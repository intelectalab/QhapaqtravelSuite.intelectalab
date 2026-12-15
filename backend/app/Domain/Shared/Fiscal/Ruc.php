<?php

declare(strict_types=1);

namespace App\Domain\Shared\Fiscal;

final class Ruc
{
    public const PATTERN = '/^(10|15|17|20)\d{9}$/';

    public const FORMAT_MESSAGE = 'El RUC tiene 11 dígitos y empieza con 10, 15, 17 o 20.';

    public const CHECK_MESSAGE = 'El RUC no es válido: el último dígito no corresponde al dígito verificador. Revisa que esté bien escrito.';

    private const WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    public static function hasFormat(string $ruc): bool
    {
        return preg_match(self::PATTERN, $ruc) === 1;
    }

    public static function checkDigit(string $firstTen): int
    {
        $sum = 0;

        foreach (self::WEIGHTS as $position => $weight) {
            $sum += (int) $firstTen[$position] * $weight;
        }

        return (11 - $sum % 11) % 10;
    }

    public static function withCheckDigit(string $firstTen): string
    {
        return $firstTen.self::checkDigit($firstTen);
    }

    public static function hasValidCheckDigit(string $ruc): bool
    {
        return preg_match('/^\d{11}$/', $ruc) === 1 && self::checkDigit(substr($ruc, 0, 10)) === (int) $ruc[10];
    }

    public static function isValid(string $ruc): bool
    {
        return self::hasFormat($ruc) && self::hasValidCheckDigit($ruc);
    }

    public static function error(string $ruc, ?string $current = null): ?string
    {
        if (! self::hasFormat($ruc)) {
            return self::FORMAT_MESSAGE;
        }

        if ($current !== null && $ruc === $current) {
            return null;
        }

        return self::hasValidCheckDigit($ruc) ? null : self::CHECK_MESSAGE;
    }
}
