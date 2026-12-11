<?php

use App\Domain\Site\Support\SiteDesign;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(fn () => lockPlatformBilling());

function a2Draft(): array
{
    return test()->getJson('/api/v1/admin/site-design')->assertOk()->json('data');
}

function a2Save(array $design, int $lock): TestResponse
{
    return test()->putJson('/api/v1/admin/site-design/draft', ['design' => $design, 'lock_version' => $lock]);
}

function a2Free(string $type, array $fields = [], string $id = ''): array
{
    $base = [
        'texto_imagen' => ['title' => ['es' => 'Nuestra historia', 'en' => 'Our story'], 'body' => ['es' => 'Guías cusqueños.', 'en' => ''], 'image_id' => null],
        'llamada' => ['title' => ['es' => '¿Listo?', 'en' => ''], 'cta_label' => ['es' => 'Cotizar', 'en' => ''], 'cta_href' => '/viajes-a-medida'],
        'ubicacion' => ['title' => ['es' => 'Visítanos', 'en' => ''], 'address' => 'Plateros 345, Cusco'],
        'testimonios' => ['items' => [['quote' => ['es' => 'Todo perfecto.', 'en' => ''], 'name' => 'Ana', 'origin' => ['es' => '', 'en' => '']]]],
        'servicios' => ['title' => ['es' => 'Lo que hacemos', 'en' => 'What we do']],
        'colecciones' => ['title' => ['es' => '', 'en' => ''], 'category' => 'Cultural'],
        'horarios_hoy' => [],
        'prensa' => ['items' => [['quote' => ['es' => 'La mejor agencia del Cusco', 'en' => 'The best agency in Cusco'], 'name' => 'El Comercio', 'origin' => ['es' => 'Marzo de 2026', 'en' => 'March 2026'], 'href' => 'https://elcomercio.pe/nota']]],
        'clientes' => ['items' => [['name' => 'Minera Andina', 'quote' => ['es' => '', 'en' => ''], 'origin' => ['es' => '', 'en' => '']]]],
        'casos' => ['items' => [['quote' => ['es' => 'Organizamos el viaje de fin de año de 40 personas.', 'en' => ''], 'name' => 'Colegio San Andrés', 'origin' => ['es' => 'Viaje de promoción', 'en' => 'Class trip']]]],
    ][$type];

    return ['id' => $id !== '' ? $id : 'libre-'.str_replace('_', '', $type), 'visible' => true, 'type' => $type, ...$base, ...$fields];
}

it('una sección libre recién agregada se guarda vacía sin errores y devuelve lo que falta como aviso', function () {
    actingAsSeed('U01');
    $data = a2Draft();
    $design = $data['draft'];
    $design['sections'][] = ['id' => 'libre-nueva', 'visible' => true, 'type' => 'texto_imagen'];

    $saved = a2Save($design, $data['lock_version'])->assertOk()->json('data');

    expect($saved['issues'])->toHaveKeys(['sections.8.title.es', 'sections.8.body.es', 'sections.8.image_id'])
        ->and(a2Draft()['issues'])->toHaveKey('sections.8.image_id');
});

it('SITE-BR-08: no se publica con una sección visible incompleta, pero sí si está oculta', function () {
    actingAsSeed('U01');
    $data = a2Draft();
    $design = $data['draft'];
    $design['sections'][] = ['id' => 'libre-nueva', 'visible' => true, 'type' => 'llamada'];
    a2Save($design, $data['lock_version'])->assertOk();

    $response = $this->postJson('/api/v1/admin/site-design/publish', []);
    expect($response)->toBeApiError(422, 'SITE-BR-08')
        ->and($response->json('details.issues'))->toHaveKeys(['sections.8.title.es', 'sections.8.cta_label.es', 'sections.8.cta_href']);

    $data = a2Draft();
    $design = $data['draft'];
    $design['sections'][8]['visible'] = false;
    a2Save($design, $data['lock_version'])->assertOk();

    $this->postJson('/api/v1/admin/site-design/publish', [])->assertOk();
});

