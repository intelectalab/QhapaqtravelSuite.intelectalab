<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Fake;

use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Showcase\Contracts\DomainProvisioner;
use App\Domain\Showcase\Support\SiteHosts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class FakeDomainProvisioner implements DomainProvisioner
{
    public function verify(string $host, string $token): array
    {
        IntegrationReadiness::refuse('domains');

        if (Str::endsWith($host, ['.invalid', '.test']) || Str::startsWith($host, 'sin-dns.')) {
            return ['ok' => false, 'error' => 'No encontramos el registro TXT '.SiteHosts::verifyName($host).' con el valor '.SiteHosts::verifyValue($token).'. Si ya lo creaste, espera a que se propague.'];
        }

        return ['ok' => true, 'error' => null];
    }

    public function issueCertificate(string $host): array
    {
        IntegrationReadiness::refuse('domains');

        return ['ok' => true, 'expires_at' => Carbon::now()->addDays(90)->toIso8601String(), 'error' => null];
    }
}
