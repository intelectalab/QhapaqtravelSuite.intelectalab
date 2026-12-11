<?php

use App\Domain\Documents\Support\AgencyLetterhead;
use App\Domain\Shared\Jobs\JobCatalog;
use App\Domain\Shared\Storage\SvgSanitizer;
use App\Domain\Site\Support\SiteDesign;
use App\Domain\Site\Support\SiteLogo;
use App\Domain\Site\Support\SiteNavDefaults;
use App\Jobs\PurgeSiteImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => lockPlatformBilling());

function a2Upload(string $name = 'logo.png', int $width = 400, int $height = 200): array
{
    return test()->post('/api/v1/admin/site-design/images', ['file' => UploadedFile::fake()->image($name, $width, $height)], ['Accept' => 'application/json'])->assertCreated()->json('data');
}

function a2PublishLogo(?string $light, ?string $dark = null): void
{
    $data = test()->getJson('/api/v1/admin/site-design')->assertOk()->json('data');
    test()->putJson('/api/v1/admin/site-design/draft', ['design' => [...$data['draft'], 'brand' => [...$data['draft']['brand'], 'logo_light' => $light, 'logo_dark' => $dark]], 'lock_version' => $data['lock_version']])->assertOk();
    test()->postJson('/api/v1/admin/site-design/publish', [])->assertOk();
}

function a2Svg(string $body, string $attributes = 'viewBox="0 0 200 100"'): string
{
    return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" '.$attributes.'>'.$body.'</svg>';
}

it('Páginas visibles de fábrica: la consola las cambia y lo audita, y solo afecta a las agencias nuevas', function () {
    actingAsPlatform();

    $this->getJson('/api/v1/platform/settings/site-defaults')->assertOk()->assertJsonPath('data.nav_visible', SiteNavDefaults::factoryVisible());
    expect(SiteNavDefaults::factoryVisible())->toContain('blog', 'about')->not->toContain('adventures');

    $visible = ['destinations', 'tours', 'contact', 'about'];
    $this->putJson('/api/v1/platform/settings/site-defaults', ['nav_visible' => $visible])->assertOk()->assertJsonPath('data.nav_visible', ['destinations', 'tours', 'contact', 'about']);
    expect($this->putJson('/api/v1/platform/settings/site-defaults', ['nav_visible' => $visible]))->toBeApiError(422, 'CFG-BR-01');
    $this->putJson('/api/v1/platform/settings/site-defaults', ['nav_visible' => []])->assertStatus(422)->assertJsonValidationErrors('nav_visible');
    $this->putJson('/api/v1/platform/settings/site-defaults', ['nav_visible' => ['inventada']])->assertStatus(422)->assertJsonValidationErrors('nav_visible.0');

    expect(DB::connection('pgsql_platform')->table('audit_events')->where('entity', 'Sitios nuevos de las agencias')->where('action', 'actualizar')->value('after_value'))->toBe('Destinos, Tours, Contacto, Nosotros')
        ->and(SiteNavDefaults::forNewSite())->toBe(['nav_visible' => ['destinations', 'tours', 'contact', 'about']]);

    expect(withinTenant(tenantA(), fn () => collect(SiteDesign::defaults()['nav']['links'])->where('visible', false)->pluck('id')->all()))->toBe(SiteDesign::NAV_HIDDEN);

    mergeTenantSetting(SiteNavDefaults::SECTION, ['nav_visible' => ['destinations', 'tours', 'blog', 'about']], tenantB());
    expect(withinTenant(tenantB(), fn () => collect(SiteDesign::defaults()['nav']['links'])->where('visible', true)->pluck('id')->all()))->toBe(['destinations', 'tours', 'blog', 'about']);
});

it('una agencia no cambia las páginas visibles de fábrica', function () {
    actingAsSeed('U01');

    expect($this->putJson('/api/v1/platform/settings/site-defaults', ['nav_visible' => ['tours']])->status())->toBeIn([401, 403]);
});

