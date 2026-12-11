<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use App\Domain\Platform\Support\PlatformSettings;

final class CrawlerPolicy
{
    public const KEY = 'landing_crawlers';

    public const TRAINING_CRAWLERS = ['GPTBot', 'Google-Extended', 'CCBot', 'anthropic-ai', 'ClaudeBot', 'Applebot-Extended', 'Bytespider', 'meta-externalagent'];

    public const ANSWER_CRAWLERS = ['OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'Claude-SearchBot', 'Claude-User'];

    public function allowsTraining(): bool
    {
        return (PlatformSettings::read(self::KEY)['allow_ai_training'] ?? false) === true;
    }

    public function public(): array
    {
        return [
            'allow_ai_training' => $this->allowsTraining(),
            'training_crawlers' => self::TRAINING_CRAWLERS,
            'answer_crawlers' => self::ANSWER_CRAWLERS,
        ];
    }

    public function summary(): array
    {
        $raw = PlatformSettings::read(self::KEY);

        return [...$this->public(), 'updated_at' => $raw['updated_at'] ?? null];
    }

    public function store(bool $allow, string $actorId): void
    {
        PlatformSettings::write(self::KEY, [...PlatformSettings::read(self::KEY), 'allow_ai_training' => $allow, 'updated_at' => now()->utc()->toIso8601String()], $actorId);
    }
}