it('valida al publicar lo que falta en cada tipo de sección', function (array $section, string $field) {
    actingAsSeed('U01');
    $data = a2Draft();
    $design = $data['draft'];
    $design['sections'][] = $section;
    a2Save($design, $data['lock_version'])->assertOk();

    expect($this->postJson('/api/v1/admin/site-design/publish', [])->json('details.issues'))->toHaveKey($field);
})->with([
    'texto con imagen sin imagen' => [a2Free('texto_imagen'), 'sections.8.image_id'],
    'texto con imagen sin texto' => [a2Free('texto_imagen', ['body' => ['es' => '', 'en' => 'Hi']]), 'sections.8.body.es'],
    'llamada sin título' => [a2Free('llamada', ['title' => ['es' => '', 'en' => 'Ready?']]), 'sections.8.title.es'],
    'llamada sin botón' => [a2Free('llamada', ['cta_label' => ['es' => '', 'en' => ''], 'cta_href' => '']), 'sections.8.cta_href'],
    'testimonios vacíos' => [a2Free('testimonios', ['items' => []]), 'sections.8.items'],
    'testimonio sin nombre' => [a2Free('testimonios', ['items' => [['quote' => ['es' => 'Genial', 'en' => ''], 'name' => '', 'origin' => ['es' => '', 'en' => '']]]]), 'sections.8.items.0.name'],
    'ubicación sin dirección' => [a2Free('ubicacion', ['address' => '']), 'sections.8.address'],
    'latitud sin longitud' => [a2Free('ubicacion', ['lat' => -13.5]), 'sections.8.lng'],
    'colección sin categoría' => [a2Free('colecciones', ['category' => '']), 'sections.8.category'],
    'prensa sin notas' => [a2Free('prensa', ['items' => []]), 'sections.8.items'],
    'nota sin medio' => [a2Free('prensa', ['items' => [['quote' => ['es' => 'Titular', 'en' => ''], 'name' => '', 'origin' => ['es' => '', 'en' => '']]]]), 'sections.8.items.0.name'],
    'nota sin titular' => [a2Free('prensa', ['items' => [['quote' => ['es' => '', 'en' => ''], 'name' => 'RPP', 'origin' => ['es' => '', 'en' => '']]]]), 'sections.8.items.0.quote.es'],
    'clientes vacíos' => [a2Free('clientes', ['items' => []]), 'sections.8.items'],
    'caso sin historia' => [a2Free('casos', ['items' => [['quote' => ['es' => '', 'en' => ''], 'name' => 'Colegio', 'origin' => ['es' => '', 'en' => '']]]]), 'sections.8.items.0.quote.es'],
]);

it('al guardar solo se rechaza lo que rompe el formato: tipo, enlaces y topes', function (array $section, string $field) {
    actingAsSeed('U01');
    $data = a2Draft();
    $design = $data['draft'];
    $design['sections'][] = $section;

    a2Save($design, $data['lock_version'])->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    'enlace de prensa inseguro' => [a2Free('prensa', ['items' => [['quote' => ['es' => 'T', 'en' => ''], 'name' => 'RPP', 'origin' => ['es' => '', 'en' => ''], 'href' => 'javascript:alert(1)']]]), 'design.sections.8.items.0.href'],
    'demasiados clientes' => [a2Free('clientes', ['items' => array_fill(0, SiteDesign::MAX_ITEMS + 1, ['name' => 'Empresa', 'quote' => ['es' => '', 'en' => ''], 'origin' => ['es' => '', 'en' => '']])]), 'design.sections.8.items'],
    'demasiadas notas de prensa' => [a2Free('prensa', ['items' => array_fill(0, SiteDesign::ITEM_LIMITS['prensa'] + 1, ['name' => 'RPP', 'quote' => ['es' => 'T', 'en' => ''], 'origin' => ['es' => '', 'en' => '']])]), 'design.sections.8.items'],
    'categoría muy larga' => [a2Free('colecciones', ['category' => str_repeat('a', SiteDesign::FREE_LIMITS['category'] + 1)]), 'design.sections.8.category'],
]);

