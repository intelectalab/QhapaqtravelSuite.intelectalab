<?php

declare(strict_types=1);

namespace App\Domain\Site\Support;

use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class SiteNavDefaults
{
    public const PLATFORM_KEY = 'site_defaults';

    public const SECTION = 'site_defaults';

    public const FACTORY_HIDDEN = ['adventures'];

    public static function factoryVisible(): array
    {
        return array_values(array_diff(array_keys(SiteDesign::NAV_LINKS), self::FACTORY_HIDDEN));
    }

    public static function platformVisible(): array
    {
        $stored = PlatformSettings::read(self::PLATFORM_KEY)['nav_visible'] ?? null;

        return is_array($stored) ? self::clean($stored) : self::factoryVisible();
    }

    public static function forNewSite(): array
    {
        return ['nav_visible' => self::platformVisible()];
    }

    public static function hidden(): array
    {
        $tenant = app(TenantContext::class)->id();

        if ($tenant === null) {
            return SiteDesign::NAV_HIDDEN;
        }

        return self::hiddenFor($tenant);
    }

    public static function clean(array $ids): array
    {
        return array_values(array_intersect(array_keys(SiteDesign::NAV_LINKS), array_map('strval', $ids)));
    }

    private static function hiddenFor(string $tenant): array
    {
        return once(function () use ($tenant): array {
            $raw = DB::table('sys_settings')->where('tenant_id', $tenant)->where('section', self::SECTION)->value('values');
            $visible = is_string($raw) ? ((array) json_decode($raw, true))['nav_visible'] ?? null : null;

            return is_array($visible) ? array_values(array_diff(array_keys(SiteDesign::NAV_LINKS), self::clean($visible))) : SiteDesign::NAV_HIDDEN;
        });
    }
}
