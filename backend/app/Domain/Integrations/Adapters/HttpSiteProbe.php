<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Integrations\Contracts\SiteProbe;
use Illuminate\Support\Facades\Http;
use Throwable;

final class HttpSiteProbe implements SiteProbe
{
    public const ROUTE = '/kipucontrol/v1/verificacion';

    public function wordpressToken(string $homeUrl): ?string
    {
        $parts = parse_url($homeUrl);
        $scheme = mb_strtolower((string) ($parts['scheme'] ?? ''));
        $host = mb_strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $ip = self::publicAddress($host);

        if ($ip === null) {
            return null;
        }

        try {
            $response = Http::timeout(8)->connectTimeout(4)->withoutRedirecting()->acceptJson()
                ->withUserAgent('KipuControlDomainCheck/1.0')
                ->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]]])
                ->get(rtrim($homeUrl, '/').'/', ['rest_route' => self::ROUTE]);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful() || strlen($response->body()) > 2048) {
            return null;
        }

        $token = $response->json('token');

        return is_string($token) && $token !== '' && strlen($token) <= 80 ? $token : null;
    }

    private static function publicAddress(string $host): ?string
    {
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return null;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return null;
            }
        }

        return $ips[0] ?? null;
    }
}
