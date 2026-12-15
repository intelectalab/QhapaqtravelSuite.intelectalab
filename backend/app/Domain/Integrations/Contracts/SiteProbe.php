<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

interface SiteProbe
{
    public function wordpressToken(string $homeUrl): ?string;
}
