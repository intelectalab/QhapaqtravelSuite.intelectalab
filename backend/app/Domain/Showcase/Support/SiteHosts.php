<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Support;

use Illuminate\Support\Facades\DB;

final class SiteHosts
{
    public const ACTIVE = ['activo', 'prueba'];

    private const SECOND_LEVEL = ['com', 'org', 'net', 'gob', 'edu', 'nom', 'mil', 'co', 'ac', 'or', 'ne', 'go'];

    public static function domain(): string
    {
        return mb_strtolower(trim((string) config('sites.domain')));
    }

    public static function reservedList(): array
    {
        return array_values(array_unique(array_map(fn ($value): string => mb_strtolower(trim((string) $value)), [...(array) config('sites.reserved_subdomains'), 'sites'])));
    }

    public static function reserved(string $subdomain): bool
    {
        return in_array(mb_strtolower(trim($subdomain)), self::reservedList(), true);
    }

    public static function normalize(string $raw): string
    {
        return mb_strtolower(rtrim(trim(explode(':', explode(',', $raw)[0])[0]), '.'));
    }

    public static function subdomainOf(string $host): ?string
    {
        $domain = self::domain();

        if ($domain === '' || ! str_ends_with($host, '.'.$domain)) {
            return null;
        }

        $label = substr($host, 0, -strlen('.'.$domain));

        return $label !== '' && ! str_contains($label, '.') && ! self::reserved($label) ? $label : null;
    }

    public static function platformHost(string $host): bool
    {
        $domain = self::domain();

        return $host === $domain || ($domain !== '' && str_ends_with($host, '.'.$domain));
    }

    public static function apex(string $host): bool
    {
        $labels = explode('.', $host);
        $count = count($labels);

        return $count === 2 || ($count === 3 && strlen($labels[2]) === 2 && in_array($labels[1], self::SECOND_LEVEL, true));
    }

    public static function verifyRecord(): string
    {
        return '_'.ltrim(trim((string) config('sites.verify_record')) ?: '_kipucontrol-verify', '_');
    }

    public static function verifyName(string $host): string
    {
        return self::verifyRecord().'.'.$host;
    }

    public static function verifyValue(string $token): string
    {
        return ltrim(self::verifyRecord(), '_').'='.$token;
    }

    public static function cnameTarget(): string
    {
        $target = mb_strtolower(trim((string) config('sites.cname_target')));

        return $target !== '' ? $target : 'sites.'.self::domain();
    }

    public static function records(string $host, string $token): array
    {
        $ip = trim((string) config('sites.public_ip'));
        $point = self::apex($host)
            ? ['type' => $ip !== '' ? 'A' : 'ALIAS', 'name' => $host, 'value' => $ip !== '' ? $ip : self::cnameTarget(), 'role' => 'apuntar']
            : ['type' => 'CNAME', 'name' => $host, 'value' => self::cnameTarget(), 'role' => 'apuntar'];

        return [
            ['type' => 'TXT', 'name' => self::verifyName($host), 'value' => self::verifyValue($token), 'role' => 'verificar'],
            $point,
        ];
    }

    public function resolve(string $raw): ?array
    {
        $host = self::normalize($raw);

        if ($host === '' || preg_match('/^[a-z0-9.-]+$/', $host) !== 1) {
            return null;
        }

        $db = DB::connection('pgsql_platform');
        $subdomain = self::subdomainOf($host);

        if ($subdomain !== null) {
            $tenant = $db->table('tenants')->where('subdomain', $subdomain)->whereIn('status', self::ACTIVE)->first(['id', 'subdomain']);

            return $tenant ? self::found($tenant->id, $tenant->subdomain, 'principal', 'subdominio') : null;
        }

        if (self::platformHost($host)) {
            return null;
        }

        $tenant = $db->table('tenants')->where('custom_domain', $host)->whereIn('status', self::ACTIVE)->first(['id', 'subdomain']);

        if ($tenant) {
            return self::found($tenant->id, $tenant->subdomain, 'principal', 'propio');
        }

        $domain = $db->table('cms_site_domains as d')->join('tenants as t', 't.id', '=', 'd.tenant_id')
            ->where('d.host', $host)->where('d.status', 'verificado')->whereIn('t.status', self::ACTIVE)
            ->first(['t.id', 't.subdomain', 'd.purpose']);

        return $domain ? self::found($domain->id, $domain->subdomain, (string) $domain->purpose, 'propio') : null;
    }

    private static function found(mixed $tenantId, mixed $subdomain, string $purpose, string $kind): array
    {
        return ['tenant_id' => (string) $tenantId, 'subdomain' => (string) $subdomain, 'purpose' => $purpose, 'kind' => $kind];
    }
}
