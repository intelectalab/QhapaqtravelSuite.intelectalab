<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Growth\Assistant\AssistantWorkflow;
use App\Domain\Growth\CatalogImport\CatalogImports;
use App\Domain\Shared\Tenancy\Jobs\TenantAware;
use App\Domain\Shared\Tenancy\TenantDatabase;
use App\Domain\SiteTemplates\Actions\AiContent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

final class RunAiTask implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAware;

    public const ASSISTANT = 'asistente';

    public const IMPORT = 'importacion';

    public const CONTENT = 'contenido';

    public int $tries = 1;

    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public int $uniqueFor = 600;

    public function __construct(public readonly string $task, public readonly string $id)
    {
        $this->onQueue(GenerateAiImages::QUEUE);

        if (config('queue.default') === 'redis') {
            $this->onConnection(GenerateAiImages::CONNECTION);
        }
    }

    public function uniqueId(): string
    {
        return "{$this->tenantId}:{$this->task}:{$this->id}";
    }

    public function handle(): void
    {
        match ($this->task) {
            self::ASSISTANT => app(AssistantWorkflow::class)->run($this->id),
            self::IMPORT => app(CatalogImports::class)->run($this->id),
            default => app(AiContent::class)->runText($this->id),
        };
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->tenantId === null) {
            return;
        }

        app(TenantDatabase::class)->run($this->tenantId, fn () => match ($this->task) {
            self::ASSISTANT => app(AssistantWorkflow::class)->fail($this->id),
            self::IMPORT => app(CatalogImports::class)->fail($this->id),
            default => app(AiContent::class)->failText($this->id),
        });
    }
}
