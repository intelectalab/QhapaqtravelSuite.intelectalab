<?php

declare(strict_types=1);

namespace App\Domain\Quotes\Support;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Money\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ThirdPartyPricing
{
    public const MARKUP_KEY = 'third_party_markup_pct';

    public const PROVIDER_KEY = 'third_party_provider_id';

    public const DEFAULT_MARKUP = 15;

    public const MAX_MARKUP = 100;

    public const CURRENCIES = ['PEN', 'USD'];

    public function __construct(private readonly TenantSettings $settings) {}

    public function markup(): string
    {
        $value = $this->settings->section('policies')[self::MARKUP_KEY] ?? null;

        return is_numeric($value) && (float) $value >= 0 && (float) $value <= self::MAX_MARKUP ? (string) BigDecimal::of((string) $value)->toScale(2, RoundingMode::HALF_UP) : (string) BigDecimal::of(self::DEFAULT_MARKUP)->toScale(2);
    }

    public function providerId(): ?string
    {
        $value = $this->settings->section('policies')[self::PROVIDER_KEY] ?? null;

        if (! is_string($value) || $value === '') {
            return null;
        }

        return DB::table('catalog_providers')->where('id', $value)->whereNull('deleted_at')->exists() ? $value : null;
    }

    public static function providerOptions(): array
    {
        return DB::table('catalog_providers')->whereNull('deleted_at')->where('status', 'activo')->orderBy('name')->limit(500)->get(['id', 'name'])
            ->map(fn (object $provider): array => ['value' => (string) $provider->id, 'label' => (string) $provider->name])->values()->all();
    }

    public function fxRate(string $providerCurrency, string $quoteCurrency, ?string $quoteFx): ?string
    {
        if ($providerCurrency === $quoteCurrency) {
            return null;
        }

        if (! in_array($providerCurrency, self::CURRENCIES, true) || ! in_array($quoteCurrency, self::CURRENCIES, true)) {
            throw ApiException::unprocessable('CURRENCY_UNSUPPORTED', 'El proveedor cobra en '.$providerCurrency.' y la cotización está en '.$quoteCurrency.': solo se convierten soles y dólares.');
        }

        if ($quoteCurrency === 'USD' && is_numeric($quoteFx) && BigDecimal::of((string) $quoteFx)->isGreaterThan(1)) {
            return (string) BigDecimal::of((string) $quoteFx)->toScale(6, RoundingMode::HALF_UP);
        }

        $rate = DB::table('fin_fx_rates')->where('currency_code', 'USD')->orderByDesc('rate_date')->orderByDesc('effective_at')->value('rate_pen');

        if (! is_numeric($rate) || ! BigDecimal::of((string) $rate)->isPositive()) {
            throw ApiException::unprocessable('FX_RATE_MISSING', 'Registra el tipo de cambio del dólar en Tesorería para convertir la tarifa del proveedor.');
        }

        return (string) BigDecimal::of((string) $rate)->toScale(6, RoundingMode::HALF_UP);
    }

    public function quote(array $offer, string $quoteCurrency, ?string $quoteFx, ?string $markup = null): array
    {
        $providerCurrency = (string) $offer['currency'];
        $providerNet = Decimal::round2((string) $offer['net_amount']);
        $fx = $this->fxRate($providerCurrency, $quoteCurrency, $quoteFx);
        $markup = $markup ?? $this->markup();
        $net = self::convert($providerNet, $providerCurrency, $quoteCurrency, $fx);
        $sell = Decimal::round2($net->multipliedBy(BigDecimal::of(100)->plus($markup))->dividedBy(100, 6, RoundingMode::HALF_UP));

        return [
            'provider_currency' => $providerCurrency,
            'provider_net_amount' => (string) $providerNet,
            'fx_rate' => $fx,
            'markup_pct' => (string) BigDecimal::of($markup)->toScale(2, RoundingMode::HALF_UP),
            'net_amount' => (string) $net,
            'sell_amount' => (string) $sell,
            'margin_amount' => (string) $sell->minus($net),
            'currency' => $quoteCurrency,
        ];
    }

    public static function convert(BigDecimal|string $amount, string $from, string $to, ?string $fx): BigDecimal
    {
        $value = BigDecimal::of((string) $amount);

        if ($from === $to || $fx === null) {
            return Decimal::round2($value);
        }

        return $from === 'USD'
            ? Decimal::round2($value->multipliedBy($fx))
            : $value->dividedBy($fx, 2, RoundingMode::HALF_UP);
    }

    public static function penaltyAt(array $policies, Carbon $at): BigDecimal
    {
        $penalty = BigDecimal::zero()->toScale(2);

        foreach ($policies as $policy) {
            if (! isset($policy['from'], $policy['amount']) || ! is_numeric($policy['amount'])) {
                continue;
            }

            if (Carbon::parse((string) $policy['from'])->lessThanOrEqualTo($at)) {
                $penalty = BigDecimal::max($penalty, Decimal::round2((string) $policy['amount']));
            }
        }

        return $penalty;
    }

    public static function freeUntil(array $policies): ?string
    {
        $dates = collect($policies)->filter(fn (mixed $policy): bool => is_array($policy) && isset($policy['from']) && is_numeric($policy['amount'] ?? null) && BigDecimal::of((string) $policy['amount'])->isPositive())
            ->map(fn (array $policy): Carbon => Carbon::parse((string) $policy['from']))->sort()->values();

        return $dates->isEmpty() ? null : $dates->first()->toIso8601String();
    }

    public static function describe(array $policies, string $currency, string $timezone): array
    {
        return collect($policies)->filter(fn (mixed $policy): bool => is_array($policy) && isset($policy['from']) && is_numeric($policy['amount'] ?? null))
            ->sortBy(fn (array $policy): string => Carbon::parse((string) $policy['from'])->toIso8601String())
            ->map(fn (array $policy): array => [
                'from' => Carbon::parse((string) $policy['from'])->toIso8601String(),
                'amount' => (string) Decimal::round2((string) $policy['amount']),
                'currency' => $currency,
                'label' => 'Desde el '.Carbon::parse((string) $policy['from'])->setTimezone($timezone)->format('d/m/Y H:i').' cobra '.Decimal::display((string) $policy['amount'], $currency),
            ])->values()->all();
    }
}
