<?php

use App\Domain\Platform\Support\Entitlements;
use App\Domain\Site\Support\SiteDesign;
use App\Http\Middleware\EnsureFeature;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(fn () => lockPlatformBilling());

function siteDesignDraft(): array
{
    return test()->getJson('/api/v1/admin/site-design')->assertOk()->json('data');
}

function siteDesignSave(array $design, int $lock): TestResponse
{
    return test()->putJson('/api/v1/admin/site-design/draft', ['design' => $design, 'lock_version' => $lock]);
}

function siteDesignAudit(string $action): ?object
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Sitio web', 'action' => $action])->orderByDesc('code')->first());
}

function siteDesignPlan(string $code): void
{
    $db = DB::connection('pgsql_platform');
    $db->table('tenants')->where('id', tenantA()->getKey())->update(['plan_id' => $db->table('plans')->where('code', $code)->value('id')]);
    Entitlements::flush();
}

it('el borrador nace con los valores de fábrica y los colores del panel, sin cambios pendientes', function () {
    actingAsSeed('U01');

    $data = siteDesignDraft();

    expect($data['draft']['theme']['colors'])->toBe('panel')
        ->and($data['draft']['theme']['brand'])->toBe('#e8a33d')
        ->and(array_column($data['draft']['sections'], 'id'))->toBe(array_keys(SiteDesign::SECTIONS))
        ->and($data['published'])->toBeNull()
        ->and($data['pending'])->toBe([])
        ->and($data['site']['subdomain'])->toBe('andes')
        ->and($data['catalog']['texts'])->not->toBeEmpty();
});

it('guarda el borrador sin tocar lo que ven los visitantes, y publicar lo hace visible y auditado', function () {
    actingAsSeed('U01');
    $data = siteDesignDraft();
    $design = $data['draft'];
    $design['theme'] = [...$design['theme'], 'colors' => 'propios', 'brand' => '#0F766E', 'font' => 'editorial'];
    $design['texts']['es'] = ['home.heroTitle' => 'Viaja distinto con {agencia}', 'footer.about' => 'Somos cusqueños.'];
    $design['sections'] = array_reverse($design['sections']);
    $design['sections'][0]['visible'] = false;
    $design['announcement'] = ['mode' => 'propio', 'text' => 'Feriado largo: 10 % menos', 'link_label' => 'Ver ofertas', 'link_href' => '/ofertas'];

    $saved = siteDesignSave($design, $data['lock_version'])->assertOk()->json('data');

    expect($saved['pending'])->toContain('Marca y estilo', 'Textos', 'Secciones de la portada', 'Aviso superior');

    $public = $this->getJson('/api/v1/public/site', siteOf())->assertOk()->json('data');
    expect($public['branding']['brand'])->toBe('#e8a33d')
        ->and($public['design']['texts']['es'])->toBe([]);

    $preview = $this->getJson('/api/v1/admin/site-design/preview')->assertOk()->json('data');
    expect($preview['branding']['brand'])->toBe('#0f766e')
        ->and($preview['banner']['title'])->toBe('Feriado largo: 10 % menos')
        ->and($preview['design']['texts']['es']['home.heroTitle'])->toBe('Viaja distinto con {agencia}');

    $this->postJson('/api/v1/admin/site-design/publish', ['note' => 'Campaña de feriado'])->assertOk()->assertJsonPath('data.version', 1);

    $public = $this->getJson('/api/v1/public/site', siteOf())->assertOk()->json('data');
    expect($public['branding']['brand'])->toBe('#0f766e')
        ->and($public['design']['theme']['font'])->toBe('editorial')
        ->and($public['design']['sections'][0])->toBe(['id' => 'newsletter', 'visible' => false])
        ->and($public['banner'])->toBe(['title' => 'Feriado largo: 10 % menos', 'body' => null, 'link_label' => 'Ver ofertas', 'link_href' => '/ofertas'])
        ->and(siteDesignAudit('publicar')->after_value)->toBe('Campaña de feriado')
        ->and(siteDesignDraft()['pending'])->toBe([])
        ->and(siteDesignDraft()['versions'][0])->toMatchArray(['version' => 1, 'note' => 'Campaña de feriado']);

    expect($this->postJson('/api/v1/admin/site-design/publish', []))->toBeApiError(422, 'SITE-BR-02');
});

it('SITE-BR-01: dos personas editando a la vez no se pisan', function () {
    actingAsSeed('U01');
    $data = siteDesignDraft();
    $first = siteDesignSave($data['draft'], $data['lock_version'])->assertOk()->json('data.lock_version');

    expect(siteDesignSave($data['draft'], $data['lock_version']))->toBeApiError(409, 'SITE-BR-01');

    siteDesignSave($data['draft'], $first)->assertOk();
});

