<?php

declare(strict_types=1);

namespace App\Domain\Reports\Support;

use App\Domain\Admin\Support\Branding;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Site\Support\SiteLogo;

final class ReportBranding
{
    public static function for(Tenant $tenant): array
    {
        $branding = (array) (((array) $tenant->settings)['branding'] ?? []);
        $accent = self::color($branding['accent'] ?? null, Branding::DEFAULTS['accent']);

        return [
            'name' => (string) $tenant->commercial_name,
            'legal_name' => (string) $tenant->legal_name,
            'ruc' => (string) $tenant->ruc,
            'initials' => (string) ($tenant->logo_initials ?: mb_substr((string) $tenant->commercial_name, 0, 2)),
            'brand' => Branding::printable(self::color($branding['brand'] ?? null, Branding::DEFAULTS['brand']), $accent),
            'accent' => $accent,
            'ink' => self::color($branding['menu'] ?? null, '#141a33'),
            'logo' => app(TenantContext::class)->id() === (string) $tenant->getKey() ? app(SiteLogo::class)->dataUri() : null,
        ];
    }

    private static function color(mixed $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : $fallback;
    }
}