it('el logo publicado se usa en documentos y portales salvo que la agencia lo apague, y queda auditado', function () {
    Storage::fake((string) config('filesystems.default'));
    actingAsSeed('U01');
    expect(withinTenant(tenantA(), fn () => app(SiteLogo::class)->urls()))->toBeNull();

    $light = a2Upload('claro.png');
    $dark = a2Upload('oscuro.png');
    a2PublishLogo($light['id'], $dark['id']);

    expect($this->getJson('/api/v1/admin/site-design')->json('data.logo_usage'))->toBe(['use_in_documents' => true]);
    $urls = withinTenant(tenantA(), fn () => app(SiteLogo::class)->urls());
    expect($urls)->toBe(['light' => "/sitio/andes/imagen/{$light['id']}", 'dark' => "/sitio/andes/imagen/{$dark['id']}"])
        ->and(withinTenant(tenantA(), fn () => app(AgencyLetterhead::class)->current()['logo']))->toStartWith('data:image/png;base64,');

    $this->putJson('/api/v1/admin/site-design/logo-usage', ['use_in_documents' => false])->assertOk()->assertJsonPath('data.use_in_documents', false);

    expect(withinTenant(tenantA(), fn () => app(SiteLogo::class)->urls()))->toBeNull()
        ->and(withinTenant(tenantA(), fn () => app(AgencyLetterhead::class)->current()['logo']))->toBeNull()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Sitio web', 'action' => 'actualizar', 'entity_id' => 'Logo en documentos y portales'])->value('after_value')))->toBe('No');

    $this->putJson('/api/v1/admin/site-design/logo-usage', ['use_in_documents' => 'tal vez'])->assertStatus(422)->assertJsonValidationErrors('use_in_documents');
});

it('Ventas no cambia el uso del logo', function () {
    actingAsSeed('U03');

    expect($this->putJson('/api/v1/admin/site-design/logo-usage', ['use_in_documents' => false]))->toBeApiError(403);
});

it('una imagen borrada de la galería deja de servirse, salvo que la use el sitio publicado', function () {
    Storage::fake((string) config('filesystems.default'));
    actingAsSeed('U01');
    $image = a2Upload('portada.png', 1200, 800);

    $this->get("/api/v1/public/site/images/{$image['id']}", siteOf())->assertOk();
    $this->deleteJson("/api/v1/admin/site-design/images/{$image['id']}")->assertNoContent();
    $this->get("/api/v1/public/site/images/{$image['id']}", siteOf())->assertNotFound();

    $published = a2Upload('logo.png');
    a2PublishLogo($published['id']);
    withinTenant(tenantA(), fn () => DB::table('site_design_images')->where('id', $published['id'])->update(['deleted_at' => now()->subDays(40)]));

    $this->get("/api/v1/public/site/images/{$published['id']}", siteOf())->assertOk();
});

it('la tarea diaria borra los archivos de las imágenes quitadas hace más de 30 días, menos las de la versión publicada', function () {
    $disk = (string) config('filesystems.default');
    Storage::fake($disk);
    actingAsSeed('U01');
    $old = a2Upload('vieja.png');
    $recent = a2Upload('reciente.png');
    $published = a2Upload('logo.png');
    a2PublishLogo($published['id']);
    $paths = withinTenant(tenantA(), function () use ($old, $recent, $published): array {
        DB::table('site_design_images')->whereIn('id', [$old['id'], $published['id']])->update(['deleted_at' => now()->subDays(31)]);
        DB::table('site_design_images')->where('id', $recent['id'])->update(['deleted_at' => now()->subDays(5)]);

        return DB::table('site_design_images')->pluck('storage_path', 'id')->all();
    });

    withinTenant(tenantA(), fn () => app()->call([(new PurgeSiteImages)->forTenant((string) tenantA()->getKey()), 'handle']));

    $left = withinTenant(tenantA(), fn () => DB::table('site_design_images')->pluck('id')->all());
    expect($left)->not->toContain($old['id'])->toContain($recent['id'], $published['id'])
        ->and(Storage::disk($disk)->exists($paths[$old['id']]))->toBeFalse()
        ->and(Storage::disk($disk)->exists($paths[$recent['id']]))->toBeTrue()
        ->and(Storage::disk($disk)->exists($paths[$published['id']]))->toBeTrue()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Sitio web', 'action' => 'depurar imagen'])->value('before_value')))->toBe('vieja.png')
        ->and(JobCatalog::TENANT['JOB-WEB-6'])->toMatchArray(['class' => PurgeSiteImages::class, 'cron' => '20 3 * * *', 'queue' => 'low']);
});

