<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use Illuminate\Support\Facades\Cache;

final class CacheApiCallCounter implements ApiCallCounter
{
    public function hit(string $tenantId, string $keyId, string $day, int $tenantTtl, int $keyTtl): int
    {
        $tenantKey = $this->tenantKey($tenantId, $day);
        $keyKey = $this->keyKey($keyId, $day);
        Cache::add($tenantKey, 0, $tenantTtl);
        Cache::add($keyKey, 0, $keyTtl);
        $total = (int) Cache::increment($tenantKey);
        Cache::increment($keyKey);
        $index = $this->index($day);
        $tenants = (array) Cache::get($index, []);

        if (! in_array($tenantId, $tenants, true)) {
            Cache::put($index, [...$tenants, $tenantId], $tenantTtl);
        }

        return $total;
    }

    public function tenant(string $tenantId, array $days): int
    {
        return (int) array_sum(array_map(fn (string $day): int => (int) Cache::get($this->tenantKey($tenantId, $day), 0), $days));
    }

    public function key(string $keyId, array $days): int
    {
        return (int) array_sum(array_map(fn (string $day): int => (int) Cache::get($this->keyKey($keyId, $day), 0), $days));
    }

    public function pending(string $day): array
    {
        $pending = [];

        foreach ((array) Cache::get($this->index($day), []) as $tenantId) {
            $value = (int) Cache::get($this->tenantKey((string) $tenantId, $day), 0);

            if ($value > 0) {
                $pending[(string) $tenantId] = $value;
            }
        }

        return $pending;
    }

    public function consume(string $tenantId, string $day, int $value): void
    {
        if ($value > 0) {
            Cache::decrement($this->tenantKey($tenantId, $day), $value);
        }
    }

    private function tenantKey(string $tenantId, string $day): string
    {
        return "usage:{$tenantId}:".ApiQuota::METRIC.":{$day}";
    }

    private function keyKey(string $keyId, string $day): string
    {
        return "apikey:{$keyId}:calls:{$day}";
    }

    private function index(string $day): string
    {
        return 'usage:'.ApiQuota::METRIC.":tenants:{$day}";
    }
}
