<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class LockoutPolicy
{
    public const PLATFORM_KEY = 'login_lockout';

    public const SECTION = 'security';

    public const ATTEMPTS = [3, 20];

    public const MINUTES = [5, 1440];

    public function __construct(private readonly TenantContext $context) {}

    public function platform(): array
    {
        $raw = PlatformSettings::read(self::PLATFORM_KEY);

        return [
            'attempts' => isset($raw['attempts']) ? self::clamp((int) $raw['attempts'], self::ATTEMPTS) : max(1, (int) config('access.lockout.attempts', 5)),
            'minutes' => isset($raw['minutes']) ? self::clamp((int) $raw['minutes'], self::MINUTES) : max(1, (int) config('access.lockout.minutes', 15)),
            'notify' => (bool) ($raw['notify'] ?? true),
            'configured' => isset($raw['attempts']),
        ];
    }

    public function agency(): ?array
    {
        if (! $this->context->has()) {
            return null;
        }

        $values = DB::table('sys_settings')->where('section', self::SECTION)->value('values');
        $values = is_string($values) ? (array) json_decode($values, true) : [];

        if (! isset($values['lockout_attempts']) && ! isset($values['lockout_minutes'])) {
            return null;
        }

        return [
            'attempts' => isset($values['lockout_attempts']) ? self::clamp((int) $values['lockout_attempts'], self::ATTEMPTS) : null,
            'minutes' => isset($values['lockout_minutes']) ? self::clamp((int) $values['lockout_minutes'], self::MINUTES) : null,
        ];
    }

    public function effective(bool $agencyScope): array
    {
        $platform = $this->platform();
        $agency = $agencyScope ? $this->agency() : null;

        return [
            'attempts' => isset($agency['attempts']) ? min($platform['attempts'], (int) $agency['attempts']) : $platform['attempts'],
            'minutes' => isset($agency['minutes']) ? max($platform['minutes'], (int) $agency['minutes']) : $platform['minutes'],
            'notify' => $platform['notify'],
        ];
    }

    public function agencyOverview(): array
    {
        $platform = $this->platform();
        $agency = $this->agency();
        $effective = $this->effective(true);

        return [
            'platform' => ['attempts' => $platform['attempts'], 'minutes' => $platform['minutes'], 'notify' => $platform['notify']],
            'agency' => $agency,
            'effective' => ['attempts' => $effective['attempts'], 'minutes' => $effective['minutes']],
            'limits' => ['attempts' => ['min' => self::ATTEMPTS[0], 'max' => $platform['attempts']], 'minutes' => ['min' => $platform['minutes'], 'max' => self::MINUTES[1]]],
        ];
    }

    public static function clamp(int $value, array $range): int
    {
        return max($range[0], min($range[1], $value));
    }
}