it('los tipos nuevos se guardan, se publican y la imagen del logo de un cliente queda en uso', function () {
    Storage::fake((string) config('filesystems.default'));
    actingAsSeed('U01');
    $logo = $this->post('/api/v1/admin/site-design/images', ['file' => UploadedFile::fake()->image('minera.png', 400, 200)], ['Accept' => 'application/json'])->assertCreated()->json('data');
    $data = a2Draft();
    $design = $data['draft'];
    $clients = a2Free('clientes', ['items' => [['name' => 'Minera Andina', 'image_id' => $logo['id'], 'href' => 'https://minera.pe', 'quote' => ['es' => '', 'en' => ''], 'origin' => ['es' => '', 'en' => '']]]]);
    $design['sections'] = [...$design['sections'], a2Free('servicios'), a2Free('colecciones'), a2Free('horarios_hoy'), a2Free('prensa'), $clients, a2Free('casos')];

    a2Save($design, $data['lock_version'])->assertOk()->assertJsonPath('data.issues', []);
    $this->postJson('/api/v1/admin/site-design/publish', ['note' => 'Secciones nuevas'])->assertOk();

    $public = collect($this->getJson('/api/v1/public/site', siteOf())->assertOk()->json('data.design.sections'))->keyBy('id');

    expect($public['libre-colecciones']['category'])->toBe('Cultural')
        ->and($public['libre-prensa']['items'][0])->toMatchArray(['name' => 'El Comercio', 'href' => 'https://elcomercio.pe/nota', 'quote' => ['es' => 'La mejor agencia del Cusco', 'en' => 'The best agency in Cusco']])
        ->and($public['libre-clientes']['items'][0]['image_id'])->toBe($logo['id'])
        ->and($public['libre-horarioshoy'])->toMatchArray(['type' => 'horarios_hoy'])
        ->and($this->deleteJson("/api/v1/admin/site-design/images/{$logo['id']}"))->toBeApiError(422, 'SITE-BR-05');
});

it('la portada pública trae los datos reales para servicios, colecciones y salidas de hoy', function () {
    freezeBusinessToday();
    $today = now('America/Lima')->toDateString();
    withinTenant(tenantA(), function () use ($today): void {
        $productId = DB::table('catalog_product_departures as d')->join('catalog_products as p', 'p.id', '=', 'd.product_id')->whereNotNull('p.slug')->value('d.product_id');
        DB::table('catalog_product_departures')->insert(['ref' => 'SAL-A2-HOY', 'product_id' => $productId, 'departure_date' => $today, 'departure_time' => '08:30', 'capacity' => 12, 'sold' => 3, 'status' => 'abierta', 'meeting_point' => 'Plaza de Armas']);
    });

    $home = $this->getJson('/api/v1/public/home', siteOf())->assertOk()->json('data');

    expect($home)->toHaveKeys(['kinds', 'collections', 'today'])
        ->and(collect($home['kinds'])->sum('count'))->toBeGreaterThan(0)
        ->and($home['kinds'][0])->toHaveKeys(['kind', 'count', 'from', 'image'])
        ->and($home['collections'][0])->toHaveKeys(['category', 'count', 'items'])
        ->and(collect($home['collections'])->pluck('category')->all())->toBe(collect($home['collections'])->pluck('category')->sort()->values()->all())
        ->and(collect($home['today'])->every(fn (array $departure): bool => $departure['date'] === $today))->toBeTrue()
        ->and(collect($home['today'])->firstWhere('ref', 'SAL-A2-HOY'))->toMatchArray(['time' => '08:30', 'meeting_point' => 'Plaza de Armas', 'spots' => 9]);

    actingAsSeed('U01');
    expect(a2Draft()['collections'])->not->toBeEmpty()->and(a2Draft()['collections'][0])->toHaveKeys(['value', 'label', 'count']);
});
