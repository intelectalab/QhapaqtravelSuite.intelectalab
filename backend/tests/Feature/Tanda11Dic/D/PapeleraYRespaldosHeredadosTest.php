<?php

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Cache::setDefaultDriver('array');
});

it('el nombre de un registro en la papelera abre una vista de solo lectura sin secretos', function () {
    actingAsSeed('U01');
    $this->postJson('/api/v1/crm/clients/CLI-0011/archive', ['reason' => 'Prueba de la papelera de la tanda D.'])->assertOk();
    $item = collect($this->getJson('/api/v1/admin/trash')->assertOk()->json('data'))->firstWhere('table', 'crm_clients');

    $view = $this->getJson("/api/v1/admin/trash/crm_clients/{$item['id']}")->assertOk()->json('data');
    $keys = collect($view['fields'])->pluck('key')->all();

    expect($view['label'])->toBe($item['label'])
        ->and($view['deleted_at'])->not->toBeNull()
        ->and($keys)->not->toContain('id')->not->toContain('tenant_id')
        ->and(collect($keys)->filter(fn (string $key) => preg_match('/password|token|secret/', $key))->all())->toBe([]);

    expect($this->getJson('/api/v1/admin/trash/crm_clients/'.withinTenant(tenantA(), fn () => DB::table('crm_clients')->whereNull('deleted_at')->value('id'))))->toBeApiError(404)
        ->and($this->getJson('/api/v1/admin/trash/iam_users/'.$item['id']))->toBeApiError(404);

    actingAsTenantBAdmin();
    expect($this->getJson("/api/v1/admin/trash/crm_clients/{$item['id']}"))->toBeApiError(404);
});

it('la consola lista las copias heredadas .sql.gz en modo consulta', function () {
    $folder = storage_path('app/tanda-d-heredadas');
    @mkdir($folder, 0775, true);
    file_put_contents($folder.'/kipucontrol-20261101-0300.sql.gz', gzencode('select 1;'));
    file_put_contents($folder.'/notas.txt', 'no es copia');
    config(['backups.legacy_path' => $folder, 'backups.legacy_host_path' => '/var/backups/kipucontrol']);
    actingAsPlatform();

    $items = $this->getJson('/api/v1/platform/backups/legacy')->assertOk()->json('data');

    expect($items)->toHaveCount(1)
        ->and($items[0]['name'])->toBe('kipucontrol-20261101-0300.sql.gz')
        ->and($items[0]['host_path'])->toBe('/var/backups/kipucontrol/kipucontrol-20261101-0300.sql.gz')
        ->and($items[0]['readonly'])->toBeTrue();

    config(['backups.legacy_path' => storage_path('app/no-existe')]);
    expect($this->getJson('/api/v1/platform/backups/legacy')->json('data'))->toBe([]);
});