it('el saneador de SVG quita scripts, eventos, foreignObject, enlaces externos y estilos peligrosos', function (string $svg, string $forbidden) {
    $clean = (string) app(SvgSanitizer::class)->clean($svg);

    expect($clean)->toContain('<svg')->toContain('<rect')->not->toContain($forbidden);
})->with([
    'script' => [a2Svg('<script>alert(1)</script><rect width="10" height="10"/>'), 'alert'],
    'script con CDATA' => [a2Svg('<script><![CDATA[fetch("//x")]]></script><rect width="10" height="10"/>'), 'fetch'],
    'onload en la raíz' => [a2Svg('<rect width="10" height="10"/>', 'viewBox="0 0 10 10" onload="alert(1)"'), 'onload'],
    'onclick en una figura' => [a2Svg('<rect width="10" height="10" onclick="alert(1)"/>'), 'onclick'],
    'evento en mayúsculas' => [a2Svg('<rect width="10" height="10" ONMOUSEOVER="alert(1)"/>'), 'alert'],
    'foreignObject' => [a2Svg('<foreignObject><iframe src="https://malo.test"></iframe></foreignObject><rect width="10" height="10"/>'), 'foreignObject'],
    'enlace con javascript' => [a2Svg('<a href="javascript:alert(1)"><rect width="10" height="10"/></a><rect width="5" height="5"/>'), 'javascript'],
    'use externo' => [a2Svg('<use href="https://malo.test/x.svg#a"/><rect width="10" height="10"/>'), 'malo.test'],
    'xlink externo' => [a2Svg('<use xlink:href="https://malo.test/x.svg#a"/><rect width="10" height="10"/>'), 'malo.test'],
    'imagen externa' => [a2Svg('<image href="https://malo.test/x.png"/><rect width="10" height="10"/>'), 'malo.test'],
    'animate que cambia el enlace' => [a2Svg('<set attributeName="href" to="javascript:alert(1)"/><rect width="10" height="10"/>'), 'javascript'],
    'style con import' => [a2Svg('<style>@import url(https://malo.test/a.css);</style><rect width="10" height="10"/>'), 'malo.test'],
    'style con url externa' => [a2Svg('<rect width="10" height="10" style="fill:url(https://malo.test/a)"/>'), 'malo.test'],
    'fill con url externa' => [a2Svg('<rect width="10" height="10" fill="url(https://malo.test/a#g)"/>'), 'malo.test'],
    'iframe suelto' => [a2Svg('<iframe src="https://malo.test"/><rect width="10" height="10"/>'), 'iframe'],
    'comentario con condicional' => [a2Svg('<!--[if IE]><script>alert(1)</script><![endif]--><rect width="10" height="10"/>'), 'alert'],
    'instrucción de procesamiento' => ['<?xml-stylesheet href="https://malo.test/x.xsl"?>'.a2Svg('<rect width="10" height="10"/>'), 'malo.test'],
]);

it('el saneador conserva lo que dibuja el logo y rechaza lo que no es un SVG', function () {
    $sanitizer = app(SvgSanitizer::class);
    $logo = a2Svg('<defs><linearGradient id="g"><stop offset="0" stop-color="#e8a33d"/></linearGradient></defs><path d="M0 0h10v10z" fill="url(#g)"/><use href="#g"/><text x="1" y="9" font-family="Inter">Andes</text>');
    $clean = (string) $sanitizer->clean($logo);

    expect($clean)->toContain('fill="url(#g)"')->toContain('href="#g"')->toContain('>Andes</text>')->toContain('linearGradient')
        ->and($sanitizer->size($clean))->toBe([512, 256])
        ->and($sanitizer->clean('<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>'))->toBeNull()
        ->and($sanitizer->clean('<html><body>hola</body></html>'))->toBeNull()
        ->and($sanitizer->clean('no es xml'))->toBeNull()
        ->and($sanitizer->size((string) $sanitizer->clean(a2Svg('<rect/>', 'width="48" height="48"'))))->toBe([512, 512]);
});

it('el logo y el favicon aceptan SVG: se guarda saneado y se sirve con una política que bloquea scripts', function () {
    $disk = (string) config('filesystems.default');
    Storage::fake($disk);
    actingAsSeed('U01');
    $svg = a2Svg('<script>alert(1)</script><rect width="10" height="10" onclick="alert(2)"/>', 'viewBox="0 0 64 64"');

    $image = $this->post('/api/v1/admin/site-design/images', ['file' => UploadedFile::fake()->createWithContent('logo.svg', $svg)], ['Accept' => 'application/json'])->assertCreated()->json('data');
    expect($image)->toMatchArray(['mime' => 'image/svg+xml', 'width' => 512, 'height' => 512]);

    $stored = withinTenant(tenantA(), fn () => DB::table('site_design_images')->where('id', $image['id'])->value('storage_path'));
    expect(Storage::disk($disk)->get($stored))->not->toContain('alert')->toContain('<rect');

    $data = $this->getJson('/api/v1/admin/site-design')->json('data');
    $this->putJson('/api/v1/admin/site-design/draft', ['design' => [...$data['draft'], 'brand' => [...$data['draft']['brand'], 'logo_light' => $image['id'], 'favicon' => $image['id']]], 'lock_version' => $data['lock_version']])->assertOk();

    $this->get("/api/v1/public/site/images/{$image['id']}", siteOf())->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");

    expect($this->post('/api/v1/admin/site-design/images', ['file' => UploadedFile::fake()->createWithContent('roto.svg', '<html>hola</html>')], ['Accept' => 'application/json']))->toBeApiError(422, 'SITE-BR-04');
});
