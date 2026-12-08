<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Artisan;

final class RunDailyBackup implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const QUEUE = 'backups';

    public const CONNECTION = 'redis-backups';

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public readonly string $requestedBy)
    {
        $this->onQueue(self::QUEUE);

        if (config('queue.default') === 'redis') {
            $this->onConnection(self::CONNECTION);
        }
    }

    public function handle(): void
    {
        Artisan::call('backups:daily', ['--manual' => true, '--requested-by' => $this->requestedBy]);
    }
}
