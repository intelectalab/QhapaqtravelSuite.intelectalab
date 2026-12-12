<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Support;

use App\Domain\Admin\Support\TenantSettings;

final class PricingPolicy
{
    public const SECTION = 'catalog';

    public const LIMIT_MODES = ['simulador', 'aplicar'];

    public const SWITCHES = ['b2b_net_follows_season', 'b2b_pvp_web_rules', 'quote_b2b_agency_rules'];

    public const DEFAULTS = [
        'price_limits_mode' => 'simulador',
        'b2b_net_follows_season' => true,
        'b2b_pvp_web_rules' => false,
        'quote_b2b_agency_rules' => false,
    ];

    private ?array $values = null;

    public function __construct(private readonly TenantSettings $settings) {}

    public static function withDefaults(array $stored): array
    {
        $mode = $stored['price_limits_mode'] ?? null;

        return [
            'price_limits_mode' => is_string($mode) && in_array($mode, self::LIMIT_MODES, true) ? $mode : self::DEFAULTS['price_limits_mode'],
            ...collect(self::SWITCHES)->mapWithKeys(fn (string $key): array => [$key => (bool) ($stored[$key] ?? self::DEFAULTS[$key])])->all(),
        ];
    }

    public function appliesLimits(): bool
    {
        return $this->values()['price_limits_mode'] === 'aplicar';
    }

    public function netFollowsSeason(): bool
    {
        return $this->values()['b2b_net_follows_season'];
    }

    public function pvpWithWebRules(): bool
    {
        return $this->values()['b2b_pvp_web_rules'];
    }

    public function quoteChannel(string $rateChannel): string
    {
        return $this->values()['quote_b2b_agency_rules'] && in_array($rateChannel, ['B2B', 'Mayorista'], true) ? 'b2b' : 'interno';
    }

    private function values(): array
    {
        return $this->values ??= self::withDefaults($this->settings->section(self::SECTION));
    }
}
