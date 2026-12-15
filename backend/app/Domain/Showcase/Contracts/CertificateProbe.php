<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Contracts;

use App\Domain\Showcase\Acme\TlsCertificateProbe;
use Illuminate\Container\Attributes\Bind;

#[Bind(TlsCertificateProbe::class)]
interface CertificateProbe
{
    public function expiry(string $host): array;
}
