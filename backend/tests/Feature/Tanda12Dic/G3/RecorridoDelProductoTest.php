<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(fn () => lockPlatformBilling());

function g3Stops(string $product = 'CUS-HUM-FD'): array
{
    return test()->getJson("/api/v1/catalog/products/{$product}/route-stops")->assertOk()->json('data.items');
}

function g3AddStop(string $name, ?float $lat = null, ?float $lng = null, string $product = 'CUS-HUM-FD'): TestResponse
{
    return test()->postJson("/api/v1/catalog/products/{$product}/route-stops", ['name' => $name, 'lat' => $lat, 'lng' => $lng, 'lock_version' => (int) rowOf('catalog_products', $product)->lock_version]);
}

function g3FillStops(int $count, string $product = 'CUS-HUM-FD'): void
{
    $productId = rowOf('catalog_products', $product)->id;
    withinTenant(tenantA(), function () use ($count, $productId) {
        foreach (range(1, $count) as $position) {
            DB::table('catalog_product_route_stops')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => tenantA()->getKey(), 'product_id' => $productId, 'position' => $position, 'name' => "Parada {$position}"]);
        }
    });
}

it('POST, PATCH, reorder y DELETE de /api/v1/catalog/products/{code}/route-stops arman el recorrido y lo auditan', function () {
    actingAsSeed('U01');

    g3AddStop('Cusco', -13.5319, -71.9675)->assertCreated()->assertJsonPath('data.max', 30);
    g3AddStop('Mollepata', -13.5097, -72.5325)->assertCreated();
    $stops = g3AddStop('Laguna Humantay', -13.3876, -72.6058)->assertCreated()->json('data.items');

    expect(array_column($stops, 'name'))->toBe(['Cusco', 'Mollepata', 'Laguna Humantay'])
        ->and($stops[0]['lat'])->toEqual(-13.5319);

    $lock = (int) rowOf('catalog_products', 'CUS-HUM-FD')->lock_version;
    $this->patchJson("/api/v1/catalog/products/CUS-HUM-FD/route-stops/{$stops[1]['id']}", ['name' => 'Soraypampa', 'lat' => null, 'lng' => null, 'lock_version' => $lock])->assertOk();

    $lock = (int) rowOf('catalog_products', 'CUS-HUM-FD')->lock_version;
    $this->postJson('/api/v1/catalog/products/CUS-HUM-FD/route-stops/reorder', ['ids' => [$stops[2]['id'], $stops[1]['id'], $stops[0]['id']], 'lock_version' => $lock])->assertOk();

    $lock = (int) rowOf('catalog_products', 'CUS-HUM-FD')->lock_version;
    $this->deleteJson("/api/v1/catalog/products/CUS-HUM-FD/route-stops/{$stops[2]['id']}", ['lock_version' => $lock])->assertOk();

    $final = g3Stops();
    expect(array_column($final, 'name'))->toBe(['Soraypampa', 'Cusco'])
        ->and(array_column($final, 'position'))->toBe([1, 2])
        ->and($final[0]['lat'])->toBeNull()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Producto')->where('entity_id', 'CUS-HUM-FD')->where('after_value', 'like', '%Laguna Humantay%')->exists()))->toBeTrue();
});

it('las paradas validan nombre y coordenadas, el límite de 30 y el reorden completo', function () {
    actingAsSeed('U01');

    g3AddStop('Cusco', -13.53)->assertStatus(422)->assertJsonValidationErrors('lng');
    g3AddStop('C')->assertStatus(422)->assertJsonValidationErrors('name');
    g3AddStop('Cusco', -95.0, -71.0)->assertStatus(422)->assertJsonValidationErrors('lat');

    g3FillStops(2);
    $ids = array_column(g3Stops(), 'id');
    expect($this->postJson('/api/v1/catalog/products/CUS-HUM-FD/route-stops/reorder', ['ids' => [$ids[0]], 'lock_version' => (int) rowOf('catalog_products', 'CUS-HUM-FD')->lock_version]))->toBeApiError(422, 'CAT-RT-02');

    g3FillStops(30, 'CUS-MAPI-FD');
    expect(g3AddStop('Una más', product: 'CUS-MAPI-FD'))->toBeApiError(422, 'CAT-RT-01');
});

it('Ventas ve el recorrido pero no lo edita, y otra agencia no lo ve', function () {
    actingAsSeed('U03');
    g3Stops();
    $this->postJson('/api/v1/catalog/products/CUS-HUM-FD/route-stops', ['name' => 'Cusco'])->assertForbidden()->assertJsonPath('required_permissions', ['catalog.products.update']);

    actingAsTenantBAdmin();
    $this->getJson('/api/v1/catalog/products/CUS-HUM-FD/route-stops')->assertNotFound();
});

it('la portada pública trae el recorrido de los productos con dos paradas o más', function () {
    actingAsSeed('U01');
    g3AddStop('Cusco', -13.5319, -71.9675)->assertCreated();

    expect(collect($this->getJson('/api/v1/public/home', siteOf())->assertOk()->json('data.routes'))->pluck('slug'))->not->toContain('laguna-humantay-full-day');

    actingAsSeed('U01');
    g3AddStop('Laguna Humantay', -13.3876, -72.6058)->assertCreated();
    $route = collect($this->getJson('/api/v1/public/home', siteOf())->assertOk()->json('data.routes'))->firstWhere('slug', 'laguna-humantay-full-day');

    expect($route['stops'])->toBe([['name' => 'Cusco', 'lat' => -13.5319, 'lng' => -71.9675], ['name' => 'Laguna Humantay', 'lat' => -13.3876, 'lng' => -72.6058]]);
});

it('la sección libre mapa_rutas pide el producto y ofrece los recorridos en el estudio', function () {
    actingAsSeed('U01');
    g3AddStop('Cusco', -13.5319, -71.9675)->assertCreated();
    g3AddStop('Laguna Humantay', -13.3876, -72.6058)->assertCreated();

    $data = $this->getJson('/api/v1/admin/site-design')->assertOk()->json('data');
    $design = $data['draft'];
    $index = count($design['sections']);
    $design['sections'][] = ['id' => 'libre-mapa', 'visible' => true, 'type' => 'mapa_rutas', 'title' => ['es' => 'Así es el recorrido', 'en' => ''], 'product' => ''];

    $saved = $this->putJson('/api/v1/admin/site-design/draft', ['design' => $design, 'lock_version' => $data['lock_version']])->assertOk()->json('data');

    expect($saved['issues'])->toHaveKey("sections.{$index}.product")
        ->and(collect($data['routes'] ?? $this->getJson('/api/v1/admin/site-design')->json('data.routes'))->pluck('value'))->toContain('laguna-humantay-full-day');

    $data = $this->getJson('/api/v1/admin/site-design')->assertOk()->json('data');
    $design = $data['draft'];
    $design['sections'][$index]['product'] = 'laguna-humantay-full-day';

    expect($this->putJson('/api/v1/admin/site-design/draft', ['design' => $design, 'lock_version' => $data['lock_version']])->assertOk()->json('data.issues'))->not->toHaveKey("sections.{$index}.product");
});
