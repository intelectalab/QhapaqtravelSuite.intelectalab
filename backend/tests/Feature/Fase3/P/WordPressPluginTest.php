<?php

use App\Domain\Channels\Support\WordPressPlugin;
use App\Domain\Integrations\Contracts\SiteProbe;
use App\Domain\Integrations\Fake\FakeSiteProbe;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

const WP_SITE = 'https://reservas.cuscoaventura.pe';

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
});

function wpProbe(): FakeSiteProbe
{
    $probe = app(SiteProbe::class);
    assert($probe instanceof FakeSiteProbe);

    return $probe;
}

function wpNewKey(): string
{
    actingAsSeed('U01');

    return (string) test()->postJson('/api/v1/channels/widget/wordpress/key', [], critical())->assertCreated()->json('data.code');
}

function wpConnect(string $code, string $site = WP_SITE): TestResponse
{
    return test()->postJson('/api/v1/public/wordpress/connect', ['site_url' => $site, 'plugin_version' => '1.0.0'], ['Authorization' => "Bearer {$code}", 'Accept' => 'application/json']);
}

function wpVerify(string $code, string $site = WP_SITE): TestResponse
{
    return test()->postJson('/api/v1/public/wordpress/verify', ['site_url' => $site], ['Authorization' => "Bearer {$code}", 'Accept' => 'application/json']);
}

function wpDomain(string $domain = 'reservas.cuscoaventura.pe'): ?object
{
    return withinTenant(tenantA(), fn () => DB::table('channel_widget_domains')->where('domain', $domain)->first());
}

function wpWidgetDate(string $slug): string
{
    foreach (['2026-11', '2026-12', '2027-01'] as $month) {
        foreach (test()->getJson("/api/v1/public/products/{$slug}/calendar?mes={$month}&viajeros=2", siteOf())->assertOk()->json('data.days') as $day) {
            if ($day['sellable']) {
                return $day['date'];
            }
        }
    }

    throw new RuntimeException("Sin fechas vendibles para {$slug}");
}

it('la agencia genera la clave de WordPress, la ve una sola vez y queda auditada', function () {
    $code = wpNewKey();
    $secret = (string) WordPressPlugin::secretOf($code);
    $api = base64_decode(strtr(explode('.', $code)[1], '-_', '+/'));

    expect($code)->toStartWith('wpk1.')
        ->and($secret)->toHaveLength(40)
        ->and($api)->toBe(rtrim((string) config('app.url'), '/').'/api/v1');

    $overview = $this->getJson('/api/v1/channels/widget')->assertOk();
    expect($overview->json('data.wordpress.key.hint'))->toBe(substr($secret, -4))
        ->and($overview->json('data.wordpress.key.created_by'))->not->toBeNull()
        ->and($overview->json('data.wordpress.plugin.version'))->toBe(WordPressPlugin::manifest()['version'])
        ->and((string) $overview->getContent())->not->toContain($secret)
        ->and(withinTenant(tenantA(), fn () => DB::table('channel_widget_config')->value('plugin_key_hash')))->toBe(hash('sha256', $secret))
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity_id', 'clave_wordpress')->where('action', 'crear_clave')->exists()))->toBeTrue();

    $second = (string) $this->postJson('/api/v1/channels/widget/wordpress/key', [], critical())->assertCreated()->json('data.code');
    expect($second)->not->toBe($code);
    wpConnect($code)->assertStatus(401)->assertJsonPath('code', 'WP_KEY_INVALID');
    wpConnect($second)->assertOk();
});

it('ventas no puede generar ni revocar la clave de WordPress', function () {
    actingAsSeed('U03');

    expect($this->postJson('/api/v1/channels/widget/wordpress/key', [], critical()))->toBeApiError(403);
    expect($this->postJson('/api/v1/channels/widget/wordpress/key', [], critical())->json('required_permissions'))->toContain('channels.ecommerce.manage');
    expect($this->deleteJson('/api/v1/channels/widget/wordpress/key', [], critical())->json('required_permissions'))->toContain('channels.ecommerce.manage');
    expect($this->get('/api/v1/channels/widget/wordpress/plugin')->getStatusCode())->toBe(403);
});

