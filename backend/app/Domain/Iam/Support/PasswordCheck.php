<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class PasswordCheck
{
    private static ?string $decoy = null;

    public static function matches(string $password, ?string $hash): bool
    {
        if ($hash === null || $hash === '') {
            Hash::check($password, self::decoy());

            return false;
        }

        return Hash::check($password, $hash);
    }

    private static function decoy(): string
    {
        return self::$decoy ??= Hash::make(Str::random(40));
    }
}
