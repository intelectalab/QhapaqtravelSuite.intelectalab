<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    lockCatalogProducts();
    Storage::fake((string) config('filesystems.default'));
});

function galleryProduct(): object
{
    return withinTenant(tenantA(), fn () => DB::table('catalog_products')->whereNull('deleted_at')->where('status', 'ACTIVE')->where('is_ecommerce', true)->whereNotNull('slug')->orderBy('code')->first(['id', 'code', 'slug', 'lock_version']));
}

function galleryUpload(string $code, array $fields = []): array
{
    return test()->post("/api/v1/catalog/products/{$code}/media", ['file' => UploadedFile::fake()->image('laguna.jpg', 1600, 900), 'alt_text' => 'Laguna al amanecer', ...$fields], ['Accept' => 'application/json'])->assertCreated()->json('data');
}

function galleryPublicMedia(string $slug): array
{
    return test()->getJson("/api/v1/public/products/{$slug}", siteOf())->assertOk()->json('data.product.media');
}

it('sube una foto, la guarda en el disco y la muestra en el sitio solo mientras está visible', function () {
    actingAsSeed('U01');
    $product = galleryProduct();
    expect(galleryPublicMedia($product->slug))->toBe([]);

    $photo = galleryUpload($product->code);
    expect($photo)->toMatchArray(['alt_text' => 'Laguna al amanecer', 'is_main' => true, 'is_visible' => true, 'uploaded' => true, 'file_name' => 'laguna.jpg', 'width' => 1600, 'height' => 900])
        ->and($photo['url'])->toStartWith('upload:');

    $key = substr($photo['url'], strlen('upload:'));
    $path = withinTenant(tenantA(), fn () => DB::table('catalog_product_media')->where('id', $photo['id'])->value('file_path'));
    Storage::disk((string) config('filesystems.default'))->assertExists($path);

    expect(galleryPublicMedia($product->slug))->toBe([['url' => $photo['url'], 'alt' => 'Laguna al amanecer']]);
    $this->get("/api/v1/public/site/product-photos/{$key}", siteOf())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get("/api/v1/public/site/product-photos/{$key}", siteOf('selva'))->assertNotFound();
    $this->get("/api/v1/catalog/products/{$product->code}/media/{$key}/file")->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    $this->patchJson("/api/v1/catalog/products/{$product->code}/media/{$photo['id']}", ['is_visible' => false])->assertOk()->assertJsonPath('data.is_visible', false);
    expect(galleryPublicMedia($product->slug))->toBe([])
        ->and(contractAuditOf($product->code, 'Ocultó en el sitio la imagen «Laguna al amanecer»'))->toBeTrue();
    $this->get("/api/v1/public/site/product-photos/{$key}", siteOf())->assertNotFound();
    $this->get("/api/v1/catalog/products/{$product->code}/media/{$key}/file")->assertOk();

    $this->deleteJson("/api/v1/catalog/products/{$product->code}/media/{$photo['id']}")->assertNoContent();
    Storage::disk((string) config('filesystems.default'))->assertMissing($path);
});

it('una foto subida oculta no entra al carrusel y las demás conservan su orden', function () {
    actingAsSeed('U01');
    $product = galleryProduct();

    $cover = galleryUpload($product->code, ['alt_text' => 'Vista del nevado']);
    $hidden = galleryUpload($product->code, ['alt_text' => 'Foto interna del bus', 'is_visible' => '0']);
    $third = galleryUpload($product->code, ['alt_text' => 'Grupo en la laguna']);

    expect($hidden['is_visible'])->toBeFalse()
        ->and(array_column(galleryPublicMedia($product->slug), 'alt'))->toBe(['Vista del nevado', 'Grupo en la laguna'])
        ->and(contractAuditOf($product->code, 'Subió la foto «Foto interna del bus» (oculta en el sitio)'))->toBeTrue();

    $this->patchJson("/api/v1/catalog/products/{$product->code}/media/{$third['id']}", ['is_main' => true])->assertOk();
    expect(array_column(galleryPublicMedia($product->slug), 'alt'))->toBe(['Grupo en la laguna', 'Vista del nevado'])
        ->and($cover['is_main'])->toBeTrue();
});

