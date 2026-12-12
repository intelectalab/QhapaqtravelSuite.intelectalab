<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use Illuminate\Support\Facades\Redis;

final class RedisApiCallCounter implements ApiCallCounter
{
    public function hit(string $tenantId, string $keyId, string $day, int $tenantTtl, int $keyTtl): int
    {
        $tenantKey = self::tenantKey($tenantId, $day);
        $keyKey = self::keyKey($keyId, $day);
        $index = self::index($day);

        $results = $this->redis()->transaction(function (mixed $redis) use ($tenantKey, $keyKey, $index, $tenantId, $tenantTtl, $keyTtl): void {
            $redis->incrBy($tenantKey, 1);
            $redis->expire($tenantKey, $tenantTtl);
            $redis->incrBy($keyKey, 1);
            $redis->expire($keyKey, $keyTtl);
            $redis->sAdd($index, $tenantId);
            $redis->expire($index, $tenantTtl);
        });

        return (int) ($results[0] ?? 0);
    }

    public function tenant(string $tenantId, array $days): int
    {
        return $this->sum(array_map(fn (string $day): string => self::tenantKey($tenantId, $day), $days));
    }

    public function key(string $keyId, array $days): int
    {
        return $this->sum(array_map(fn (string $day): string => self::keyKey($keyId, $day), $days));
    }

    public function pending(string $day): array
    {
        $tenants = array_values(array_map('strval', (array) $this->redis()->sMembers(self::index($day))));

        if ($tenants === []) {
            return [];
        }

        $values = (array) $this->redis()->mget(array_map(fn (string $tenantId): string => self::tenantKey($tenantId, $day), $tenants));
        $pending = [];

        foreach ($tenants as $position => $tenantId) {
            $value = (int) ($values[$position] ?? 0);

            if ($value > 0) {
                $pending[$tenantId] = $value;
            }
        }

        return $pending;
    }

    public function consume(string $tenantId, string $day, int $value): void
    {
        if ($value > 0) {
            $this->redis()->decrBy(self::tenantKey($tenantId, $day), $value);
        }
    }

    public static function tenantKey(string $tenantId, string $day): string
    {
        return self::prefix()."usage:{$tenantId}:".ApiQuota::METRIC.":{$day}";
    }

    public static function keyKey(string $keyId, string $day): string
    {
        return self::prefix()."apikey:{$keyId}:calls:{$day}";
    }

    private static function index(string $day): string
    {
        return self::prefix().'usage:'.ApiQuota::METRIC.":tenants:{$day}";
    }

    private static function prefix(): string
    {
        return (string) config('cache.prefix');
    }

    private function sum(array $keys): int
    {
        if ($keys === []) {
            return 0;
        }

        return (int) array_sum(array_map('intval', (array) $this->redis()->mget(array_values($keys))));
    }

    private function redis(): mixed
    {
        return Redis::connection((string) config('cache.stores.redis.connection', 'cache'));
    }
}