it('el plugin se conecta, registra el dominio como WordPress y recibe la configuración del widget', function () {
    $code = wpNewKey();
    $publicKey = withinTenant(tenantA(), fn () => DB::table('channel_widget_config')->value('public_key'));

    $data = wpConnect($code)->assertOk()->json('data');

    expect($data['public_key'])->toBe($publicKey)
        ->and($data['product'])->toBe('KipuControl')
        ->and($data['script'])->toEndWith('/kipucontrol-widget.js')
        ->and($data['button_script'])->toEndWith('/kipucontrol.js')
        ->and($data['products'])->not->toBeEmpty()
        ->and($data['defaults'])->toHaveKeys(['product', 'mode', 'lang', 'currency', 'theme', 'radius', 'method'])
        ->and($data['domain'])->toMatchArray(['domain' => 'reservas.cuscoaventura.pe', 'status' => 'pendiente'])
        ->and($data['domain']['token'])->toStartWith('kipucontrol-verify=')
        ->and($data['latest_version'])->toBe(WordPressPlugin::manifest()['version']);

    $row = wpDomain();
    expect($row->cms)->toBe('WordPress')
        ->and($row->plugin_version)->toBe('1.0.0')
        ->and($row->plugin_seen_at)->not->toBeNull()
        ->and($row->created_by)->toBeNull();

    wpConnect($code)->assertOk();
    expect(withinTenant(tenantA(), fn () => DB::table('channel_widget_domains')->where('domain', 'reservas.cuscoaventura.pe')->count()))->toBe(1)
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity_id', 'reservas.cuscoaventura.pe')->where('action', 'crear')->count()))->toBe(1);

    actingAsSeed('U02');
    $sites = $this->getJson('/api/v1/channels/widget')->assertOk()->json('data.wordpress.sites');
    expect(collect($sites)->firstWhere('domain', 'reservas.cuscoaventura.pe'))->toMatchArray(['status' => 'pendiente', 'version' => '1.0.0', 'outdated' => false]);
});

it('el dominio se verifica solo cuando el sitio publica el token y desde ahí el widget responde y conserva la campaña', function () {
    $code = wpNewKey();
    $token = (string) wpConnect($code)->assertOk()->json('data.domain.token');
    $key = (string) withinTenant(tenantA(), fn () => DB::table('channel_widget_config')->value('public_key'));
    $product = withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('code', 'CUS-PKG-5D4N')->first(['code', 'slug']));
    $date = wpWidgetDate($product->slug);
    $handoff = fn () => $this->postJson('/api/v1/public/widget-handoffs', [
        'product' => $product->code, 'date' => $date, 'adults' => 2, 'currency' => 'USD', 'origin' => WP_SITE.'/tours/cusco',
        'attribution' => ['last' => ['utm_source' => 'facebook', 'utm_medium' => 'paid', 'utm_campaign' => 'wp-cusco-verano', 'referrer' => 'https://l.facebook.com/', 'landing' => '/tours/cusco']],
    ], ['X-KipuControl-Key' => $key, 'Origin' => WP_SITE, ...critical()]);

    $handoff()->assertForbidden()->assertJsonPath('code', 'WIDGET_ORIGIN_NOT_ALLOWED');

    wpProbe()->put(WP_SITE, $token);
    $verified = wpVerify($code)->assertOk()->json('data');

    expect($verified)->toMatchArray(['domain' => 'reservas.cuscoaventura.pe', 'status' => 'verificado', 'message' => null])
        ->and(wpProbe()->probed)->toBe([WP_SITE])
        ->and(wpDomain()->verify_method)->toBe('plugin')
        ->and(wpDomain()->verified_at)->not->toBeNull()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity_id', 'reservas.cuscoaventura.pe')->where('action', 'verificar')->exists()))->toBeTrue();

    $created = $handoff()->assertCreated()->json('data.code');
    $attribution = json_decode((string) withinTenant(tenantA(), fn () => DB::table('channel_widget_handoffs')->where('code', $created)->value('attribution')), true);
    expect($attribution['last'])->toMatchArray(['source' => 'facebook', 'medium' => 'paid', 'campaign' => 'wp-cusco-verano']);

    wpVerify($code)->assertOk()->assertJsonPath('data.status', 'verificado');
    expect(wpProbe()->probed)->toHaveCount(1);
});