it('rechaza archivos que no son fotos y no deja archivos sueltos', function () {
    actingAsSeed('U01');
    $product = galleryProduct();

    expect($this->post("/api/v1/catalog/products/{$product->code}/media", ['file' => UploadedFile::fake()->create('lista.pdf', 20, 'application/pdf'), 'alt_text' => 'Lista de precios'], ['Accept' => 'application/json']))->toBeApiError(422, 'CAT-BR-29');
    expect($this->post("/api/v1/catalog/products/{$product->code}/media", ['file' => UploadedFile::fake()->image('laguna.jpg'), 'alt_text' => 'x'], ['Accept' => 'application/json']))->toBeApiError(422);
    expect($this->post("/api/v1/catalog/products/{$product->code}/media", ['alt_text' => 'Sin foto ni enlace'], ['Accept' => 'application/json']))->toBeApiError(422);

    expect(Storage::disk((string) config('filesystems.default'))->allFiles())->toBe([]);
});

it('el asistente conserva las fotos subidas y su visibilidad, y no acepta claves inventadas', function () {
    actingAsSeed('U01');
    $product = galleryProduct();
    $photo = galleryUpload($product->code);

    $editor = $this->getJson("/api/v1/catalog/products/{$product->code}/editor")->assertOk()->json('data');
    $content = $editor['content'];
    expect($content['media'])->toBe([['url' => $photo['url'], 'alt_text' => 'Laguna al amanecer', 'is_main' => true, 'is_visible' => true]]);

    $content['media'][0]['is_visible'] = false;
    $this->putJson("/api/v1/catalog/products/{$product->code}/content", ['lock_version' => galleryLock($product->id), ...$content], critical(galleryLock($product->id)))->assertOk();
    expect(withinTenant(tenantA(), fn () => DB::table('catalog_product_media')->where('id', $photo['id'])->value('is_visible')))->toBeFalse();

    $content['media'][] = ['url' => 'upload:019a0000-0000-7000-8000-000000000000', 'alt_text' => 'Clave inventada', 'is_main' => false];
    expect($this->putJson("/api/v1/catalog/products/{$product->code}/content", ['lock_version' => galleryLock($product->id), ...$content], critical(galleryLock($product->id))))->toBeApiError(422, 'CAT-BR-29');
});

it('el módulo Carruseles resume cada producto con sus fotos visibles y la portada', function () {
    actingAsSeed('U01');
    $product = galleryProduct();
    galleryUpload($product->code, ['alt_text' => 'Portada del tour']);
    galleryUpload($product->code, ['alt_text' => 'Foto oculta', 'is_visible' => '0']);

    $overview = $this->getJson('/api/v1/catalog/carousels')->assertOk()->json('data');
    $row = collect($overview['items'])->firstWhere('code', $product->code);
    expect($overview['subdomain'])->toBe('andes')
        ->and($row)->toMatchArray(['total' => 2, 'visible' => 1, 'on_site' => true])
        ->and($row['cover']['alt_text'])->toBe('Portada del tour')
        ->and(collect($overview['items'])->where('total', 0)->isNotEmpty())->toBeTrue();

    $detail = $this->getJson("/api/v1/catalog/carousels/{$product->code}")->assertOk()->json('data');
    expect($detail['product']['code'])->toBe($product->code)
        ->and(array_column($detail['photos'], 'alt_text'))->toBe(['Portada del tour', 'Foto oculta']);
    $this->getJson('/api/v1/catalog/carousels/NO-EXISTE')->assertNotFound();
});

function galleryLock(string $id): int
{
    return (int) withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('id', $id)->value('lock_version'));
}

function contractAuditOf(string $code, string $after): bool
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Producto', 'entity_id' => $code, 'after_value' => $after])->exists());
}
