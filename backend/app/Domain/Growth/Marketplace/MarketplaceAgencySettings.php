<?php

declare(strict_types=1);

namespace App\Domain\Growth\Marketplace;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Shared\Errors\ApiException;

final class MarketplaceAgencySettings
{
    public const CHANNEL = 'marketplace';

    public const SECTION = 'catalog';

    public const COMMISSION_KEY = 'marketplace_commission_pct';

    public const CREDIT_DAYS_KEY = 'marketplace_credit_days';

    public const DEFAULT_COMMISSION = 15;

    public const DEFAULT_CREDIT_DAYS = 15;

    public const MAX_CREDIT_DAYS = 90;

    public function __construct(private readonly TenantSettings $settings) {}

    public static function withDefaults(array $stored): array
    {
        return [
            self::COMMISSION_KEY => max(0, min(40, (int) ($stored[self::COMMISSION_KEY] ?? self::DEFAULT_COMMISSION))),
            self::CREDIT_DAYS_KEY => max(0, min(self::MAX_CREDIT_DAYS, (int) ($stored[self::CREDIT_DAYS_KEY] ?? self::DEFAULT_CREDIT_DAYS))),
        ];
    }

    public function joined(): bool
    {
        return (bool) ($this->settings->section('channels')[self::CHANNEL] ?? false);
    }

    public function ensureJoined(): void
    {
        if (! $this->joined()) {
            throw ApiException::conflict('MKT-OPT-IN', 'Tu agencia no participa en el mercado entre agencias. Actívalo en Configuración › Canales.');
        }
    }

    public function values(): array
    {
        return self::withDefaults($this->settings->section(self::SECTION));
    }

    public function creditDays(): int
    {
        return $this->values()[self::CREDIT_DAYS_KEY];
    }

    public function defaultCommission(): int
    {
        return $this->values()[self::COMMISSION_KEY];
    }

    public static function paymentTerms(string $terms, int $creditDays): string
    {
        return $terms === 'credito' ? ($creditDays === 0 ? 'Contado' : "Crédito {$creditDays} días") : 'Prepago';
    }
}
