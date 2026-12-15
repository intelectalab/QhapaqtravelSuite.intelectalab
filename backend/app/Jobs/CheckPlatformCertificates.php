<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Showcase\Acme\AcmeSettings;
use App\Domain\Showcase\Acme\CertificateHealth;
use App\Domain\Showcase\Contracts\CertificateProbe;
use App\Domain\Showcase\Support\SiteHosts;

final class CheckPlatformCertificates extends PlatformJob
{
    public const QUEUE = 'low';

    protected function run(): string
    {
        $domain = SiteHosts::domain();
        $parts = [];

        if (str_contains($domain, '.')) {
            $host = 'sites.'.$domain;
            $result = app(CertificateProbe::class)->expiry($host);
            app(AcmeSettings::class)->storeProbe([...$result, 'host' => $host, 'checked_at' => now()->toIso8601String()]);
            $parts[] = $result['ok'] ? 'Comodín vigente hasta '.substr((string) $result['expires_at'], 0, 10) : 'Comodín sin leer';
        }

        $issues = app(CertificateHealth::class)->issues();
        $parts[] = $issues === [] ? 'Certificados al día' : self::plural(count($issues), 'certificado con aviso', 'certificados con aviso');
        $summary = implode(' · ', $parts);

        return $issues === [] ? $summary : $this->warn($summary);
    }
}
