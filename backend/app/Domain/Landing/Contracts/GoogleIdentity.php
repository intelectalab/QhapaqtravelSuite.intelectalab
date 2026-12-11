<?php

declare(strict_types=1);

namespace App\Domain\Landing\Contracts;

interface GoogleIdentity
{
    public function authorizationUrl(string $clientId, string $redirectUri, string $state, string $nonce): string;

    public function exchange(string $code, string $clientId, string $clientSecret, string $redirectUri, string $nonce): array;
}
