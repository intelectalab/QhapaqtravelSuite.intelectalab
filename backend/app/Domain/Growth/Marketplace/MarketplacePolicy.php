<?php

declare(strict_types=1);

namespace App\Domain\Growth\Marketplace;

use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Money\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

final class MarketplacePolicy
{
    public const KEY = 'marketplace';

    public const TIMEZONE = 'America/Lima';

    public const FEE_CURRENCY = 'PEN';

    public const PERIODS = [
        'mensual' => 'Mensual',
        'quincenal' => 'Quincenal',
        'semanal' => 'Semanal',
    ];

    public const FEE_INVOICES = [
        'suscripcion' => '{producto} la factura en la suscripción del vendedor',
        'solo_registro' => 'Solo se registra; se factura aparte',
    ];

    public const DEFAULTS = ['fee_pct' => '1.00', 'period' => 'mensual', 'min_fee' => '0.00', 'fee_invoice' => 'suscripcion'];

    public const MAX_FEE_PCT = 10;

    public static function values(): array
    {
        $stored = PlatformSettings::read(self::KEY);
        $fee = is_numeric($stored['fee_pct'] ?? null) ? BigDecimal::of((string) $stored['fee_pct']) : BigDecimal::of(self::DEFAULTS['fee_pct']);
        $min = is_numeric($stored['min_fee'] ?? null) ? BigDecimal::of((string) $stored['min_fee']) : BigDecimal::of(self::DEFAULTS['min_fee']);

        return [
            'fee_pct' => (string) self::clamp($fee, BigDecimal::zero(), BigDecimal::of(self::MAX_FEE_PCT))->toScale(2, RoundingMode::HALF_UP),
            'period' => array_key_exists((string) ($stored['period'] ?? ''), self::PERIODS) ? (string) $stored['period'] : self::DEFAULTS['period'],
            'min_fee' => (string) Decimal::money($min->isNegative() ? BigDecimal::zero() : $min),
            'fee_invoice' => array_key_exists((string) ($stored['fee_invoice'] ?? ''), self::FEE_INVOICES) ? (string) $stored['fee_invoice'] : self::DEFAULTS['fee_invoice'],
        ];
    }

    public static function summary(): array
    {
        return [
            ...self::values(),
            'defaults' => self::DEFAULTS,
            'fee_currency' => self::FEE_CURRENCY,
            'max_fee_pct' => self::MAX_FEE_PCT,
            'options' => [
                'periods' => self::options(self::PERIODS),
                'fee_invoices' => self::options(array_map(ProductName::text(...), self::FEE_INVOICES)),
            ],
        ];
    }

    public static function feePct(): string
    {
        return self::values()['fee_pct'];
    }

    public static function periodStart(CarbonImmutable $day, ?string $kind = null): CarbonImmutable
    {
        $day = $day->setTimezone(self::TIMEZONE)->startOfDay();

        return match ($kind ?? self::values()['period']) {
            'semanal' => $day->startOfWeek(CarbonImmutable::MONDAY),
            'quincenal' => $day->day <= 15 ? $day->startOfMonth() : $day->setDay(16),
            default => $day->startOfMonth(),
        };
    }

    public static function periodEnd(CarbonImmutable $start, string $kind): CarbonImmutable
    {
        return match ($kind) {
            'semanal' => $start->addDays(6),
            'quincenal' => $start->day === 1 ? $start->setDay(15) : $start->endOfMonth()->startOfDay(),
            default => $start->endOfMonth()->startOfDay(),
        };
    }

    public static function label(string $kind, string $from, string $to): string
    {
        $start = CarbonImmutable::parse($from)->locale('es');
        $end = CarbonImmutable::parse($to)->locale('es');

        return $kind === 'mensual' ? $start->translatedFormat('F Y') : $start->format('d/m').' al '.$end->format('d/m/Y');
    }

    private static function clamp(BigDecimal $value, BigDecimal $min, BigDecimal $max): BigDecimal
    {
        return $value->isLessThan($min) ? $min : ($value->isGreaterThan($max) ? $max : $value);
    }

    private static function options(array $labels): array
    {
        return collect($labels)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all();
    }
}
