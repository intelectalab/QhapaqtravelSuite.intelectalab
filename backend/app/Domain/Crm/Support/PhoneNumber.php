<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

final class PhoneNumber
{
    public const DEFAULT_CALLING_CODE = '51';

    public const NATIONAL_LENGTH = 9;

    public const MAX_DIGITS = 15;

    public static function e164(?string $phone, bool $international = false): ?string
    {
        $raw = trim((string) $phone);
        $digits = (string) preg_replace('/\D/', '', $raw);

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($raw, '+') || ($international && strlen($digits) > self::NATIONAL_LENGTH)) {
            return self::bounded($digits);
        }

        if (str_starts_with($digits, '00')) {
            return self::bounded(substr($digits, 2));
        }

        if (str_starts_with($digits, self::DEFAULT_CALLING_CODE) && strlen($digits) === strlen(self::DEFAULT_CALLING_CODE) + self::NATIONAL_LENGTH) {
            return self::bounded($digits);
        }

        $national = ltrim($digits, '0');

        return $national === '' ? null : self::bounded(self::DEFAULT_CALLING_CODE.$national);
    }

    private static function bounded(string $digits): string
    {
        return '+'.substr($digits, 0, self::MAX_DIGITS);
    }
}
