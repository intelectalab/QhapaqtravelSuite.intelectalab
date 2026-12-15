<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Fake;

use App\Domain\Integrations\Contracts\SiteProbe;

final class FakeSiteProbe implements SiteProbe
{
    private array $tokens = [];

    public array $probed = [];

    public function put(string $homeUrl, ?string $token): self
    {
        $this->tokens[self::key($homeUrl)] = $token;

        return $this;
    }

    public function wordpressToken(string $homeUrl): ?string
    {
        $this->probed[] = self::key($homeUrl);

        return $this->tokens[self::key($homeUrl)] ?? null;
    }

    private static function key(string $homeUrl): string
    {
        return mb_strtolower(rtrim($homeUrl, '/'));
    }
}
