<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

interface LeakedPasswords
{
    public function isLeaked(string $password): bool;
}
