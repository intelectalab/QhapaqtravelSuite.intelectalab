<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

interface LandingChat extends HealthCheckable
{
    public function reply(array $conversation, array $knowledge): array;

    public function provider(): string;
}
