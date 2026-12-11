<?php

use App\Domain\SiteTemplates\Support\AiFactCheck;
use App\Jobs\RunAiTask;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    lockCatalogProducts();
    Storage::fake((string) config('filesystems.default'));
});

function tbProduct(): object
{
    return withinTenant(tenantA(), function (): object {
        $product = DB::table('catalog_products')->whereNull('deleted_at')->where('status', 'ACTIVE')->whereNotNull('slug')->orderBy('code')->first(['id', 'code', 'lock_version']);
        DB::table('catalog_product_media')->where('product_id', $product->id)->delete();
        DB::table('catalog_product_channels')->where('product_id', $product->id)->whereIn('channel', ['ecommerce', 'cms'])->update(['is_published' => false]);
        DB::table('catalog_products')->where('id', $product->id)->update(['is_ecommerce' => false]);

        return $product;
    });
}

function tbUpload(string $code, string $alt, array $fields = []): array
{
    return test()->post("/api/v1/catalog/products/{$code}/media", ['file' => UploadedFile::fake()->image('foto.jpg', 1200, 800), 'alt_text' => $alt, ...$fields], ['Accept' => 'application/json'])->assertCreated()->json('data');
}

function tbSetMinimum(int $minimum): void
{
    test()->patchJson('/api/v1/settings/catalog', ['site_min_photos' => $minimum], tbCatalogVersion())->assertOk();
}

function tbCatalogVersion(): array
{
    return ['If-Match' => (string) test()->getJson('/api/v1/settings')->assertOk()->json('data.sections.catalog.lock_version')];
}

function tbAudited(string $entity, string $id, string $after): bool
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => $entity, 'entity_id' => $id])->where('after_value', 'like', "%{$after}%")->exists());
}

function tbColca(): void
{
    withinTenant(tenantA(), function (): void {
        $arequipa = DB::table('catalog_destinations')->whereNull('deleted_at')->where('name', 'Arequipa')->first(['id', 'path', 'level']);

        if ($arequipa === null) {
            $root = DB::table('catalog_destinations')->whereNull('deleted_at')->where('level', 0)->first(['id', 'path']);
            $id = (string) DB::table('catalog_destinations')->insertGetId(['ref' => 'DEST-TB-AQP', 'parent_id' => $root?->id, 'name' => 'Arequipa', 'type' => 'Departamento', 'level' => $root ? 1 : 0, 'path' => $root ? "{$root->path} / Arequipa" : 'Arequipa']);
            $arequipa = DB::table('catalog_destinations')->where('id', $id)->first(['id', 'path', 'level']);
        }

        if (! DB::table('catalog_destinations')->whereNull('deleted_at')->where('name', 'Cañón del Colca')->exists()) {
            DB::table('catalog_destinations')->insert(['ref' => 'DEST-TB-COLCA', 'parent_id' => $arequipa->id, 'name' => 'Cañón del Colca', 'type' => 'Atracción', 'level' => $arequipa->level + 1, 'path' => "{$arequipa->path} / Cañón del Colca"]);
        }
    });
}

it('decisión 6: la agencia fija las fotos mínimas para publicar en el sitio, de 0 a 10 y 0 por defecto, y queda auditado', function () {
    actingAsSeed('U01');

    $this->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.sections.catalog.values.site_min_photos', 0);
    $this->getJson('/api/v1/catalog/products/form-options')->assertOk()->assertJsonPath('data.photo_rule', ['recommended' => 3, 'minimum' => 0]);

    $this->patchJson('/api/v1/settings/catalog', ['site_min_photos' => 11], tbCatalogVersion())->assertStatus(422)->assertJsonValidationErrors('site_min_photos');
    tbSetMinimum(3);

    $this->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.sections.catalog.values.site_min_photos', 3);
    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Configuración')->where('after_value', 'like', '%3%')->exists()))->toBeTrue();
});

it('decisión 6: con mínimo 0 publica con aviso; con un mínimo mayor bloquea solo el sitio y no las cotizaciones', function () {
    actingAsSeed('U01');
    $product = tbProduct();
    tbUpload($product->code, 'Vista del valle');

    $carousel = $this->getJson("/api/v1/catalog/carousels/{$product->code}")->assertOk()->json('data');
    expect($carousel['photo_rule'])->toBe(['recommended' => 3, 'minimum' => 0])->and($carousel['photos'])->toHaveCount(1);

    $this->putJson("/api/v1/catalog/products/{$product->code}/channels/ecommerce", ['published' => true])->assertOk();
    $this->putJson("/api/v1/catalog/products/{$product->code}/channels/ecommerce", ['published' => false])->assertOk();

    tbSetMinimum(2);
    $blocked = $this->putJson("/api/v1/catalog/products/{$product->code}/channels/ecommerce", ['published' => true]);
    expect($blocked)->toBeApiError(422, 'CAT-BR-29');
    expect($blocked->json('message'))->toContain('al menos 2 fotos visibles')->toContain('tiene 1')
        ->and($blocked->json('details'))->toMatchArray(['minimum' => 2, 'visible' => 1]);
    $this->putJson("/api/v1/catalog/products/{$product->code}/channels/cms", ['published' => true])->assertStatus(422);
    $this->putJson("/api/v1/catalog/products/{$product->code}/channels/quotes", ['published' => true])->assertOk();

    tbUpload($product->code, 'Foto interna', ['is_visible' => '0']);
    expect($this->putJson("/api/v1/catalog/products/{$product->code}/channels/ecommerce", ['published' => true]))->toBeApiError(422, 'CAT-BR-29');

    tbUpload($product->code, 'Grupo en el mirador');
    $this->putJson("/api/v1/catalog/products/{$product->code}/channels/ecommerce", ['published' => true])->assertOk();
    $this->getJson('/api/v1/catalog/carousels')->assertOk()->assertJsonPath('data.photo_rule.minimum', 2);
});

