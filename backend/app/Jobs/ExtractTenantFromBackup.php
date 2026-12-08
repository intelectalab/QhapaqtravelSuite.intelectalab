<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Platform\Backups\RestoreRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class ExtractTenantFromBackup implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public readonly string $rowId, private readonly ?string $privateKey = null)
    {
        $this->onQueue(RunDailyBackup::QUEUE);

        if (config('queue.default') === 'redis') {
            $this->onConnection(RunDailyBackup::CONNECTION);
        }
    }

    public function handle(RestoreRunner $runner): void
    {
        $runner->extract($this->rowId, $this->privateKey);
    }
}
