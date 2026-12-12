<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

interface SnsMessageVerifier
{
    public function verify(array $envelope): bool;

    public function confirm(array $envelope): bool;
}
