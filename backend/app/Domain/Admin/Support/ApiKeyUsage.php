<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

final class ApiKeyUsage
{
    public const DAYS = 30;

    public function __construct(private readonly ApiCallCounter $counter) {}

    public function rejected(string $keyId): void
    {
        $key = "apikey:{$keyId}:429:".Carbon::now('UTC')->format('YmdH');
        Cache::add($key, 0, now()->addHours(25));
        Cache::increment($key);
    }

    public function summary(string $keyId): array
    {
        $now = Carbon::now('UTC');
        $rejected = 0;

        for ($hour = 0; $hour < 24; $hour++) {
            $rejected += (int) Cache::get("apikey:{$keyId}:429:".$now->copy()->subHours($hour)->format('YmdH'), 0);
        }

        return ['calls_30d' => $this->counter->key($keyId, $this->days()), 'rejected_24h' => $rejected];
    }

    public function month(string $keyId): int
    {
        return $this->counter->key($keyId, ApiQuota::monthDays());
    }

    public function today(string $keyId): int
    {
        return $this->counter->key($keyId, [ApiQuota::day()]);
    }

    private function days(): array
    {
        $today = Carbon::now(ApiQuota::ZONE);

        return array_map(fn (int $offset): string => $today->copy()->subDays($offset)->format('Ymd'), range(0, self::DAYS - 1));
    }
}
