<?php

use App\Domain\Showcase\Support\SiteHosts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    lockShowcase();
    config(['sites.domain' => 'kipucontrol.test', 'sites.public_ip' => '', 'sites.cname_target' => '']);
});

function hostDomain(string $host, string $status, string $purpose = 'principal'): void
{
    withinTenant(tenantA(), fn () => DB::table('cms_site_domains')->insert(['id' => (string) Str::uuid7(), 'host' => $host, 'purpose' => $purpose, 'status' => $status, 'verify_token' => 'tok'.Str::lower(Str::random(20)), 'ssl_status' => 'pendiente', 'verified_at' => $status === 'verificado' ? now() : null]));
}

it('el subdominio de la agencia resuelve su sitio y el dominio de la plataforma o www no son agencias', function () {
    $subdomain = (string) tenantA()->subdomain;

    $this->getJson('/api/v1/public/site-host?host='.strtoupper($subdomain).'.kipucontrol.test:443')->assertOk()
        ->assertJsonPath('data.subdomain', $subdomain)->assertJsonPath('data.kind', 'subdominio')->assertJsonPath('data.purpose', 'principal');

    foreach (['kipucontrol.test', 'www.kipucontrol.test', 'api.kipucontrol.test', 'sites.kipucontrol.test', "x.{$subdomain}.kipucontrol.test", 'no-existe-'.Str::lower(Str::random(6)).'.kipucontrol.test', 'otro-sitio.example.org', '', 'host con espacios'] as $host) {
        expect($this->getJson('/api/v1/public/site-host?host='.urlencode($host)))->toBeApiError(404, null);
    }
});

it('un dominio propio verificado resuelve la agencia con su uso; pendiente o retirado no', function () {
    $verified = 'blog.andes-'.Str::lower(Str::random(6)).'.pe';
    $pending = 'www.pendiente-'.Str::lower(Str::random(6)).'.pe';
    hostDomain($verified, 'verificado', 'blog');
    hostDomain($pending, 'pendiente_dns');

    withPlatformSeeingTenant(function () use ($verified, $pending): void {
        $this->getJson("/api/v1/public/site-host?host={$verified}")->assertOk()
            ->assertJsonPath('data.subdomain', (string) tenantA()->subdomain)->assertJsonPath('data.kind', 'propio')->assertJsonPath('data.purpose', 'blog');
        expect($this->getJson("/api/v1/public/site-host?host={$pending}"))->toBeApiError(404, null);

        $this->withHeader('X-Forwarded-Host', $verified)->getJson('/api/v1/public/site')->assertOk();
        expect($this->withHeader('X-Forwarded-Host', $pending)->getJson('/api/v1/public/site'))->toBeApiError(404, null);
    });
});

it('las dos formas funcionan a la vez para la misma agencia', function () {
    $own = 'www.andes-'.Str::lower(Str::random(6)).'.com.pe';
    hostDomain($own, 'verificado');
    $sub = (string) tenantA()->subdomain.'.kipucontrol.test';

    $bySub = withPlatformSeeingTenant(fn () => $this->withHeader('X-Forwarded-Host', $sub)->getJson('/api/v1/public/site')->assertOk()->json('data'));
    $byOwn = withPlatformSeeingTenant(fn () => $this->withHeader('X-Forwarded-Host', $own)->getJson('/api/v1/public/site')->assertOk()->json('data'));

    expect($byOwn)->toEqual($bySub);
});

it('las instrucciones de DNS separan tipo, nombre y valor, y un dominio raíz usa A o ALIAS en lugar de CNAME', function () {
    expect(SiteHosts::records('www.miagencia.pe', 'abc123'))->toBe([
        ['type' => 'TXT', 'name' => '_kipucontrol-verify.www.miagencia.pe', 'value' => 'kipucontrol-verify=abc123', 'role' => 'verificar'],
        ['type' => 'CNAME', 'name' => 'www.miagencia.pe', 'value' => 'sites.kipucontrol.test', 'role' => 'apuntar'],
    ])
        ->and(SiteHosts::records('miagencia.com.pe', 'abc123')[1])->toMatchArray(['type' => 'ALIAS', 'value' => 'sites.kipucontrol.test'])
        ->and(SiteHosts::apex('miagencia.pe'))->toBeTrue()
        ->and(SiteHosts::apex('tours.miagencia.pe'))->toBeFalse();

    config(['sites.public_ip' => '203.0.113.10', 'sites.verify_record' => '_mi-marca', 'sites.cname_target' => 'sitios.mimarca.com']);

    expect(SiteHosts::records('miagencia.pe', 't1'))->toBe([
        ['type' => 'TXT', 'name' => '_mi-marca.miagencia.pe', 'value' => 'mi-marca=t1', 'role' => 'verificar'],
        ['type' => 'A', 'name' => 'miagencia.pe', 'value' => '203.0.113.10', 'role' => 'apuntar'],
    ])->and(SiteHosts::records('www.miagencia.pe', 't1')[1]['value'])->toBe('sitios.mimarca.com');
});

it('la pantalla de dominios trae el subdominio de la plataforma, la espera del DNS y el estado del proveedor', function () {
    actingAsSeed('U02');
    hostDomain('reservas-'.Str::lower(Str::random(6)).'.example.com', 'pendiente_dns');

    $data = $this->getJson('/api/v1/cms/domains')->assertOk()->json('data');
    $pending = collect($data['items'])->firstWhere('status', 'pendiente_dns');

    expect($data)->toMatchArray(['platform_host' => tenantA()->subdomain.'.kipucontrol.test', 'dns_wait_hours' => 72, 'check_every_minutes' => 10, 'renew_days' => 30, 'provider_ready' => true])
        ->and($pending['dns_deadline'])->not->toBeNull()
        ->and(collect($pending['dns'])->pluck('role')->all())->toBe(['verificar', 'apuntar']);
});

it('un subdominio reservado no se puede tomar al crear ni al editar una agencia', function () {
    actingAsPlatform();

    expect($this->postJson('/api/v1/platform/tenants/validate-step', ['subdomain' => 'www']))->toBeApiError(422, 'TEN-BR-08')
        ->and($this->postJson('/api/v1/platform/tenants/validate-step', ['subdomain' => 'api']))->toBeApiError(422, 'TEN-BR-08')
        ->and(SiteHosts::reserved('WWW'))->toBeTrue()
        ->and(SiteHosts::reserved('andes'))->toBeFalse();
    $this->postJson('/api/v1/platform/tenants/validate-step', ['subdomain' => 'agencia-'.Str::lower(Str::random(5))])->assertOk();
});

it('agregar como dominio propio un host de la plataforma se rechaza', function () {
    actingAsSeed('U02');

    expect($this->postJson('/api/v1/cms/domains', ['host' => 'tienda.kipucontrol.test']))->toBeApiError(422, 'VT-11')
        ->and($this->postJson('/api/v1/cms/domains', ['host' => 'kipucontrol.test']))->toBeApiError(422, 'VT-11');
});
