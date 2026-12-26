<?php

use App\Domain\Landing\Support\LandingSiteCatalog;
use App\Domain\Landing\Support\PlatformBlogImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

const LANDING_SITE = '/api/v1/platform/landing/site';

function landingSite(): array
{
    return test()->getJson(LANDING_SITE)->assertOk()->json('data');
}

function publishedSite(): array
{
    return test()->getJson('/api/v1/public/software/site-content')->assertOk()->json('data');
}

function saveLandingSection(string $page, string $section, array $values, ?int $version = null): TestResponse
{
    return test()->putJson(LANDING_SITE."/pages/{$page}/sections/{$section}", ['values' => $values], ['If-Match' => (string) ($version ?? landingSite()['lock_version'])]);
}

function landingPhoto(string $path = '', array $data = []): TestResponse
{
    return test()->post(LANDING_SITE."/photos{$path}", $data, ['Accept' => 'application/json']);
}

function landingField(string $page, string $section, string $field): array
{
    return app(LandingSiteCatalog::class)->fields()[LandingSiteCatalog::path($page, $section, $field)]['field'];
}

beforeEach(function () {
    Storage::fake((string) config('filesystems.default'));
});

it('sin nada guardado la web pública usa el contenido original', function () {
    expect(publishedSite())->toBe(['values' => [], 'order' => [], 'hidden' => [], 'photos' => [], 'library' => []]);
});

it('el contenido original cumple las mismas reglas que se piden al editar', function () {
    actingAsPlatform();
    $version = landingSite()['lock_version'];

    foreach (app(LandingSiteCatalog::class)->all()['pages'] as $page) {
        foreach ($page['sections'] as $section) {
            $values = array_column($section['fields'], 'default', 'key');

            if ($values !== []) {
                expect(saveLandingSection($page['key'], $section['key'], $values, $version))->toBeApiError(422, 'CFG-BR-01');
            }
        }
    }
});

it('guarda solo lo que cambia, lo publica, lo audita y vuelve al original', function () {
    actingAsPlatform();
    $title = landingField('inicio', 'portada', 'titulo')['default'];

    saveLandingSection('inicio', 'portada', ['titulo' => "  Tu agencia,\n en orden  ", 'etiqueta' => landingField('inicio', 'portada', 'etiqueta')['default']])->assertOk()->assertJsonPath('data.changed', ['titulo']);
    expect(publishedSite()['values'])->toBe(['inicio.portada.titulo' => "Tu agencia,\nen orden"]);

    $entry = landingSite()['history'][0];
    expect($entry)->toMatchArray(['entity' => 'Web pública', 'entity_id' => 'Portada › Encabezado › Título', 'before' => $title, 'after' => "Tu agencia,\nen orden"]);

    saveLandingSection('inicio', 'portada', ['titulo' => $title])->assertOk();
    expect(publishedSite()['values'])->toBe([]);

    saveLandingSection('inicio', 'portada', ['titulo' => 'Otro título'])->assertOk();
    $reset = LANDING_SITE.'/pages/inicio/sections/portada/reset';
    $this->postJson($reset, [], ['If-Match' => (string) landingSite()['lock_version']])->assertOk();
    expect(publishedSite()['values'])->toBe([])
        ->and($this->postJson($reset, [], ['If-Match' => (string) landingSite()['lock_version']]))->toBeApiError(422, 'CFG-BR-01');
});

it('valida largo, vacíos, etiquetas, listas, números y fotos con el campo señalado', function () {
    actingAsPlatform();

    saveLandingSection('inicio', 'portada', ['titulo' => '', 'etiqueta' => str_repeat('a', 61), 'texto' => 'Hola {dias}', 'foto' => 'no-existe'])
        ->assertStatus(422)->assertJsonValidationErrors(['values.titulo', 'values.etiqueta', 'values.texto', 'values.foto']);
    saveLandingSection('inicio', 'destinos', ['lista' => [['photo' => 'cusco', 'name' => 'Cusco', 'kind' => 'Full day']]])->assertStatus(422)->assertJsonValidationErrors(['values.lista']);
    saveLandingSection('inicio', 'salidas', ['filas' => [['trip' => 'A', 'leaves' => 'B', 'taken' => 99, 'seats' => 30, 'due' => 'C', 'status' => 'D', 'ready' => true], ['trip' => '', 'leaves' => 'B', 'taken' => 1, 'seats' => 30, 'due' => 'C', 'status' => 'D', 'ready' => false]]])
        ->assertStatus(422)->assertJsonValidationErrors(['values.filas.0.taken', 'values.filas.1.trip']);
    saveLandingSection('inicio', 'planes', ['texto' => ''])->assertOk();
    expect(publishedSite()['values'])->toBe(['inicio.planes.texto' => ''])
        ->and(saveLandingSection('inicio', 'nada', ['x' => 'y']))->toBeApiError(404)
        ->and(saveLandingSection('nada', 'portada', ['x' => 'y']))->toBeApiError(404);
});

it('las listas fijas conservan su identidad y no admiten más elementos', function () {
    actingAsPlatform();
    $areas = landingField('funciones', 'herramientas', 'areas')['default'];
    $areas[0] = [...$areas[0], 'id' => 'otra', 'title' => 'Vender más'];

    saveLandingSection('funciones', 'herramientas', ['areas' => $areas])->assertOk();
    expect(publishedSite()['values']['funciones.herramientas.areas'][0])->toMatchArray(['id' => 'vender', 'title' => 'Vender más']);
    saveLandingSection('funciones', 'herramientas', ['areas' => [...$areas, $areas[0]]])->assertStatus(422)->assertJsonValidationErrors(['values.areas']);
});

