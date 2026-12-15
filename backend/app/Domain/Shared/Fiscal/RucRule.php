<?php

declare(strict_types=1);

namespace App\Domain\Shared\Fiscal;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class RucRule implements ValidationRule
{
    public function __construct(
        private readonly ?string $current = null,
        private readonly bool $anyPrefix = false,
    ) {}

    public static function unless(mixed $current): self
    {
        return new self(self::stored($current));
    }

    public static function anyPrefix(mixed $current = null): self
    {
        return new self(self::stored($current), true);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ruc = is_scalar($value) ? (string) $value : '';

        if ($this->anyPrefix) {
            if (preg_match('/^\d{11}$/', $ruc) !== 1) {
                $fail('El RUC tiene 11 dígitos.');
            } elseif ($ruc !== $this->current && ! Ruc::hasValidCheckDigit($ruc)) {
                $fail(Ruc::CHECK_MESSAGE);
            }

            return;
        }

        $error = Ruc::error($ruc, $this->current);

        if ($error !== null) {
            $fail($error);
        }
    }

    private static function stored(mixed $current): ?string
    {
        return is_scalar($current) && (string) $current !== '' ? (string) $current : null;
    }
}
