<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function softDeleteClone(string $table, array $overrides): string
{
    $source = (array) DB::table($table)->whereNull('deleted_at')->orderBy('id')->first();
    unset($source['id'], $source['created_at'], $source['updated_at']);

    return (string) DB::table($table)->insertGetId([...$source, ...$overrides]);
}

function softDeleteProductCode(object $row): string
{
    return (string) DB::table('catalog_products')->where('id', $row->product_id)->value('code');
}

dataset('tablas con borrado', [
    'catalog_allotments' => ['catalog_allotments', 'DELETE', fn (object $r) => "/api/v1/catalog/allotments/{$r->code}", fn () => softDeleteClone('catalog_allotments', ['code' => 'CUP-2026-T01', 'valid_from' => '2031-01-01', 'valid_to' => '2031-12-31'])],
    'catalog_availability_ranges' => ['catalog_availability_ranges', 'DELETE', fn (object $r) => '/api/v1/catalog/products/'.softDeleteProductCode($r)."/availability-ranges/{$r->code}"],
    'catalog_destinations' => ['catalog_destinations', 'DELETE', fn (object $r) => "/api/v1/catalog/destinations/{$r->ref}"],
    'catalog_product_addons' => ['catalog_product_addons', 'DELETE', fn (object $r) => '/api/v1/catalog/products/'.softDeleteProductCode($r)."/addons/{$r->id}"],
    'catalog_product_b2b_rates' => ['catalog_product_b2b_rates', 'DELETE', fn (object $r) => '/api/v1/catalog/products/'.softDeleteProductCode($r).'/b2b-rates/'.DB::table('channel_b2b_agencies')->where('id', $r->agency_id)->value('code')],
    'catalog_product_categories' => ['catalog_product_categories', 'DELETE', fn (object $r) => "/api/v1/catalog/categories/{$r->ref}", fn () => DB::table('catalog_product_categories')->insertGetId(['ref' => 'CAT-T1', 'name' => 'Categoría de prueba'])],
    'catalog_product_promotions' => ['catalog_product_promotions', 'DELETE', fn (object $r) => '/api/v1/catalog/products/'.softDeleteProductCode($r)."/promotions/{$r->ref}"],
    'catalog_product_subcategories' => ['catalog_product_subcategories', 'DELETE', fn (object $r) => '/api/v1/catalog/categories/'.DB::table('catalog_product_categories')->where('id', $r->category_id)->value('ref')."/subcategories/{$r->id}"],
    'catalog_product_types' => ['catalog_product_types', 'DELETE', fn (object $r) => "/api/v1/catalog/product-types/{$r->id}"],
    'catalog_products' => ['catalog_products', 'DELETE', fn (object $r) => "/api/v1/catalog/products/{$r->code}"],
    'catalog_seasons' => ['catalog_seasons', 'DELETE', fn (object $r) => "/api/v1/catalog/seasons/{$r->ref}"],
    'cms_contents' => ['cms_contents', 'DELETE', fn (object $r) => "/api/v1/cms/contents/{$r->code}"],
    'collab_approval_rules' => ['collab_approval_rules', 'DELETE', fn (object $r) => "/api/v1/approval-rules/{$r->code}"],
    'crm_clients' => ['crm_clients', 'POST', fn (object $r) => "/api/v1/crm/clients/{$r->code}/archive"],
    'iam_sedes' => ['iam_sedes', 'DELETE', fn (object $r) => "/api/v1/iam/sedes/{$r->code}", fn () => DB::table('iam_sedes')->insertGetId(['code' => 'SED-T1', 'name' => 'Sede de prueba', 'address' => 'Av. Prueba 123', 'is_main' => false])],
    'integration_webhooks' => ['integration_webhooks', 'DELETE', fn (object $r) => "/api/v1/integrations/webhooks/{$r->code}"],
    'mkt_segments' => ['mkt_segments', 'DELETE', fn (object $r) => "/api/v1/marketing/segments/{$r->code}"],
    'ops_drivers' => ['ops_drivers', 'DELETE', fn (object $r) => "/api/v1/ops/resources/driver/{$r->id}"],
    'ops_guides' => ['ops_guides', 'DELETE', fn (object $r) => "/api/v1/ops/resources/guide/{$r->id}"],
    'ops_vehicles' => ['ops_vehicles', 'DELETE', fn (object $r) => "/api/v1/ops/resources/vehicle/{$r->id}"],
    'ops_order_tasks' => ['ops_order_tasks', 'DELETE', fn (object $r) => "/api/v1/ops/order-tasks/{$r->id}"],
    'ops_rooming_lists' => ['ops_rooming_lists', 'DELETE', fn (object $r) => "/api/v1/ops/rooming-lists/{$r->id}"],
    'quote_quotes' => ['quote_quotes', 'DELETE', fn (object $r) => "/api/v1/quotes/{$r->code}"],
]);