it('descarta el borrador volviendo a lo publicado y restaura una versión anterior al borrador', function () {
    actingAsSeed('U01');
    $data = siteDesignDraft();
    $design = $data['draft'];
    $design['hero']['show_stats'] = false;
    $lock = siteDesignSave($design, $data['lock_version'])->assertOk()->json('data.lock_version');
    $this->postJson('/api/v1/admin/site-design/publish')->assertOk();

    $design['seo']['title'] = 'Andes Horizonte | Tours en Cusco';
    siteDesignSave($design, siteDesignDraft()['lock_version'])->assertOk();
    $this->postJson('/api/v1/admin/site-design/discard')->assertOk();

    expect(siteDesignDraft()['draft']['seo']['title'])->toBe('')
        ->and(siteDesignAudit('descartar'))->not->toBeNull();
    expect($this->postJson('/api/v1/admin/site-design/discard'))->toBeApiError(422, 'SITE-BR-03');

    $design['hero']['show_stats'] = true;
    siteDesignSave($design, siteDesignDraft()['lock_version'])->assertOk();
    $this->postJson('/api/v1/admin/site-design/publish')->assertOk()->assertJsonPath('data.version', 2);

    $restored = $this->postJson('/api/v1/admin/site-design/versions/1/restore')->assertOk()->json('data.draft');

    expect($restored['hero']['show_stats'])->toBeFalse()
        ->and($this->getJson('/api/v1/public/site', siteOf())->json('data.design.hero.show_stats'))->toBeTrue()
        ->and(siteDesignAudit('restaurar')->entity_id)->toBe('v1');
    expect($this->postJson('/api/v1/admin/site-design/versions/99/restore'))->toBeApiError(404);
});