it('reordena todas las fotos del carrusel de un golpe, con la portada primero, y rechaza listas incompletas', function () {
    actingAsSeed('U01');
    $product = tbProduct();
    $cover = tbUpload($product->code, 'Portada');
    $second = tbUpload($product->code, 'Segunda');
    $third = tbUpload($product->code, 'Tercera');

    $photos = $this->postJson("/api/v1/catalog/products/{$product->code}/media/reorder", ['ids' => [$cover['id'], $third['id'], $second['id']]])->assertOk()->json('data');
    expect(array_column($photos, 'alt_text'))->toBe(['Portada', 'Tercera', 'Segunda'])
        ->and(tbAudited('Producto', $product->code, 'Reordenó las fotos del carrusel'))->toBeTrue();

    $this->postJson("/api/v1/catalog/products/{$product->code}/media/reorder", ['ids' => [$cover['id'], $third['id']]])->assertStatus(422);
    $this->postJson("/api/v1/catalog/products/{$product->code}/media/reorder", ['ids' => ['no-es-uuid']])->assertStatus(422);
});

it('decisión 7: borra a las 24 horas las fotos subidas en el asistente que nunca se guardaron', function () {
    actingAsSeed('U01');
    $product = tbProduct();
    $kept = tbUpload($product->code, 'Foto del carrusel');
    $orphan = tbUpload($product->code, 'Foto del asistente sin guardar', ['wizard' => '1']);
    $path = withinTenant(tenantA(), fn () => DB::table('catalog_product_media')->where('id', $orphan['id'])->value('file_path'));

    expect(withinTenant(tenantA(), fn () => DB::table('catalog_product_media')->where('id', $orphan['id'])->value('wizard_pending_at')))->not->toBeNull()
        ->and(withinTenant(tenantA(), fn () => DB::table('catalog_product_media')->where('id', $kept['id'])->value('wizard_pending_at')))->toBeNull();

    $this->artisan('catalog:purge-wizard-photos', ['--tenant' => tenantA()->code])->assertSuccessful();
    expect(withinTenant(tenantA(), fn () => DB::table('catalog_product_media')->where('id', $orphan['id'])->exists()))->toBeTrue();

    $this->travel(25)->hours();
    $this->artisan('catalog:purge-wizard-photos', ['--tenant' => tenantA()->code])->assertSuccessful();

    expect(withinTenant(tenantA(), fn () => DB::table('catalog_product_media')->where('id', $orphan['id'])->exists()))->toBeFalse()
        ->and(withinTenant(tenantA(), fn () => DB::table('catalog_product_media')->where('id', $kept['id'])->exists()))->toBeTrue()
        ->and(tbAudited('Producto', $product->code, 'se subió en el asistente y no se guardó en 24 horas'))->toBeTrue();
    Storage::disk((string) config('filesystems.default'))->assertMissing($path);
});

it('en la ficha se cambia la relación de un producto relacionado y se edita un grupo de personalización', function () {
    actingAsSeed('U01');
    $product = tbProduct();
    $other = withinTenant(tenantA(), fn () => DB::table('catalog_products')->whereNull('deleted_at')->where('status', 'ACTIVE')->where('id', '<>', $product->id)
        ->whereNotExists(fn ($query) => $query->from('catalog_product_related')->whereColumn('related_product_id', 'catalog_products.id')->where('product_id', $product->id))->orderBy('code')->value('code'));

    $this->postJson("/api/v1/catalog/products/{$product->code}/related", ['related_product_id' => $other, 'relation' => 'Complementario'])->assertCreated();
    $this->patchJson("/api/v1/catalog/products/{$product->code}/related/{$other}", ['relation' => 'Upsell'])->assertOk();
    expect(collect($this->getJson("/api/v1/catalog/products/{$product->code}/related")->assertOk()->json('data'))->firstWhere('product.code', $other)['relation'])->toBe('Upsell')
        ->and(tbAudited('Producto', $product->code, "{$other}"))->toBeTrue();
    $this->patchJson("/api/v1/catalog/products/{$product->code}/related/{$other}", ['relation' => 'Otro'])->assertStatus(422);

    $group = $this->postJson("/api/v1/catalog/products/{$product->code}/config-groups", ['name' => 'Almuerzo', 'options' => [['label' => 'Sin almuerzo', 'price_delta' => 0], ['label' => 'Con almuerzo', 'price_delta' => 35]]])->assertCreated()->json('data');
    $updated = $this->patchJson("/api/v1/catalog/products/{$product->code}/config-groups/{$group['id']}", ['name' => 'Almuerzo campestre', 'options' => [['label' => 'Sin almuerzo', 'price_delta' => 0], ['label' => 'Buffet', 'price_delta' => 40], ['label' => 'Vegetariano', 'price_delta' => 38]]])->assertOk()->json('data');

    expect($updated['name'])->toBe('Almuerzo campestre')->and(array_column($updated['options'], 'label'))->toBe(['Sin almuerzo', 'Buffet', 'Vegetariano']);
    $this->patchJson("/api/v1/catalog/products/{$product->code}/config-groups/{$group['id']}", ['name' => 'Solo una', 'options' => [['label' => 'A']]])->assertStatus(422);
    $this->getJson("/api/v1/catalog/products/{$product->code}/overview")->assertOk()->assertJsonFragment(['id' => $group['id'], 'name' => 'Almuerzo campestre']);
});

