<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Contracts;

interface DomainProvisioner
{
    public function verify(string $host, string $token): array;

    public function issueCertificate(string $host): array;
}