it('valida colores, secciones, enlaces, banners y textos', function (Closure $change, string $field) {
    actingAsSeed('U01');
    $data = siteDesignDraft();

    siteDesignSave($change($data['draft']), $data['lock_version'])->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    'color sin #' => [fn (array $d) => [...$d, 'theme' => [...$d['theme'], 'brand' => '0f766e']], 'design.theme.brand'],
    'fuente inexistente' => [fn (array $d) => [...$d, 'theme' => [...$d['theme'], 'font' => 'comic']], 'design.theme.font'],
    'imagen de portada faltante' => [fn (array $d) => [...$d, 'hero' => [...$d['hero'], 'style' => 'imagen', 'image_id' => null]], 'design.hero.image_id'],
    'sección repetida' => [fn (array $d) => [...$d, 'sections' => [...array_slice($d['sections'], 0, 7), $d['sections'][0]]], 'design.sections.7.id'],
    'aviso propio vacío' => [fn (array $d) => [...$d, 'announcement' => ['mode' => 'propio', 'text' => '', 'link_label' => '', 'link_href' => '']], 'design.announcement.text'],
    'enlace inseguro' => [fn (array $d) => [...$d, 'announcement' => ['mode' => 'propio', 'text' => 'Hola', 'link_label' => 'Ir', 'link_href' => 'javascript:alert(1)']], 'design.announcement.link_href'],
    'banner con fechas al revés' => [fn (array $d) => [...$d, 'promos' => [['id' => 'p1', 'title' => 'Verano', 'body' => '', 'image_id' => null, 'cta_label' => '', 'cta_href' => '', 'tone' => 'marca', 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-01', 'visible' => true]]], 'design.promos.0.ends_on'],
    'red social sin https' => [fn (array $d) => [...$d, 'footer' => [...$d['footer'], 'social' => [...$d['footer']['social'], 'instagram' => 'http://instagram.com/x']]], 'design.footer.social.instagram'],
    'texto no editable' => [fn (array $d) => [...$d, 'texts' => ['es' => ['checkout.pay' => 'Pagar']]], 'design.texts.es.checkout.pay'],
    'texto muy largo' => [fn (array $d) => [...$d, 'texts' => ['es' => ['header.tagline' => str_repeat('a', 61)]]], 'design.texts.es.header.tagline'],
    'dorado sin formato' => [fn (array $d) => [...$d, 'andes' => [...$d['andes'], 'gold' => 'dorado']], 'design.andes.gold'],
    'dorado sin contraste' => [fn (array $d) => [...$d, 'andes' => [...$d['andes'], 'gold' => '#6b4a00']], 'design.andes.gold'],
    'mosaico no booleano' => [fn (array $d) => [...$d, 'andes' => [...$d['andes'], 'mosaic' => 'quizá']], 'design.andes.mosaic'],
]);

it('los ajustes de Andes Clásico nacen con los del kit, se guardan, se publican y se auditan', function () {
    actingAsSeed('U01');
    $data = siteDesignDraft();

    expect($data['draft']['theme']['style'])->toBe('actual')
        ->and($data['draft']['andes'])->toBe(['gold' => '#f2b33d', 'serif_titles' => true, 'mosaic' => true])
        ->and($data['catalog']['andes']['ink'])->toBe(SiteDesign::ANDES_INK);

    $design = [...$data['draft'], 'theme' => [...$data['draft']['theme'], 'style' => 'andes'], 'andes' => ['gold' => '#F5C04A', 'serif_titles' => false, 'mosaic' => false]];
    siteDesignSave($design, $data['lock_version'])->assertOk();
    $saved = siteDesignDraft();

    expect($saved['draft']['andes'])->toBe(['gold' => '#f5c04a', 'serif_titles' => false, 'mosaic' => false])
        ->and($saved['pending'])->toContain('Ajustes de Andes Clásico');

    $this->postJson('/api/v1/admin/site-design/publish')->assertOk();

    expect($this->getJson('/api/v1/public/site', siteOf())->json('data.design.andes.gold'))->toBe('#f5c04a')
        ->and(siteDesignAudit('publicar')->before_value)->toContain('Ajustes de Andes Clásico');
});

it('un diseño guardado antes de los ajustes de Andes los completa con los del kit', function () {
    $filled = SiteDesign::fill(['theme' => ['style' => 'andes']]);

    expect($filled['andes'])->toBe(['gold' => '#f2b33d', 'serif_titles' => true, 'mosaic' => true])
        ->and(SiteDesign::contrast('#f2b33d', SiteDesign::ANDES_INK))->toBeGreaterThanOrEqual(SiteDesign::ANDES_MIN_CONTRAST);
});

it('los banners solo se muestran dentro de sus fechas y si están visibles', function () {
    actingAsSeed('U01');
    $data = siteDesignDraft();
    $promo = ['body' => '', 'image_id' => null, 'cta_label' => 'Ver', 'cta_href' => '/ofertas', 'tone' => 'acento', 'starts_on' => null, 'ends_on' => null, 'visible' => true];
    $design = [...$data['draft'], 'promos' => [
        ['id' => 'vigente', 'title' => 'Vigente', ...$promo],
        ['id' => 'oculto', 'title' => 'Oculto', ...$promo, 'visible' => false],
        ['id' => 'pasado', 'title' => 'Pasado', ...$promo, 'starts_on' => '2020-01-01', 'ends_on' => '2020-01-31'],
        ['id' => 'futuro', 'title' => 'Futuro', ...$promo, 'starts_on' => '2099-01-01'],
    ]];
    siteDesignSave($design, $data['lock_version'])->assertOk();
    $this->postJson('/api/v1/admin/site-design/publish')->assertOk();

    expect(array_column($this->getJson('/api/v1/public/site', siteOf())->json('data.design.promos'), 'id'))->toBe(['vigente'])
        ->and(siteDesignDraft()['draft']['promos'])->toHaveCount(4);
});

it('sube imágenes, las sirve en el sitio y no deja borrar las que están en uso', function () {
    Storage::fake((string) config('filesystems.default'));
    actingAsSeed('U01');

    $image = $this->post('/api/v1/admin/site-design/images', ['file' => UploadedFile::fake()->image('portada.jpg', 1600, 900)], ['Accept' => 'application/json'])->assertCreated()->json('data');
    expect($image)->toMatchArray(['name' => 'portada.jpg', 'mime' => 'image/jpeg', 'width' => 1600, 'height' => 900])
        ->and(siteDesignAudit('subir imagen')->after_value)->toBe('portada.jpg');

    $this->get("/api/v1/public/site/images/{$image['id']}", siteOf())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get("/api/v1/public/site/images/{$image['id']}", siteOf('selva'))->assertNotFound();

    $data = siteDesignDraft();
    siteDesignSave([...$data['draft'], 'hero' => [...$data['draft']['hero'], 'style' => 'imagen', 'image_id' => $image['id']]], $data['lock_version'])->assertOk();

    expect($this->deleteJson("/api/v1/admin/site-design/images/{$image['id']}"))->toBeApiError(422, 'SITE-BR-05');

    $data = siteDesignDraft();
    siteDesignSave([...$data['draft'], 'hero' => [...$data['draft']['hero'], 'style' => 'noche', 'image_id' => null]], $data['lock_version'])->assertOk();
    $this->deleteJson("/api/v1/admin/site-design/images/{$image['id']}")->assertNoContent();

    $data = siteDesignDraft();
    expect($data['images'])->toBe([])
        ->and(siteDesignSave([...$data['draft'], 'hero' => [...$data['draft']['hero'], 'style' => 'imagen', 'image_id' => $image['id']]], $data['lock_version']))->toBeApiError(422, 'SITE-BR-06');

    expect($this->post('/api/v1/admin/site-design/images', ['file' => UploadedFile::fake()->create('lista.pdf', 20, 'application/pdf')], ['Accept' => 'application/json']))->toBeApiError(422, 'SITE-BR-04');
});

it('el diseño de una agencia no cambia el sitio de otra ni se puede leer desde otra', function () {
    actingAsSeed('U01');
    $data = siteDesignDraft();
    siteDesignSave([...$data['draft'], 'theme' => [...$data['draft']['theme'], 'colors' => 'propios', 'brand' => '#123456'], 'texts' => ['es' => ['header.tagline' => 'Solo Andes']]], $data['lock_version'])->assertOk();
    $this->postJson('/api/v1/admin/site-design/publish')->assertOk();

    expect($this->getJson('/api/v1/public/site', siteOf('selva'))->json('data.design.texts.es'))->toBe([])
        ->and($this->getJson('/api/v1/public/site', siteOf('selva'))->json('data.branding.brand'))->not->toBe('#123456')
        ->and(withinTenant(tenantB(), fn () => DB::table('site_designs')->count()))->toBe(0);

    actingAsTenantBAdmin();
    $other = $this->getJson('/api/v1/admin/site-design');

    if ($other->status() === 200) {
        expect($other->json('data.published'))->toBeNull()->and($other->json('data.draft.texts.es'))->toBe([]);
    } else {
        expect($other->status())->toBe(403);
    }
});

it('solo quien gestiona la configuración edita el sitio y solo con el plan que incluye el sitio web', function () {
    actingAsSeed('U03');
    expect($this->getJson('/api/v1/admin/site-design'))->toBeApiError(403)
        ->and($this->postJson('/api/v1/admin/site-design/publish'))->toBeApiError(403)
        ->and($this->postJson('/api/v1/admin/site-design/discard'))->toBeApiError(403)
        ->and($this->putJson('/api/v1/admin/site-design/draft', []))->toBeApiError(403)
        ->and($this->postJson('/api/v1/admin/site-design/versions/1/restore'))->toBeApiError(403)
        ->and($this->deleteJson('/api/v1/admin/site-design/images/'.Str::uuid()))->toBeApiError(403);

    actingAsSeed('U01');
    siteDesignPlan('starter');

    expect($this->getJson('/api/v1/admin/site-design'))->toBeApiError(403, EnsureFeature::CODE);
    $this->getJson('/api/v1/public/site', siteOf())->assertOk();
});

it('el logo claro, el oscuro y el favicon se guardan en el borrador, se publican y no se pueden borrar mientras se usan', function () {
    Storage::fake((string) config('filesystems.default'));
    actingAsSeed('U01');
    $upload = fn (string $name, int $width, int $height) => $this->post('/api/v1/admin/site-design/images', ['file' => UploadedFile::fake()->image($name, $width, $height)], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $light = $upload('logo.png', 600, 180);
    $dark = $upload('logo-oscuro.png', 600, 180);
    $favicon = $upload('icono.png', 256, 256);

    $data = siteDesignDraft();
    expect($data['draft']['brand'])->toBe(['logo_light' => null, 'logo_dark' => null, 'favicon' => null, 'logo_size' => 'mediano', 'show_name' => true])
        ->and(array_column($data['catalog']['logo_sizes'], 'value'))->toBe(array_keys(SiteDesign::LOGO_SIZES));

    $brand = ['logo_light' => $light, 'logo_dark' => $dark, 'favicon' => $favicon, 'logo_size' => 'grande', 'show_name' => false];
    $saved = siteDesignSave([...$data['draft'], 'brand' => $brand], $data['lock_version'])->assertOk()->json('data');

    expect($saved['pending'])->toContain('Logo y favicon')
        ->and($this->getJson('/api/v1/public/site', siteOf())->json('data.design.brand.logo_light'))->toBeNull()
        ->and($this->deleteJson("/api/v1/admin/site-design/images/{$favicon}"))->toBeApiError(422, 'SITE-BR-05');

    $this->postJson('/api/v1/admin/site-design/publish')->assertOk();

    expect($this->getJson('/api/v1/public/site', siteOf())->json('data.design.brand'))->toBe($brand)
        ->and(siteDesignAudit('publicar')->before_value)->toContain('Logo y favicon');
});

it('SITE-BR-07: el favicon tiene que ser cuadrado y de al menos 48 px', function (int $width, int $height) {
    Storage::fake((string) config('filesystems.default'));
    actingAsSeed('U01');
    $id = $this->post('/api/v1/admin/site-design/images', ['file' => UploadedFile::fake()->image('icono.png', $width, $height)], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $data = siteDesignDraft();

    expect(siteDesignSave([...$data['draft'], 'brand' => [...$data['draft']['brand'], 'favicon' => $id]], $data['lock_version']))->toBeApiError(422, 'SITE-BR-07');
})->with([
    'alargado' => [400, 120],
    'muy pequeño' => [32, 32],
]);

it('las tarjetas de tours nacen como antes y guardan proporción, columnas, etiquetas, acción, relleno y datos visibles', function () {
    actingAsSeed('U01');
    $data = siteDesignDraft();

    expect($data['draft']['cards'])->toBe(['ratio' => 'panoramica', 'columns' => '4', 'tags' => 2, 'action' => 'auto', 'placeholder' => 'ilustracion', 'fields' => array_fill_keys(array_keys(SiteDesign::CARD_FIELDS), true)]);

    $cards = ['ratio' => 'cuadrada', 'columns' => '3', 'tags' => 0, 'action' => 'boton', 'placeholder' => 'logo', 'fields' => [...array_fill_keys(array_keys(SiteDesign::CARD_FIELDS), true), 'modality' => false, 'languages' => false]];
    $design = [...$data['draft'], 'cards' => $cards, 'texts' => ['es' => ['cards.perPerson' => 'por viajero', 'cards.book' => 'Lo quiero']]];
    expect(siteDesignSave($design, $data['lock_version'])->assertOk()->json('data.pending'))->toContain('Tarjetas de tours', 'Textos');

    $this->postJson('/api/v1/admin/site-design/publish')->assertOk();
    $public = $this->getJson('/api/v1/public/site', siteOf())->json('data.design');

    expect($public['cards'])->toBe($cards)
        ->and($public['texts']['es'])->toMatchArray(['cards.perPerson' => 'por viajero', 'cards.book' => 'Lo quiero'])->toHaveCount(2);
});

it('valida el logo y las tarjetas', function (Closure $change, string $field) {
    actingAsSeed('U01');
    $data = siteDesignDraft();

    siteDesignSave($change($data['draft']), $data['lock_version'])->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    'logo que no es imagen de la galería' => [fn (array $d) => [...$d, 'brand' => [...$d['brand'], 'logo_light' => 'logo.png']], 'design.brand.logo_light'],
    'tamaño de logo inexistente' => [fn (array $d) => [...$d, 'brand' => [...$d['brand'], 'logo_size' => 'gigante']], 'design.brand.logo_size'],
    'proporción inexistente' => [fn (array $d) => [...$d, 'cards' => [...$d['cards'], 'ratio' => 'circular']], 'design.cards.ratio'],
    'demasiadas etiquetas' => [fn (array $d) => [...$d, 'cards' => [...$d['cards'], 'tags' => 5]], 'design.cards.tags'],
    'dato no booleano' => [fn (array $d) => [...$d, 'cards' => [...$d['cards'], 'fields' => [...$d['cards']['fields'], 'rating' => 'quizá']]], 'design.cards.fields.rating'],
]);

it('un diseño guardado antes del logo y las tarjetas los completa con los valores de fábrica', function () {
    $filled = SiteDesign::fill(['theme' => ['style' => 'actual']]);

    expect($filled['brand'])->toBe(SiteDesign::defaults()['brand'])
        ->and($filled['cards'])->toBe(SiteDesign::defaults()['cards']);
});

it('los textos de Contacto, Nosotros, catálogo, destinos, ofertas y blog se guardan, se publican y respetan su largo', function () {
    actingAsSeed('U01');
    $data = siteDesignDraft();
    $texts = ['contact.title' => 'Escríbele a {agencia}', 'contact.reasons.otro' => 'Otra cosa', 'about.title' => 'Somos {agencia}', 'listing.kinds.tours.title' => 'Excursiones', 'destinations.title' => 'A dónde ir', 'offers.empty' => 'Pronto habrá ofertas.', 'blog.title' => 'Diario de viaje'];

    expect(array_column($data['catalog']['texts'], 'key'))->toContain(...array_keys($texts));

    siteDesignSave([...$data['draft'], 'texts' => ['es' => $texts, 'en' => ['contact.title' => 'Write to {agencia}']]], $data['lock_version'])->assertOk();
    $this->postJson('/api/v1/admin/site-design/publish')->assertOk();
    $public = $this->getJson('/api/v1/public/site', siteOf())->json('data.design.texts');

    expect($public['es'])->toMatchArray($texts)->toHaveCount(count($texts))
        ->and($public['en'])->toBe(['contact.title' => 'Write to {agencia}']);

    $data = siteDesignDraft();
    siteDesignSave([...$data['draft'], 'texts' => ['es' => ['contact.title' => str_repeat('a', SiteDesign::TEXTS['contact.title'] + 1)]]], $data['lock_version'])
        ->assertStatus(422)->assertJsonValidationErrors('design.texts.es.contact.title');
});

function siteDesignLink(string $id, string $es, string $href, string $en = '', bool $visible = true): array
{
    return ['id' => $id, 'visible' => $visible, 'label' => ['es' => $es, 'en' => $en], 'href' => $href];
}

it('el menú y el pie nacen como antes: Blog, Nosotros y Aventuras ocultos en el menú y las columnas de siempre', function () {
    actingAsSeed('U01');
    $draft = siteDesignDraft()['draft'];

    expect(array_column(array_filter($draft['nav']['links'], fn (array $link): bool => $link['visible']), 'id'))->toBe(['destinations', 'tours', 'packages', 'experiences', 'transfers', 'offers', 'tailored', 'contact'])
        ->and(array_column(array_filter($draft['nav']['links'], fn (array $link): bool => ! $link['visible']), 'id'))->toBe(SiteDesign::NAV_HIDDEN)
        ->and(array_column($draft['footer']['explore'], 'id'))->toBe(SiteDesign::FOOTER_DEFAULTS['explore'])
        ->and(array_column($draft['footer']['help'], 'id'))->toBe(SiteDesign::FOOTER_DEFAULTS['help'])
        ->and(siteDesignDraft()['catalog'])->toMatchArray(['max_nav_custom' => SiteDesign::MAX_NAV_CUSTOM, 'max_footer_links' => SiteDesign::MAX_FOOTER_LINKS]);
});

it('la agencia arma su menú y su pie con páginas del sitio y enlaces propios, y al publicar los ven los visitantes', function () {
    actingAsSeed('U01');
    $data = siteDesignDraft();
    $design = $data['draft'];
    $promo = siteDesignLink('propio-promo', 'Promo de verano', '/ofertas?tipo=verano', 'Summer deals');
    $guide = siteDesignLink('propio-guia', 'Guía de Cusco', 'https://guias.example.com/cusco');
    $design['nav']['links'] = [['id' => 'blog', 'visible' => true], $promo, ...array_values(array_filter($design['nav']['links'], fn (array $link): bool => $link['id'] !== 'blog'))];
    $design['footer']['explore'] = [['id' => 'transfers', 'visible' => true], ['id' => 'destinations', 'visible' => false], $guide];
    $design['footer']['help'] = [['id' => 'contact', 'visible' => true]];

    $saved = siteDesignSave($design, $data['lock_version'])->assertOk()->json('data');
    expect($saved['pending'])->toBe(['Menú', 'Pie de página'])
        ->and($this->getJson('/api/v1/public/site', siteOf())->json('data.design.nav.links.0.id'))->toBe('destinations');

    $this->postJson('/api/v1/admin/site-design/publish', ['note' => 'Menú propio'])->assertOk();
    $public = $this->getJson('/api/v1/public/site', siteOf())->assertOk()->json('data.design');

    expect(array_slice($public['nav']['links'], 0, 2))->toBe([['id' => 'blog', 'visible' => true], $promo])
        ->and($public['nav']['links'])->toHaveCount(count(SiteDesign::NAV_LINKS) + 1)
        ->and($public['footer']['explore'])->toBe([['id' => 'transfers', 'visible' => true], ['id' => 'destinations', 'visible' => false], $guide])
        ->and($public['footer']['help'])->toBe([['id' => 'contact', 'visible' => true]])
        ->and(siteDesignAudit('publicar')->before_value)->toBe('Menú, Pie de página');
});

it('valida el menú y el pie', function (Closure $change, string $field) {
    actingAsSeed('U01');
    $data = siteDesignDraft();

    siteDesignSave($change($data['draft']), $data['lock_version'])->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    'enlace propio sin texto' => [fn (array $d) => [...$d, 'nav' => [...$d['nav'], 'links' => [...$d['nav']['links'], siteDesignLink('propio-a', '', '/ofertas')]]], 'design.nav.links.11.label.es'],
    'enlace propio sin destino' => [fn (array $d) => [...$d, 'nav' => [...$d['nav'], 'links' => [...$d['nav']['links'], siteDesignLink('propio-a', 'Promo', '')]]], 'design.nav.links.11.href'],
    'enlace propio inseguro' => [fn (array $d) => [...$d, 'nav' => [...$d['nav'], 'links' => [...$d['nav']['links'], siteDesignLink('propio-a', 'Promo', 'javascript:alert(1)')]]], 'design.nav.links.11.href'],
    'enlace propio con http' => [fn (array $d) => [...$d, 'footer' => [...$d['footer'], 'help' => [siteDesignLink('propio-a', 'Guía', 'http://guias.example.com')]]], 'design.footer.help.0.href'],
    'texto del enlace muy largo' => [fn (array $d) => [...$d, 'footer' => [...$d['footer'], 'explore' => [siteDesignLink('propio-a', 'Promo', '/ofertas', str_repeat('a', SiteDesign::LINK_LABEL_MAX + 1))]]], 'design.footer.explore.0.label.en'],
    'página que no existe' => [fn (array $d) => [...$d, 'footer' => [...$d['footer'], 'explore' => [['id' => 'checkout', 'visible' => true]]]], 'design.footer.explore.0.id'],
    'página repetida en la columna' => [fn (array $d) => [...$d, 'footer' => [...$d['footer'], 'help' => [['id' => 'blog', 'visible' => true], ['id' => 'blog', 'visible' => false]]]], 'design.footer.help.1.id'],
    'página del pie en el menú' => [fn (array $d) => [...$d, 'nav' => [...$d['nav'], 'links' => [...$d['nav']['links'], ['id' => 'claims', 'visible' => true]]]], 'design.nav.links.11.id'],
    'demasiados enlaces propios en el menú' => [fn (array $d) => [...$d, 'nav' => [...$d['nav'], 'links' => [...$d['nav']['links'], ...array_map(fn (int $n): array => siteDesignLink("propio-{$n}", "Enlace {$n}", '/ofertas'), range(1, SiteDesign::MAX_NAV_CUSTOM + 1))]]], 'design.nav.links'],
    'columna del pie muy larga' => [fn (array $d) => [...$d, 'footer' => [...$d['footer'], 'explore' => array_map(fn (int $n): array => siteDesignLink("propio-{$n}", "Enlace {$n}", '/ofertas'), range(1, SiteDesign::MAX_FOOTER_LINKS + 1))]], 'design.footer.explore'],
]);

function siteDesignFree(string $type, array $fields = [], string $id = ''): array
{
    $base = [
        'texto_imagen' => ['title' => ['es' => 'Nuestra historia', 'en' => 'Our story'], 'body' => ['es' => 'Guías cusqueños desde 2009.', 'en' => 'Local guides since 2009.'], 'image_side' => 'derecha', 'cta_label' => ['es' => 'Conócenos', 'en' => 'Meet us'], 'cta_href' => '/nosotros'],
        'testimonios' => ['title' => ['es' => '', 'en' => ''], 'items' => [['quote' => ['es' => 'Todo salió perfecto.', 'en' => 'Everything was perfect.'], 'name' => 'Ana Torres', 'origin' => ['es' => 'Lima, Perú', 'en' => 'Lima, Peru']]]],
        'llamada' => ['title' => ['es' => '¿Listo para viajar?', 'en' => 'Ready to travel?'], 'body' => ['es' => 'Te respondemos en 24 horas.', 'en' => ''], 'cta_label' => ['es' => 'Cotizar', 'en' => 'Get a quote'], 'cta_href' => '/viajes-a-medida', 'tone' => 'menu'],
        'ubicacion' => ['title' => ['es' => 'Visítanos', 'en' => 'Visit us'], 'address' => 'Calle Plateros 345, Cusco', 'lat' => -13.5164, 'lng' => -71.9785],
    ][$type];

    return ['id' => $id !== '' ? $id : 'libre-'.str_replace('_', '', $type), 'visible' => true, 'type' => $type, ...$base, ...$fields];
}

it('la portada nace sin secciones libres y un diseño guardado antes las deja igual', function () {
    actingAsSeed('U01');
    $data = siteDesignDraft();
    $stored = array_map(fn (string $id): array => ['id' => $id, 'visible' => $id !== 'offers'], array_reverse(array_keys(SiteDesign::SECTIONS)));

    expect($data['draft']['sections'])->toBe(SiteDesign::defaults()['sections'])
        ->and($data['catalog'])->toMatchArray(['max_free_sections' => SiteDesign::MAX_FREE_SECTIONS, 'max_testimonials' => SiteDesign::MAX_TESTIMONIALS])
        ->and(array_column($data['catalog']['free_section_types'], 'value'))->toBe(array_keys(SiteDesign::FREE_TYPES))
        ->and(SiteDesign::fill(['sections' => $stored])['sections'])->toBe($stored);
});

it('la agencia agrega secciones libres entre las fijas, los visitantes las ven al publicar y su imagen queda en uso', function () {
    Storage::fake((string) config('filesystems.default'));
    actingAsSeed('U01');
    $image = $this->post('/api/v1/admin/site-design/images', ['file' => UploadedFile::fake()->image('equipo.jpg', 1200, 900)], ['Accept' => 'application/json'])->assertCreated()->json('data');
    $data = siteDesignDraft();
    $design = $data['draft'];
    $story = siteDesignFree('texto_imagen', ['image_id' => $image['id']]);
    $hidden = siteDesignFree('llamada', ['visible' => false], 'libre-oculta');
    $design['sections'] = [$design['sections'][0], $story, siteDesignFree('testimonios'), ...array_slice($design['sections'], 1), siteDesignFree('llamada'), siteDesignFree('ubicacion'), $hidden];

    $saved = siteDesignSave($design, $data['lock_version'])->assertOk()->json('data');
    expect($saved['pending'])->toBe(['Secciones de la portada'])
        ->and($this->getJson('/api/v1/public/site', siteOf())->json('data.design.sections'))->toBe(SiteDesign::defaults()['sections']);

    $this->postJson('/api/v1/admin/site-design/publish', ['note' => 'Secciones libres'])->assertOk();
    $public = $this->getJson('/api/v1/public/site', siteOf())->assertOk()->json('data.design.sections');

    expect(array_column($public, 'id'))->toBe(['destinations', 'libre-textoimagen', 'libre-testimonios', 'featured', 'promos', 'offers', 'departures', 'reasons', 'reviews', 'newsletter', 'libre-llamada', 'libre-ubicacion'])
        ->and($public[1])->toMatchArray(['type' => 'texto_imagen', 'image_id' => $image['id'], 'image_side' => 'derecha', 'title' => ['es' => 'Nuestra historia', 'en' => 'Our story'], 'cta_href' => '/nosotros'])
        ->and($public[2]['items'])->toBe([['quote' => ['es' => 'Todo salió perfecto.', 'en' => 'Everything was perfect.'], 'name' => 'Ana Torres', 'origin' => ['es' => 'Lima, Perú', 'en' => 'Lima, Peru']]])
        ->and($public[10])->toMatchArray(['tone' => 'menu', 'cta_label' => ['es' => 'Cotizar', 'en' => 'Get a quote']])
        ->and($public[11])->toMatchArray(['address' => 'Calle Plateros 345, Cusco', 'lat' => -13.5164, 'lng' => -71.9785])
        ->and(siteDesignAudit('publicar')->before_value)->toBe('Secciones de la portada')
        ->and($this->deleteJson("/api/v1/admin/site-design/images/{$image['id']}"))->toBeApiError(422, 'SITE-BR-05');

    $preview = $this->getJson('/api/v1/admin/site-design/preview')->assertOk()->json('data.design.sections');
    expect(array_column($preview, 'id'))->not->toContain('libre-oculta')->and(array_column(siteDesignDraft()['draft']['sections'], 'id'))->toContain('libre-oculta');
});

it('las plantillas reordenan las secciones fijas sin mover ni perder las libres', function () {
    $sections = SiteDesign::normalize(['sections' => [['id' => 'destinations', 'visible' => true], siteDesignFree('llamada'), ...array_map(fn (string $id): array => ['id' => $id, 'visible' => true], array_slice(array_keys(SiteDesign::SECTIONS), 1))]])['sections'];
    $fixed = array_map(fn (string $id): array => ['id' => $id, 'visible' => $id !== 'reviews'], array_reverse(array_keys(SiteDesign::SECTIONS)));

    $reordered = SiteDesign::reorderFixed($sections, $fixed);

    expect(array_column($reordered, 'id'))->toBe(['newsletter', 'libre-llamada', 'reviews', 'reasons', 'departures', 'offers', 'promos', 'featured', 'destinations'])
        ->and(SiteDesign::fixedSections($reordered))->toBe($fixed);
});

it('valida las secciones libres', function (Closure $change, string $field) {
    actingAsSeed('U01');
    $data = siteDesignDraft();

    siteDesignSave($change($data['draft']), $data['lock_version'])->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    'tipo inexistente' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('llamada', ['type' => 'carrusel'])]], 'design.sections.8.type'],
    'texto con imagen sin imagen' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('texto_imagen', ['image_id' => null])]], 'design.sections.8.image_id'],
    'texto con imagen sin texto' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('texto_imagen', ['body' => ['es' => '', 'en' => 'Hi']])]], 'design.sections.8.body.es'],
    'botón sin texto' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('texto_imagen', ['cta_label' => ['es' => '', 'en' => '']])]], 'design.sections.8.cta_label.es'],
    'botón con enlace inseguro' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('llamada', ['cta_href' => 'javascript:alert(1)'])]], 'design.sections.8.cta_href'],
    'llamada sin botón' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('llamada', ['cta_label' => ['es' => '', 'en' => ''], 'cta_href' => ''])]], 'design.sections.8.cta_href'],
    'llamada sin título' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('llamada', ['title' => ['es' => '', 'en' => 'Ready?']])]], 'design.sections.8.title.es'],
    'título muy largo' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('llamada', ['title' => ['es' => str_repeat('a', SiteDesign::FREE_LIMITS['title'] + 1), 'en' => '']])]], 'design.sections.8.title.es'],
    'testimonios vacíos' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('testimonios', ['items' => []])]], 'design.sections.8.items'],
    'testimonio sin nombre' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('testimonios', ['items' => [['quote' => ['es' => 'Genial', 'en' => ''], 'name' => '', 'origin' => ['es' => '', 'en' => '']]]])]], 'design.sections.8.items.0.name'],
    'demasiados testimonios' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('testimonios', ['items' => array_fill(0, SiteDesign::MAX_TESTIMONIALS + 1, ['quote' => ['es' => 'Genial', 'en' => ''], 'name' => 'Ana', 'origin' => ['es' => '', 'en' => '']])])]], 'design.sections.8.items'],
    'ubicación sin dirección' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('ubicacion', ['address' => ''])]], 'design.sections.8.address'],
    'latitud sin longitud' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('ubicacion', ['lng' => null])]], 'design.sections.8.lng'],
    'latitud fuera de rango' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('ubicacion', ['lat' => 120])]], 'design.sections.8.lat'],
    'identificador inválido' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], siteDesignFree('llamada', [], 'otra-cosa')]], 'design.sections.8.id'],
    'demasiadas secciones libres' => [fn (array $d) => [...$d, 'sections' => [...$d['sections'], ...array_map(fn (int $n): array => siteDesignFree('llamada', [], "libre-{$n}"), range(1, SiteDesign::MAX_FREE_SECTIONS + 1))]], 'design.sections'],
]);

it('un diseño guardado antes de los enlaces propios agrega Blog, Nosotros y Aventuras ocultos y las columnas de siempre', function () {
    $links = array_map(fn (string $id): array => ['id' => $id, 'visible' => $id !== 'transfers'], ['contact', 'destinations', 'tours', 'packages', 'experiences', 'transfers', 'offers', 'tailored']);
    $filled = SiteDesign::fill(['theme' => ['style' => 'actual'], 'nav' => ['links' => $links, 'show_cart' => false], 'footer' => ['show_fx' => false, 'social' => ['instagram' => 'https://instagram.com/andes']]]);

    expect(array_slice($filled['nav']['links'], 0, 8))->toBe($links)
        ->and(array_slice($filled['nav']['links'], 8))->toBe([['id' => 'blog', 'visible' => false], ['id' => 'about', 'visible' => false], ['id' => 'adventures', 'visible' => false]])
        ->and($filled['nav']['show_cart'])->toBeFalse()
        ->and($filled['footer']['show_fx'])->toBeFalse()
        ->and($filled['footer']['explore'])->toBe(SiteDesign::defaults()['footer']['explore'])
        ->and($filled['footer']['help'])->toBe(SiteDesign::defaults()['footer']['help']);
});