it('si el sitio no responde o publica otro token, el dominio sigue pendiente y explica por qué', function () {
    $code = wpNewKey();
    wpConnect($code)->assertOk();

    $silent = wpVerify($code)->assertOk()->json('data');
    expect($silent['status'])->toBe('pendiente')
        ->and($silent['message'])->toContain('/?rest_route=/kipucontrol/v1/verificacion');

    wpProbe()->put(WP_SITE, 'kipucontrol-verify=otro0000');
    expect(wpVerify($code)->assertOk()->json('data.message'))->toContain('otro token')
        ->and(wpDomain()->status)->toBe('pendiente')
        ->and(wpDomain()->verify_method)->toBeNull();

    wpVerify($code, 'https://otro.cuscoaventura.pe')->assertStatus(409)->assertJsonPath('code', 'WP_NOT_CONNECTED');
});

it('rechaza claves mal formadas, revocadas y sitios sin dominio público', function () {
    wpConnect('pk_live_andes_1234')->assertStatus(401)->assertJsonPath('code', 'WP_KEY_INVALID');
    $this->postJson('/api/v1/public/wordpress/connect', ['site_url' => WP_SITE], ['Accept' => 'application/json'])->assertStatus(401);

    $code = wpNewKey();
    wpConnect($code, 'http://localhost:8080')->assertStatus(422)->assertJsonPath('code', 'WP_SITE_URL_INVALID');
    wpConnect($code, 'https://192.168.1.20')->assertStatus(422);
    $this->postJson('/api/v1/public/wordpress/connect', ['site_url' => 'no es una url'], ['Authorization' => "Bearer {$code}", 'Accept' => 'application/json'])->assertStatus(422);

    actingAsSeed('U02');
    $this->deleteJson('/api/v1/channels/widget/wordpress/key', [], critical())->assertOk()->assertJsonPath('data.revoked', true);
    expect($this->getJson('/api/v1/channels/widget')->json('data.wordpress.key'))->toBeNull()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity_id', 'clave_wordpress')->where('action', 'revocar_clave')->exists()))->toBeTrue();
    $this->deleteJson('/api/v1/channels/widget/wordpress/key', [], critical())->assertStatus(409)->assertJsonPath('code', 'WEB-BR-05');

    wpConnect($code)->assertStatus(401)->assertJsonPath('code', 'WP_KEY_INVALID');
});

it('un dominio ya verificado por otra agencia no se puede tomar con el plugin', function () {
    withinTenant(tenantB(), fn () => DB::table('channel_widget_domains')->insert([
        'domain' => 'reservas.cuscoaventura.pe', 'cms' => 'WordPress', 'status' => 'verificado', 'verify_token' => 'kipucontrol-verify=bbbb2222', 'verified_at' => now(), 'verify_method' => 'dns',
    ]));

    $code = wpNewKey();
    wpConnect($code)->assertStatus(409)->assertJsonPath('code', 'WP_DOMAIN_TAKEN');
    expect(wpDomain())->toBeNull();
});

it('la clave y los sitios de WordPress de una agencia no se ven desde otra', function () {
    $code = wpNewKey();
    wpConnect($code)->assertOk();

    actingAsTenantBAdmin();
    $other = $this->getJson('/api/v1/channels/widget')->assertOk();
    expect($other->json('data.wordpress.key'))->toBeNull()
        ->and(collect($other->json('data.wordpress.sites'))->pluck('domain'))->not->toContain('reservas.cuscoaventura.pe')
        ->and(collect($other->json('data.domains'))->pluck('domain'))->not->toContain('reservas.cuscoaventura.pe');
});

it('descarga el plugin empaquetado con su versión', function () {
    actingAsSeed('U02');
    $manifest = WordPressPlugin::manifest();
    $response = $this->get('/api/v1/channels/widget/wordpress/plugin');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/zip')
        ->and((string) $response->headers->get('Content-Disposition'))->toContain("kipucontrol-{$manifest['version']}.zip")
        ->and(hash('sha256', (string) $response->getContent()))->toBe($manifest['sha256']);

    $zip = new ZipArchive;
    $zip->open(WordPressPlugin::archive());
    $names = collect(range(0, $zip->numFiles - 1))->map(fn (int $index) => $zip->getNameIndex($index))->all();
    $main = (string) $zip->getFromName('kipucontrol/kipucontrol.php');
    $zip->close();

    expect($names)->toContain('kipucontrol/kipucontrol.php', 'kipucontrol/readme.txt', 'kipucontrol/blocks/widget/block.json', 'kipucontrol/assets/attribution.js')
        ->and($main)->toContain("Version:           {$manifest['version']}");
});
