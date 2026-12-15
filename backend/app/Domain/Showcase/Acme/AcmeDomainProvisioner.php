<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Acme;

use App\Domain\Integrations\Contracts\DnsResolver;
use App\Domain\Showcase\Contracts\DomainProvisioner;
use App\Domain\Showcase\Support\SiteHosts;

final class AcmeDomainProvisioner implements DomainProvisioner
{
    public function __construct(private readonly DnsResolver $dns, private readonly AcmeClient $client) {}

    public function verify(string $host, string $token): array
    {
        $expected = self::normalize(SiteHosts::verifyValue($token));

        foreach ($this->dns->txt(SiteHosts::verifyName($host)) as $value) {
            if (self::normalize((string) $value) === $expected) {
                return ['ok' => true, 'error' => null];
            }
        }

        return ['ok' => false, 'error' => 'No encontramos el registro TXT '.SiteHosts::verifyName($host).' con el valor '.SiteHosts::verifyValue($token).'. Si ya lo creaste, espera a que se propague.'];
    }

    public function issueCertificate(string $host): array
    {
        try {
            return ['ok' => true, 'expires_at' => $this->client->issue($host)->toIso8601String(), 'error' => null];
        } catch (AcmeException $e) {
            return ['ok' => false, 'expires_at' => null, 'error' => $e->getMessage()];
        }
    }

    private static function normalize(string $value): string
    {
        return mb_strtolower(trim(str_replace(['"', ' '], '', $value)));
    }
}
