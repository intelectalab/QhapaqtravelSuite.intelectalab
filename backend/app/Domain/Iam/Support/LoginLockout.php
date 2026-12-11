<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class LoginLockout
{
    private const AGENCY_PREFIX = 'lockout:t:';

    public static function agencyKey(string $tenantId, string $email): string
    {
        return self::AGENCY_PREFIX.$tenantId.':'.sha1(Str::lower(trim($email)));
    }

    public static function platformKey(string $email): string
    {
        return 'lockout:p:'.sha1(Str::lower(trim($email)));
    }

    public function ensureOpen(string $key): void
    {
        if (RateLimiter::tooManyAttempts($key, $this->attempts($key))) {
            throw $this->locked($key);
        }
    }

    public function fail(string $key, ?Closure $onLock = null, ?string $notifyEmail = null, ?string $notifyName = null): void
    {
        RateLimiter::hit($key, $this->minutes($key) * 60);

        if (RateLimiter::attempts($key) >= $this->attempts($key)) {
            if ($onLock !== null) {
                $onLock();
            }

            if ($notifyEmail !== null && RateLimiter::attempts($key) === $this->attempts($key)) {
                app(LockoutNotice::class)->send($notifyEmail, $notifyName, $this->minutes($key), $this->agencyScope($key));
            }

            throw $this->locked($key);
        }
    }

    public function clear(string $key): void
    {
        RateLimiter::clear($key);
    }

    public function attempts(?string $key = null): int
    {
        return max(1, (int) $this->limits($key)['attempts']);
    }

    public function minutes(?string $key = null): int
    {
        return max(1, (int) $this->limits($key)['minutes']);
    }

    private function limits(?string $key): array
    {
        return app(LockoutPolicy::class)->effective($key !== null && $this->agencyScope($key));
    }

    private function agencyScope(string $key): bool
    {
        return str_starts_with($key, self::AGENCY_PREFIX) && app(TenantContext::class)->has();
    }

    private function locked(string $key): ApiException
    {
        $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

        return new ApiException(429, 'RATE_LIMITED', 'ACCOUNT_LOCKED', "La cuenta quedó bloqueada por varios intentos fallidos. Vuelve a intentarlo en {$minutes} min.", [], ['retry_after_minutes' => $minutes]);
    }
}