it('la importación muestra el nombre original del archivo, lleva el Colca a Arequipa y calcula la confianza con reglas', function () {
    tbColca();
    actingAsSeed('U01');
    $csv = "nombre,destino,dias,precio,moneda\nColca clásico 2 días,Cañón del Colca,2,390,PEN\nCaminata libre,,,,\n";

    $import = $this->post('/api/v1/catalog/imports', ['source_type' => 'csv', 'file' => UploadedFile::fake()->createWithContent('Tarifario 2027 agencia.csv', $csv)], [...critical(), 'Accept' => 'application/json'])->assertCreated()->json('data');
    $colca = collect($import['products'])->firstWhere('name', 'Colca clásico 2 días');
    $loose = collect($import['products'])->firstWhere('name', 'Caminata libre');

    expect($import['source'])->toBe('Tarifario 2027 agencia.csv')
        ->and($import['checks'])->toHaveKeys(['name', 'destination', 'duration', 'price', 'currency'])
        ->and($colca['destination'])->toBe('Arequipa')
        ->and($colca['place'])->toBe('Cañón del Colca')
        ->and($colca['destination_known'])->toBeTrue()
        ->and($colca['confidence'])->toEqual(1)
        ->and($loose['confidence'])->toBeLessThan(0.5)
        ->and($loose['checks']['price'])->toBeFalse();
    $this->getJson('/api/v1/catalog/imports')->assertOk()->assertJsonPath('data.imports.0.source', 'Tarifario 2027 agencia.csv');
});

it('el asistente, la importación y el texto con IA se encolan en la cola ai y responden sin esperar a OpenAI', function () {
    Queue::fake();
    actingAsSeed('U01');

    $request = $this->postJson('/api/v1/ai/requests', ['kind' => 'itinerary', 'prompt' => 'Itinerario de 3 días a Arequipa con el Colca'], critical())->assertSuccessful()->json('data');
    expect($request['status'])->toBe('pending');

    $import = $this->postJson('/api/v1/catalog/imports', ['source_type' => 'csv', 'content' => "nombre,destino\nCity tour,Cusco\n"], critical())->assertCreated()->json('data');
    expect($import['status'])->toBe('en_cola');

    $job = $this->postJson('/api/v1/cms/ai/jobs', ['kind' => 'mejorar_texto', 'target_type' => 'producto', 'target_id' => 'CUS-MAPI-FD', 'tone' => 'cercano'], critical())->assertStatus(202)->json('data');
    expect($job['status'])->toBe('en_cola');

    Queue::assertPushedOn('ai', RunAiTask::class, fn (RunAiTask $task) => $task->task === RunAiTask::ASSISTANT && $task->id === $request['id']);
    Queue::assertPushedOn('ai', RunAiTask::class, fn (RunAiTask $task) => $task->task === RunAiTask::IMPORT);
    Queue::assertPushedOn('ai', RunAiTask::class, fn (RunAiTask $task) => $task->task === RunAiTask::CONTENT);
});

it('la propuesta de contenido avisa que hay que revisar los datos y marca las cifras que no están en la ficha', function () {
    actingAsSeed('U01');

    $job = $this->postJson('/api/v1/cms/ai/jobs', ['kind' => 'mejorar_texto', 'target_type' => 'producto', 'target_id' => 'CUS-MAPI-FD', 'tone' => 'cercano'], critical())->assertStatus(202)->json('data');
    $shown = $this->getJson("/api/v1/cms/ai/jobs/{$job['code']}")->assertOk()->json('data');

    expect($shown['warning'])->toContain('solo los datos de la ficha')->and($shown)->toHaveKey('unverified');
    expect(AiFactCheck::unverified(['text' => 'Caminata de 4 horas hasta 4200 msnm por S/ 150.'], ['desc' => 'Caminata de 4 horas']))->toBe(['4200 msnm', 'S/ 150'])
        ->and(AiFactCheck::unverified(['text' => 'Salida a las 05:30 desde Cusco.'], ['meeting' => 'Recojo 05:30']))->toBe([]);
});
