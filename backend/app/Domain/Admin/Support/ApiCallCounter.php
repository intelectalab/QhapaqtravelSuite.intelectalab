<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

interface ApiCallCounter
{
    public function hit(string $tenantId, string $keyId, string $day, int $tenantTtl, int $keyTtl): int;

    public function tenant(string $tenantId, array $days): int;

    public function key(string $keyId, array $days): int;

    public function pending(string $day): array;

    public function consume(string $tenantId, string $day, int $value): void;
}
