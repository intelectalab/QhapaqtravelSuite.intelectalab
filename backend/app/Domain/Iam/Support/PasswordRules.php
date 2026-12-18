<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use App\Domain\Integrations\Contracts\LeakedPasswords;
use Closure;

final class PasswordRules
{
    public const MAX = 72;

    public const LEAKED = 'Esa contraseña aparece en filtraciones conocidas de internet. Elige otra que no uses en ningún otro sitio.';

    public static function staff(): array
    {
        return ['required', 'string', 'min:10', 'max:'.self::MAX, 'regex:/[A-Za-z]/', 'regex:/\d/', 'confirmed', self::notLeaked()];
    }

    public static function staffMessages(): array
    {
        return [
            'password.required' => 'Escribe una contraseña.',
            'password.min' => 'La contraseña necesita al menos 10 caracteres.',
            'password.max' => 'La contraseña puede tener hasta '.self::MAX.' caracteres.',
            'password.regex' => 'Usa letras y números en la contraseña.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ];
    }

    public static function customer(): array
    {
        return ['required', 'string', 'min:8', 'max:'.self::MAX, 'confirmed', self::notLeaked()];
    }

    public static function notLeaked(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $value !== '' && app(LeakedPasswords::class)->isLeaked($value)) {
                $fail(self::LEAKED);
            }
        };
    }
}
