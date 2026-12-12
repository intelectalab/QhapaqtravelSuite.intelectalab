<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use App\Domain\Platform\Support\EffectiveLimits;
use App\Domain\Platform\Support\UsageMeter;
use App\Http\Middleware\AssignCorrelationId;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ApiQuota
{
    public const METRIC = 'api_calls_month';

    public const CODE = 'QUOTA_EXCEEDED';

    public const ZONE = 'America/Lima';

    public const TENANT_GRACE_DAYS = 2;

    public const KEY_KEEP_DAYS = ApiKeyUsage::DAYS + 1;

    private const UNLIMITED = -1;

    public function __construct(private readonly ApiCallCounter $counter) {}

    public function limit(string $tenantId): ?int
    {
        $limit = (int) Cache::remember("api-quota:limit:{$tenantId}", now()->addMinutes(5), function () use ($tenantId): int {
            $db = DB::connection('pgsql_platform');
            $plan = $db->table('tenants')->where('id', $tenantId)->value('plan_id');

            if ($plan === null) {
                return self::UNLIMITED;
            }

            $hard = $db->table('plan_limits')->where('plan_id', $plan)->where('metric', self::METRIC)->value('hard');
            $limit = EffectiveLimits::limit($tenantId, (string) $plan, self::METRIC);

            return $limit === null || $hard === false ? self::UNLIMITED : $limit;
        });

        return $limit === self::UNLIMITED ? null : $limit;
    }

    public function used(string $tenantId): int
    {
        return $this->stored($tenantId) + $this->live($tenantId, self::monthDays());
    }

    public function today(string $tenantId): int
    {
        return $this->live($tenantId, [self::day()]);
    }

    public function exceeded(string $tenantId): ?JsonResponse
    {
        $limit = $this->limit($tenantId);

        if ($limit === null) {
            return null;
        }

        $used = $this->used($tenantId);

        if ($used < $limit) {
            return null;
        }

        $resets = $this->resetsAt();
        $retry = max(1, (int) Carbon::now()->diffInSeconds($resets, true));

        return new JsonResponse([
            'error' => self::CODE,
            'code' => self::CODE,
            'message' => 'Tu agencia ya usó las '.number_format($limit, 0, '.', ' ').' llamadas a la API que incluye su plan este mes. Se renuevan el '.$resets->format('d/m/Y').' o al mejorar el plan.',
            'correlation_id' => AssignCorrelationId::current(),
            'details' => ['limit' => $limit, 'used' => $used, 'resets_at' => $resets->toIso8601String()],
        ], 429, $this->headers($limit, $used) + ['Retry-After' => (string) $retry]);
    }

    public function hit(string $tenantId, string $keyId): void
    {
        $now = Carbon::now(self::ZONE);
        $left = max(1, (int) $now->diffInSeconds($now->copy()->endOfDay(), true));

        try {
            $this->counter->hit($tenantId, $keyId, self::day(), $left + self::TENANT_GRACE_DAYS * 86400, $left + self::KEY_KEEP_DAYS * 86400);
        } catch (Throwable $e) {
            report($e);
            UsageMeter::record($tenantId, self::METRIC);
            Cache::forget($this->storedKey($tenantId));
        }
    }

    public function headers(?int $limit, int $used): array
    {
        return $limit === null ? [] : [
            'X-Quota-Limit' => (string) $limit,
            'X-Quota-Remaining' => (string) max(0, $limit - $used),
            'X-Quota-Reset' => (string) $this->resetsAt()->getTimestamp(),
        ];
    }

    public function forget(string $tenantId): void
    {
        Cache::forget("api-quota:limit:{$tenantId}");
        Cache::forget($this->storedKey($tenantId));
    }

    public function flush(): int
    {
        $db = DB::connection('pgsql_platform');
        $moved = 0;

        for ($offset = self::TENANT_GRACE_DAYS; $offset >= 0; $offset--) {
            $date = Carbon::now(self::ZONE)->subDays($offset);

            foreach ($this->counter->pending($date->format('Ymd')) as $tenantId => $value) {
                $db->table('usage_events')->insert(['tenant_id' => $tenantId, 'metric' => self::METRIC, 'day' => $date->toDateString(), 'value' => $value]);
                $this->counter->consume((string) $tenantId, $date->format('Ymd'), $value);
                Cache::forget($this->storedKey((string) $tenantId));
                $moved += $value;
            }
        }

        return $moved;
    }

    public static function day(?Carbon $at = null): string
    {
        return ($at ?? Carbon::now())->copy()->timezone(self::ZONE)->format('Ymd');
    }

    public static function monthDays(): array
    {
        $today = Carbon::now(self::ZONE);
        $day = $today->copy()->startOfMonth();
        $days = [];

        while ($day->lessThanOrEqualTo($today)) {
            $days[] = $day->format('Ymd');
            $day->addDay();
        }

        return $days;
    }

    private function stored(string $tenantId): int
    {
        return (int) Cache::remember($this->storedKey($tenantId), now()->addMinute(), fn (): int => UsageMeter::used($tenantId, self::METRIC, withMonthly: true));
    }

    private function live(string $tenantId, array $days): int
    {
        try {
            return $this->counter->tenant($tenantId, $days);
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    private function storedKey(string $tenantId): string
    {
        return "api-quota:stored:{$tenantId}:".Carbon::now(self::ZONE)->format('Ym');
    }

    private function resetsAt(): Carbon
    {
        return Carbon::now(self::ZONE)->startOfMonth()->addMonth();
    }
}
