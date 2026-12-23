<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ReadOnlyWindow
{
    public const TRIAL_DAYS = 7;

    public const CANCELED_DAYS = 30;

    public const PASS_DAYS = 15;

    public const ENDED = ['suspended', 'canceled'];

    public const ALLOWED = ['subscription.', 'auth.', 'me', 'notifications.'];

    public static function until(string $tenantId, ?Carbon $today = null): ?string
    {
        return self::state($tenantId, $today)['until'] ?? null;
    }

    public static function state(string $tenantId, ?Carbon $today = null): ?array
    {
        $subscription = DB::connection('pgsql_platform')->table('subscriptions')->where('tenant_id', $tenantId)->orderByDesc('created_at')
            ->first(['status', 'trial_ends_at', 'current_period_end']);
        $today ??= Carbon::today('America/Lima');

        if ($subscription !== null && ! in_array($subscription->status, self::ENDED, true)) {
            return null;
        }

        $pass = self::pass($tenantId, $today);

        if ($pass !== null) {
            return $pass['active'] ? null : ['until' => $pass['until'], 'reason' => 'pass'];
        }

        $until = $subscription === null ? null : self::end($subscription, $today);

        return $until === null ? null : ['until' => $until, 'reason' => $subscription->status === 'canceled' ? 'canceled' : 'trial'];
    }

    public static function pass(string $tenantId, Carbon $today): ?array
    {
        $pass = DB::connection('pgsql_platform')->table('platform_access_passes')->where('tenant_id', $tenantId)->orderByDesc('created_at')->orderByDesc('code')->first(['status', 'ends_on', 'expired_on']);
        $day = $today->toDateString();

        if ($pass === null || ! in_array($pass->status, ['activo', 'vencido'], true)) {
            return null;
        }

        if ($pass->status === 'activo' && $pass->ends_on >= $day) {
            return ['active' => true, 'until' => (string) $pass->ends_on];
        }

        $closed = $pass->expired_on === null ? (string) $pass->ends_on : Carbon::parse($pass->expired_on)->subDay()->toDateString();
        $until = Carbon::parse(max((string) $pass->ends_on, $closed))->addDays(self::PASS_DAYS)->toDateString();

        return $until >= $day ? ['active' => false, 'until' => $until] : null;
    }

    public static function end(object $subscription, Carbon $today): ?string
    {
        $end = match (true) {
            $subscription->status === 'suspended' && $subscription->trial_ends_at !== null => Carbon::parse($subscription->trial_ends_at)->addDays(self::TRIAL_DAYS),
            $subscription->status === 'canceled' => Carbon::parse($subscription->current_period_end)->addDays(self::CANCELED_DAYS),
            default => null,
        };

        return $end !== null && $today->lte($end) ? $end->toDateString() : null;
    }

    public static function expired(object $subscription, Carbon $today): bool
    {
        return in_array($subscription->status, self::ENDED, true) && self::end($subscription, $today) === null;
    }

    public static function allows(?string $routeName): bool
    {
        if ($routeName === null) {
            return false;
        }

        foreach (self::ALLOWED as $prefix) {
            if (str_ends_with($prefix, '.') ? str_starts_with($routeName, $prefix) : ($routeName === $prefix || str_starts_with($routeName, $prefix.'.'))) {
                return true;
            }
        }

        return str_contains($routeName, 'export');
    }
}