dataset('tablas sin borrado', [
    'booking_reservations' => ['booking_reservations', 'se cancela, no se borra'],
    'catalog_providers' => ['catalog_providers', 'se desactiva'],
    'catalog_services' => ['catalog_services', 'se desactiva'],
    'channel_b2b_agencies' => ['channel_b2b_agencies', 'borrar la deja inactiva con motivo'],
    'collab_reply_templates' => ['collab_reply_templates', 'sin ruta de borrado'],
    'crm_leads' => ['crm_leads', 'se descarta con estado'],
    'crm_opportunities' => ['crm_opportunities', 'se borra al archivar el cliente'],
    'crm_own_reviews' => ['crm_own_reviews', 'se oculta o rechaza'],
    'fin_commissions' => ['fin_commissions', 'se anula'],
    'fin_payables' => ['fin_payables', 'se anula'],
    'fin_receivables' => ['fin_receivables', 'se borra al archivar el cliente'],
    'fin_treasury_accounts' => ['fin_treasury_accounts', 'se desactiva'],
    'mkt_contacts_subscribers' => ['mkt_contacts_subscribers', 'se da de baja'],
    'ops_orders' => ['ops_orders', 'se cancela'],
    'ops_supplier_requests' => ['ops_supplier_requests', 'se cancela'],
    'supplier_invoices' => ['supplier_invoices', 'se observa o rechaza'],
]);

it('borrar marca deleted_at y conserva la fila', function (string $table, string $method, Closure $uri, ?Closure $fresh = null) {
    actingAsSeed('U01');
    $candidates = withinTenant(tenantA(), function () use ($table, $fresh) {
        $query = DB::table($table)->whereNull('deleted_at')->orderBy('id')->limit(25);

        return ($fresh === null ? $query : $query->where('id', $fresh()))->get();
    });
    expect($candidates)->not->toBeEmpty("La semilla no tiene filas en {$table}.");

    $tried = [];

    foreach ($candidates as $row) {
        $path = withinTenant(tenantA(), fn () => $uri($row));
        $headers = critical(isset($row->lock_version) ? (int) $row->lock_version : null);
        $response = $this->json($method, $path, ['reason' => 'Prueba de la papelera'], $headers);
        $tried[] = "{$path} → {$response->status()} ".substr((string) $response->getContent(), 0, 220);

        if ($response->isSuccessful()) {
            $after = withinTenant(tenantA(), fn () => DB::table($table)->where('id', $row->id)->first());
            expect($after)->not->toBeNull("{$table}: la fila se eliminó de verdad.")
                ->and($after->deleted_at)->not->toBeNull("{$table}: la fila no quedó marcada como borrada.");

            return;
        }
    }

    $this->fail("{$table}: ninguna fila se pudo borrar.\n".implode("\n", array_slice($tried, 0, 6)));
})->with('tablas con borrado');

it('las tablas sin ruta de borrado quedan documentadas', function (string $table, string $reason) {
    expect(DB::connection('pgsql_platform')->getSchemaBuilder()->hasColumn($table, 'deleted_at'))->toBeTrue()
        ->and($reason)->not->toBeEmpty();
})->with('tablas sin borrado');

it('borrar un producto no borra sus fotos del almacenamiento', function () {
    $disk = (string) config('filesystems.default');
    Storage::fake($disk);
    actingAsSeed('U01');
    $product = withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('status', 'DRAFT')->whereNull('deleted_at')->first());
    $path = "tenants/{$product->tenant_id}/catalog/foto-de-prueba.jpg";
    Storage::disk($disk)->put($path, 'foto');
    withinTenant(tenantA(), fn () => DB::table('catalog_product_media')->insert([
        'product_id' => $product->id, 'storage_path' => 'upload:foto-de-prueba', 'alt_text' => 'Foto', 'file_disk' => $disk, 'file_path' => $path,
    ]));

    $this->deleteJson("/api/v1/catalog/products/{$product->code}", ['reason' => 'Prueba de la papelera'], critical((int) $product->lock_version))->assertSuccessful();

    Storage::disk($disk)->assertExists($path);
});
