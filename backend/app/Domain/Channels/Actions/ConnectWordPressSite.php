<?php

declare(strict_types=1);

namespace App\Domain\Channels\Actions;

use App\Domain\Channels\Support\WebIntegrationDirectory;
use App\Domain\Channels\Support\WidgetHosts;
use App\Domain\Channels\Support\WordPressPlugin;
use App\Domain\Integrations\Adapters\HttpSiteProbe;
use App\Domain\Integrations\Contracts\SiteProbe;
use App\Domain\Platform\Support\Entitlements;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;
use App\Http\Middleware\EnsureFeature;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ConnectWordPressSite
{
    private const FEATURE = 'module.ecommerce';

    public function __construct(
        private readonly TenantDatabase $tenants,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly SiteProbe $probe,
        private readonly Entitlements $entitlements,
        private readonly WebIntegrationDirectory $directory,
    ) {}

    public function connect(string $code, string $homeUrl, ?string $pluginVersion): array
    {
        $tenant = $this->tenant($code);
        $domain = $this->domain($homeUrl, $tenant);

        return $this->tenants->run($tenant, function () use ($domain, $pluginVersion, $homeUrl): array {
            $row = DB::table('channel_widget_domains')->where('domain', $domain)->first(['id', 'cms']);
            $now = now()->utc();

            if ($row === null) {
                DB::table('channel_widget_domains')->insert([
                    'domain' => $domain,
                    'cms' => WordPressPlugin::CMS,
                    'status' => 'pendiente',
                    'verify_token' => 'kipucontrol-verify='.Str::lower(Str::random(8)),
                    'plugin_version' => $pluginVersion,
                    'plugin_seen_at' => $now,
                ]);
                $this->audit->log('Dominio del widget', $domain, 'crear', null, 'pendiente', evidence: ['origin' => 'plugin', 'site' => $homeUrl, 'plugin_version' => $pluginVersion]);
            } else {
                DB::table('channel_widget_domains')->where('id', $row->id)->update([
                    'cms' => $row->cms ?: WordPressPlugin::CMS,
                    'plugin_version' => $pluginVersion,
                    'plugin_seen_at' => $now,
                ]);
            }

            return $this->setup($domain);
        });
    }

    public function verify(string $code, string $homeUrl): array
    {
        $tenant = $this->tenant($code);
        $domain = $this->domain($homeUrl, $tenant);
        $row = $this->tenants->run($tenant, fn () => DB::table('channel_widget_domains')->where('domain', $domain)->first(['id', 'domain', 'status', 'verify_token', 'verified_at']));

        if ($row === null) {
            throw ApiException::conflict('WP_NOT_CONNECTED', 'Este sitio todavía no está conectado. Guarda la clave en el plugin para conectarlo.');
        }

        if ($row->status === 'verificado') {
            return ['domain' => $domain, 'status' => 'verificado', 'verified_at' => $row->verified_at, 'message' => null];
        }

        $found = $this->probe->wordpressToken($homeUrl);

        if ($found === null || ! hash_equals((string) $row->verify_token, $found)) {
            return [
                'domain' => $domain,
                'status' => 'pendiente',
                'verified_at' => null,
                'message' => $found === null
                    ? 'No pudimos leer la verificación en '.rtrim($homeUrl, '/').'/?rest_route='.HttpSiteProbe::ROUTE.'. Revisa que el sitio esté publicado y que ningún plugin de seguridad bloquee la API REST de WordPress.'
                    : 'El sitio respondió con otro token. Vuelve a guardar la clave en el plugin para actualizarlo.',
            ];
        }

        return $this->tenants->run($tenant, function () use ($row, $domain, $homeUrl): array {
            $now = now()->utc();
            $updated = DB::table('channel_widget_domains')->where('id', $row->id)->where('status', 'pendiente')->update([
                'status' => 'verificado',
                'verified_at' => $now,
                'verify_method' => 'plugin',
                'updated_at' => $now,
            ]);

            if ($updated > 0) {
                $this->audit->log('Dominio del widget', $domain, 'verificar', 'pendiente', 'verificado', evidence: ['txt' => $row->verify_token, 'origin' => 'plugin', 'site' => $homeUrl]);
            }

            return ['domain' => $domain, 'status' => 'verificado', 'verified_at' => $now->toIso8601String(), 'message' => null];
        });
    }

    private function tenant(string $code): string
    {
        $secret = WordPressPlugin::secretOf($code);
        $tenant = $secret === null ? null : DB::selectOne('select app_resolve_wordpress_key(?) as tenant_id', [WordPressPlugin::hash($secret)])?->tenant_id;

        if ($tenant === null) {
            throw ApiException::unauthorized('WP_KEY_INVALID', 'La clave de conexión no es válida o fue revocada. Genera una nueva en Canales › Integración web.');
        }

        if (! $this->entitlements->enabled((string) $tenant, self::FEATURE)) {
            throw ApiException::forbidden(EnsureFeature::CODE, 'El plan de la agencia no incluye '.$this->entitlements->label(self::FEATURE).'.');
        }

        return (string) $tenant;
    }

    private function domain(string $homeUrl, string $tenant): string
    {
        $domain = WordPressPlugin::domainOf($homeUrl);

        if ($domain === null) {
            throw ApiException::unprocessable('WP_SITE_URL_INVALID', 'La dirección del sitio no es válida. El widget necesita un dominio público, no una IP ni localhost.', ['site_url' => ['La dirección del sitio no es válida.']]);
        }

        $owner = DB::selectOne('select app_widget_domain_owner(?) as tenant_id', [$domain])?->tenant_id;

        if ($owner !== null && (string) $owner !== $tenant) {
            throw ApiException::conflict('WP_DOMAIN_TAKEN', 'Ese dominio ya está verificado por otra agencia. Escríbenos a soporte si es tuyo.');
        }

        return $domain;
    }

    private function setup(string $domain): array
    {
        $config = DB::table('channel_widget_config')->first(['public_key']);
        $row = DB::table('channel_widget_domains')->where('domain', $domain)->first(['domain', 'status', 'verify_token', 'verified_at']);
        $tenant = $this->context->tenant();
        $cdn = WidgetHosts::cdn();

        return [
            'product' => ProductName::current()->name(),
            'agency' => (string) $tenant->commercial_name,
            'public_key' => $config?->public_key,
            'script' => $cdn.'/kipucontrol-widget.js',
            'button_script' => $cdn.'/kipucontrol.js',
            'host' => WidgetHosts::host((string) $tenant->subdomain),
            'defaults' => $this->directory->defaults(),
            'products' => $this->directory->publishedProducts()->all(),
            'categories' => $this->directory->categories()->all(),
            'domain' => ['domain' => $row?->domain, 'status' => $row?->status, 'token' => $row?->verify_token, 'verified_at' => $row?->verified_at],
            'latest_version' => WordPressPlugin::manifest()['version'] ?? null,
            'synced_at' => now()->utc()->toIso8601String(),
        ];
    }
}
