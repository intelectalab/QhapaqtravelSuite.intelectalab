<?php

declare(strict_types=1);

namespace App\Domain\Growth\Jobs;

use App\Domain\Growth\Ota\OtaAvailabilitySync;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class PushOtaAvailability implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public readonly string $tenantId, public readonly array $productIds)
    {
        $this->onQueue('integrations');
    }

    public function handle(OtaAvailabilitySync $sync, TenantDatabase $database, TenantContext $context): void
    {
        $previous = $context->id();

        try {
            $database->run($this->tenantId, fn (): array => $sync->push($this->productIds));
        } finally {
            $previous === null ? $context->clear() : $context->set($previous);
        }
    }
}