it('ordena y oculta solo las secciones que lo permiten', function () {
    actingAsPlatform();
    $order = app(LandingSiteCatalog::class)->movable('inicio');
    $save = fn (array $order, array $hidden): TestResponse => $this->putJson(LANDING_SITE.'/pages/inicio/layout', ['order' => $order, 'hidden' => $hidden], ['If-Match' => (string) landingSite()['lock_version']]);

    $save(array_reverse($order), ['destinos'])->assertOk();
    expect(publishedSite())->toMatchArray(['order' => ['inicio' => array_reverse($order)], 'hidden' => ['inicio' => ['destinos']]])
        ->and($save($order, ['portada']))->toBeApiError(422, 'LND-CNT-01')
        ->and($save(array_slice($order, 1), []))->toBeApiError(422, 'LND-CNT-01');

    $save($order, [])->assertOk();
    expect(publishedSite())->toMatchArray(['order' => [], 'hidden' => []]);
});

it('una versión vieja no pisa el cambio de otra persona', function () {
    actingAsPlatform();
    $version = landingSite()['lock_version'];

    saveLandingSection('blog', 'boletin', ['titulo' => 'Novedades'], $version)->assertOk();
    expect(saveLandingSection('blog', 'boletin', ['titulo' => 'Otra cosa'], $version))->toBeApiError(409, 'STALE_VERSION');
});

it('cambia una foto original, su texto alternativo y vuelve a la de antes', function () {
    actingAsPlatform();
    $disk = Storage::disk((string) config('filesystems.default'));

    landingPhoto('/paracas', ['file' => UploadedFile::fake()->image('paracas-real.jpg', 1600, 1200), 'alt' => 'Reserva Nacional de Paracas'])->assertOk();
    $photo = publishedSite()['photos']['paracas'];
    expect($photo['alt'])->toBe('Reserva Nacional de Paracas');
    $this->get("/api/v1/public/blog/images/{$photo['image']}")->assertOk();

    landingPhoto('/paracas', ['file' => UploadedFile::fake()->image('otra.jpg', 1600, 1200), 'alt' => 'Reserva Nacional de Paracas'])->assertOk();
    $this->get("/api/v1/public/blog/images/{$photo['image']}")->assertNotFound();
    expect(landingPhoto('/paracas', ['alt' => 'Reserva Nacional de Paracas']))->toBeApiError(422, 'CFG-BR-01')
        ->and(landingPhoto('/paracas', ['file' => UploadedFile::fake()->create('nota.pdf', 20, 'application/pdf')]))->toBeApiError(422)
        ->and(landingPhoto('/no-existe', ['alt' => 'x']))->toBeApiError(404);

    $this->deleteJson(LANDING_SITE.'/photos/paracas')->assertOk();
    expect(publishedSite()['photos'])->toBe([])
        ->and($disk->allFiles('platform/blog/'.PlatformBlogImages::LANDING))->toBe([])
        ->and($this->deleteJson(LANDING_SITE.'/photos/paracas'))->toBeApiError(422, 'CFG-BR-01');
});

it('una foto agregada se usa en una sección y no se borra mientras esté en uso', function () {
    actingAsPlatform();
    saveLandingSection('blog', 'boletin', ['titulo' => 'Novedades'])->assertOk();
    $version = landingSite()['lock_version'];
    $key = landingPhoto('', ['file' => UploadedFile::fake()->image('ayacucho.jpg', 1200, 900), 'alt' => 'Plaza de Ayacucho'])->assertCreated()->json('data.key');
    $trips = landingField('inicio', 'destinos', 'lista')['default'];

    expect(landingSite()['lock_version'])->toBe($version);
    saveLandingSection('inicio', 'destinos', ['lista' => [...$trips, ['photo' => $key, 'name' => 'Ayacucho', 'kind' => 'Fin de semana']]])->assertOk();
    expect(landingSite()['usages'][$key])->toBe([['page' => 'inicio', 'section' => 'destinos', 'label' => 'Portada › Destinos']])
        ->and($this->deleteJson(LANDING_SITE."/photos/{$key}"))->toBeApiError(409, 'LND-CNT-03');

    saveLandingSection('inicio', 'destinos', ['lista' => $trips])->assertOk();
    $this->deleteJson(LANDING_SITE."/photos/{$key}")->assertOk();
    expect(publishedSite()['library'])->toBe([])
        ->and(DB::connection('pgsql_platform')->table('platform_blog_images')->where('id', $key)->exists())->toBeFalse();
});

it('solo la consola con permiso edita la web pública', function () {
    expect($this->getJson(LANDING_SITE))->toBeApiError(401);
    actingAsSeed('U01');
    expect($this->getJson(LANDING_SITE))->toBeApiError(403)
        ->and($this->deleteJson(LANDING_SITE.'/photos/paracas'))->toBeApiError(403);
});

it('el catálogo del servidor y el de la web son el mismo', function () {
    $web = base_path('../web/src/features/software/content/catalog.json');

    expect(json_decode((string) file_get_contents($web), true))->toBe(app(LandingSiteCatalog::class)->all());
})->skip(fn (): bool => ! is_file(base_path('../web/src/features/software/content/catalog.json')), 'La web no está montada en este contenedor.');
