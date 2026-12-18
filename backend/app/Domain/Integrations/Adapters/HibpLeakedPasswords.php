<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Integrations\Contracts\LeakedPasswords;
use Illuminate\Http\Client\Factory;
use Illuminate\Validation\NotPwnedVerifier;

final class HibpLeakedPasswords implements LeakedPasswords
{
    private const TIMEOUT_SECONDS = 4;

    public function __construct(private readonly Factory $http) {}

    public function isLeaked(string $password): bool
    {
        return ! (new NotPwnedVerifier($this->http, self::TIMEOUT_SECONDS))->verify(['value' => $password, 'threshold' => 0]);
    }
}
