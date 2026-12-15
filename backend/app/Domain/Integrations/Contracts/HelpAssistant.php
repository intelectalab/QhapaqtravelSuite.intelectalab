<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\Data\AiCompletion;

interface HelpAssistant extends HealthCheckable
{
    public function answer(string $question, array $articles): AiCompletion;

    public function provider(): string;
}
