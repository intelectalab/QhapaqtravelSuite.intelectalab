<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Shared\Tenancy\Jobs\TenantAware;
use App\Domain\Shared\Tenancy\TenantDatabase;
use App\Domain\SiteTemplates\Actions\AiContent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

final class GenerateAiImages implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAware;

    public const QUEUE = 'ai';

    public const CONNECTION = 'redis-ai';

    public int $tries = 1;

    public int $timeout = 1200;

    public bool $failOnTimeout = true;

    public int $uniqueFor = 1200;

    public function __construct(public readonly string $jobId)
    {
        $this->onQueue(self::QUEUE);

        if (config('queue.default') === 'redis') {
            $this->onConnection(self::CONNECTION);
        }
    }

    public function uniqueId(): string
    {
        return "{$this->tenantId}:{$this->jobId}";
    }

    public function handle(AiContent $content): void
    {
        $content->drawImages($this->jobId);
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->tenantId === null) {
            return;
        }

        app(TenantDatabase::class)->run($this->tenantId, fn () => app(AiContent::class)->failImages($this->jobId));
    }
}
