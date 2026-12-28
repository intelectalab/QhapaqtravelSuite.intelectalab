<?php

declare(strict_types=1);

namespace App\Domain\Booking\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

final class PassengerDocument
{
    public const PREFIX = 'kc1:';

    public static function seal(mixed $number, bool $upper = true): ?string
    {
        $number = trim((string) $number);

        if ($number === '') {
            return null;
        }

        return self::sealed($number) ? $number : self::PREFIX.Crypt::encryptString($upper ? Str::upper($number) : $number);
    }

    public static function open(mixed $stored): ?string
    {
        $stored = trim((string) $stored);

        if ($stored === '') {
            return null;
        }

        if (! self::sealed($stored)) {
            return $stored;
        }

        try {
            return Crypt::decryptString(substr($stored, strlen(self::PREFIX)));
        } catch (DecryptException) {
            return null;
        }
    }

    public static function fingerprint(string $tenantId, ?string $type, mixed $stored): ?string
    {
        $number = self::open($stored);

        return $number === null ? null : hash_hmac('sha256', implode('|', [$tenantId, Str::upper((string) $type), Str::upper($number)]), (string) config('app.key'));
    }

    public static function sealed(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    public static function masked(mixed $stored, int $visible = 3): ?string
    {
        $number = self::open($stored);

        return $number === null ? null : '···'.mb_substr($number, -$visible);
    }

    public static function label(?string $type, mixed $stored): ?string
    {
        $number = self::open($stored);

        return $number === null ? null : trim(($type ?? '').' '.$number);
    }

    public static function openRow(object $row): object
    {
        if (property_exists($row, 'doc_number')) {
            $row->doc_number = self::open($row->doc_number);
        }

        return $row;
    }
}
