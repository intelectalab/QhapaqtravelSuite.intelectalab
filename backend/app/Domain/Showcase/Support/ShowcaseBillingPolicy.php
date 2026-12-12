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

    public const TAX = [
        'encima' => 'El IGV se suma encima del cargo',
        'incluido' => 'El cargo ya incluye el IGV',
    ];

    public const CARD = [
        'no' => 'No: la factura queda por pagar',
        'al_emitir' => 'Sí: se cobra con la tarjeta de la suscripción al emitirla',
    ];

    public const WITHOUT_ACCOUNT = [
        'esperar' => 'Quedan por facturar hasta que tengan cuenta y suscripción',
        'no_cobrar' => 'No se cobran',
    ];

    public const FIELDS = [
        'unmarked' => [self::UNMARKED, 'cobrar', 'reservas sin marcar'],
        'tax' => [self::TAX, 'encima', 'IGV de los cargos'],
        'card' => [self::CARD, 'no', 'cobro con tarjeta al emitir'],
        'without_account' => [self::WITHOUT_ACCOUNT, 'esperar', 'agencias sin cuenta o suscripción'],
    ];

    public const DEFAULT = 'cobrar';

    public static function value(string $field): string
    {
        [$options, $default] = self::FIELDS[$field];
        $value = (string) (PlatformSettings::read(self::KEY)[$field] ?? $default);

        return array_key_exists($value, $options) ? $value : $default;
    }

    public static function values(): array
    {
        return collect(array_keys(self::FIELDS))->mapWithKeys(fn (string $field): array => [$field => self::value($field)])->all();
    }

    public static function unmarked(): string
    {
        return self::value('unmarked');
    }

    public static function taxIncluded(): bool
    {
        return self::value('tax') === 'incluido';
    }

    public static function chargesCard(): bool
    {
        return self::value('card') === 'al_emitir';
    }

    public static function waivesWithoutAccount(): bool
    {
        return self::value('without_account') === 'no_cobrar';
    }

    public static function summary(): array
    {
        return [
            ...self::values(),
            'default' => self::DEFAULT,
            'defaults' => collect(self::FIELDS)->map(fn (array $field): string => $field[1])->all(),
            'options' => self::options(self::UNMARKED),
            'choices' => collect(self::FIELDS)->map(fn (array $field): array => self::options($field[0]))->all(),
        ];
    }

    private static function options(array $labels): array
    {
        return collect($labels)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all();
    }
}
