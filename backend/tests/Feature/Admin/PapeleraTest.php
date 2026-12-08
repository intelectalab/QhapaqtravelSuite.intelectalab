<?php

declare(strict_types=1);

use App\Domain\Platform\Models\Tenant;
use Illuminate\Support\Facades\DB;

function trashClient(string $code, ?Tenant $tenant = null): object
{
    $tenant ??= tenantA();
    $admin = seedUser('U01', $tenant);

    return withinTenant($tenant, function () use ($code, $admin) {
        DB::table('crm_clients')->where('code', $code)->update(['deleted_at' => now()->subHour(), 'updated_by' => $admin->getKey()]);

        return DB::table('crm_clients')->where('code', $code)->first();
    });
}

function firstClientCode(?Tenant $tenant = null): string
{
    $tenant ??= tenantA();
    $owner = seedUser('U01', $tenant);

    return (string) withinTenant($tenant, function () use ($owner) {
        $code = DB::table('crm_clients')->whereNull('deleted_at')->orderBy('code')->value('code');

        if ($code === null) {
            $code = 'CLI-T001';
            DB::table('crm_clients')->insert(['code' => $code, 'kind' => 'persona', 'name' => 'Cliente de prueba', 'doc_type' => 'DNI', 'doc_number' => '40000001', 'email' => 'prueba@example.com', 'segment_code' => 'Retail', 'owner_id' => $owner->getKey()]);
        }

        return $code;
    });
}

it('lista solo lo borrado de la propia agencia', function () {
    $mine = trashClient(firstClientCode());
    $other = trashClient(firstClientCode(tenantB()), tenantB());
    actingAsSeed('U01');

    $rows = collect($this->getJson('/api/v1/admin/trash?page[size]=100')->assertOk()->json('data'));

    expect($rows->pluck('id'))->toContain((string) $mine->id)->not->toContain((string) $other->id);
    $row = $rows->firstWhere('id', (string) $mine->id);
    expect($row)->toMatchArray(['table' => 'crm_clients', 'module' => 'Clientes', 'can_restore' => true])
        ->and($row['label'])->toContain($mine->code)
        ->and($row['deleted_by'])->not->toBeEmpty();
});

it('filtra la papelera por módulo', function () {
    trashClient(firstClientCode());
    actingAsSeed('U01');

    $modules = collect($this->getJson('/api/v1/admin/trash?filter[module]=crm_clients&page[size]=100')->assertOk()->json('data'))->pluck('table')->unique()->values()->all();

    expect($modules)->toBe(['crm_clients']);
});

it('restaurar quita deleted_at y audita restaurar con antes y después', function () {
    $client = trashClient(firstClientCode());
    actingAsSeed('U01');

    $this->postJson("/api/v1/admin/trash/crm_clients/{$client->id}/restore", [], critical())->assertOk();

    expect(rowOf('crm_clients', $client->code)->deleted_at)->toBeNull()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['action' => 'restaurar', 'entity_id' => $client->code, 'is_critical' => true])->exists()))->toBeTrue();
});

it('no restaura si el código ya lo usa un registro vigente', function () {
    $client = withinTenant(tenantA(), fn () => DB::table('crm_clients')->whereNull('deleted_at')->whereNotNull('doc_number')->orderBy('code')->first());
    $twin = withinTenant(tenantA(), fn () => DB::table('crm_clients')->whereNull('deleted_at')->where('id', '<>', $client->id)->where('doc_type', $client->doc_type)->orderBy('code')->first());
    trashClient($client->code);
    withinTenant(tenantA(), fn () => DB::table('crm_clients')->where('id', $twin->id)->update(['doc_type' => $client->doc_type, 'doc_number' => $client->doc_number]));
    actingAsSeed('U01');

    $response = $this->postJson("/api/v1/admin/trash/crm_clients/{$client->id}/restore", [], critical());

    expect($response)->toBeApiError(409, 'TRASH_CONFLICT')
        ->and($response->json('message'))->toContain($client->doc_number)
        ->and(rowOf('crm_clients', $client->code)->deleted_at)->not->toBeNull();
});

it('pide restaurar primero el padre', function () {
    [$category, $sub] = withinTenant(tenantA(), function () {
        $category = DB::table('catalog_product_categories')->insertGetId(['ref' => 'CAT-T9', 'name' => 'Categoría papelera']);
        $sub = DB::table('catalog_product_subcategories')->insertGetId(['category_id' => $category, 'name' => 'Sub papelera']);
        DB::table('catalog_product_categories')->where('id', $category)->update(['deleted_at' => now()]);
        DB::table('catalog_product_subcategories')->where('id', $sub)->update(['deleted_at' => now()]);

        return [$category, $sub];
    });
    actingAsSeed('U01');

    $response = $this->postJson("/api/v1/admin/trash/catalog_product_subcategories/{$sub}/restore", [], critical());

    expect($response)->toBeApiError(409, 'TRASH_PARENT_DELETED')
        ->and($response->json('details.parent'))->toMatchArray(['table' => 'catalog_product_categories', 'id' => (string) $category]);
});

it('sin el permiso de la papelera responde 403', function () {
    $client = trashClient(firstClientCode());
    actingAsSeed('U03');

    expect($this->getJson('/api/v1/admin/trash'))->toBeApiError(403)
        ->and($this->postJson("/api/v1/admin/trash/crm_clients/{$client->id}/restore", [], critical()))->toBeApiError(403);
});

it('una tabla fuera del catálogo responde 404', function () {
    actingAsSeed('U01');

    expect($this->postJson('/api/v1/admin/trash/iam_users/'.seedUser('U03')->getKey().'/restore', [], critical()))->toBeApiError(404);
});

it('un registro de otra agencia responde 404', function () {
    $other = trashClient(firstClientCode(tenantB()), tenantB());
    actingAsSeed('U01');

    expect($this->postJson("/api/v1/admin/trash/crm_clients/{$other->id}/restore", [], critical()))->toBeApiError(404);
});
