<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\Data\AdapterResult;

interface TravelInventory extends HealthCheckable
{
    public function kinds(): array;

    public function search(array $criteria): array;

    public function find(string $provider, string $offerRef): ?array;

    public function hold(string $provider, string $offerRef): AdapterResult;

    public function issue(string $provider, string $offerRef, string $idempotencyKey, array $booking = []): AdapterResult;

    public function void(string $provider, string $reference): AdapterResult;

    public function cancel(string $provider, string $reference, bool $simulate = false): AdapterResult;

    public function booking(string $provider, string $reference): AdapterResult;
}
