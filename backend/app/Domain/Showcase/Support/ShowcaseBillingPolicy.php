<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Support;

use App\Domain\Platform\Support\PlatformSettings;

final class ShowcaseBillingPolicy
{
    public const KEY = 'showcase_billing';

    public const UNMARKED = [
        'cobrar' => 'Se cobran igual',
        'esperar' => 'Esperan a que la agencia marque la asistencia',
    ];

    public const DEFAULT = 'cobrar';

    public static function unmarked(): string
    {
        $mode = (string) (PlatformSettings::read(self::KEY)['unmarked'] ?? self::DEFAULT);

        return array_key_exists($mode, self::UNMARKED) ? $mode : self::DEFAULT;
    }

    public static function summary(): array
    {
        return [
            'unmarked' => self::unmarked(),
            'default' => self::DEFAULT,
            'options' => collect(self::UNMARKED)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
        ];
    }
}
