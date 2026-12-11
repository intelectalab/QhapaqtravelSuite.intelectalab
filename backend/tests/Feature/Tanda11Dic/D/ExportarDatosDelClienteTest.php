<?php

use App\Jobs\BuildClientDataExport;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Cache::setDefaultDriver('array');
});

function tandaDBuildExport(string $id): void
{
    withinTenant(tenantA(), fn () => app()->call([(new BuildClientDataExport($id))->forTenant((string) tenantA()->getKey()), 'handle']));
}

it('arma el paquete ARCO del cliente en la cola, con datos, resumen y documentos, y lo descarga con un enlace firmado y auditado', function () {
    actingAsSeed('U01');
    Queue::fake();

    $export = $this->postJson('/api/v1/crm/clients/CLI-0008/data-exports', [])->assertStatus(202)->json('data');
    expect($export['status'])->toBe('en_cola')->and($export['code'])->toStartWith('DAT-');
    Queue::assertPushed(BuildClientDataExport::class, fn (BuildClientDataExport $job): bool => $job->exportId === $export['id']);
    expect($this->postJson('/api/v1/crm/clients/CLI-0008/data-exports', []))->toBeApiError(409, 'ARCO-06');

    tandaDBuildExport($export['id']);

    $list = $this->getJson('/api/v1/crm/clients/CLI-0008/data-exports')->assertOk()->json('data');
    expect($list[0]['status'])->toBe('disponible')->and($list[0]['size_bytes'])->toBeGreaterThan(0);

    $row = withinTenant(tenantA(), fn () => DB::table('crm_data_exports')->where('id', $export['id'])->first());
    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($row->file_path));
    $data = json_decode((string) $zip->getFromName('datos.json'), true);
    expect($zip->locateName('resumen.pdf'))->not->toBeFalse()
        ->and($zip->locateName('LEEME.txt'))->not->toBeFalse()
        ->and($data['cliente']['code'] ?? $data['cliente']['name'] ?? null)->not->toBeNull()
        ->and($data)->toHaveKeys(['reservas', 'pagos', 'mensajes', 'contactos']);
    $zip->close();

    $link = $this->getJson("/api/v1/crm/data-exports/{$export['id']}/download")->assertOk()->json('data');
    expect($link['url'])->toContain('signature=')
        ->and(tandaDAudit(['entity' => 'Datos del cliente', 'entity_id' => 'CLI-0008', 'action' => 'exportar_solicitado']))->toBeTrue()
        ->and(tandaDAudit(['entity' => 'Datos del cliente', 'entity_id' => 'CLI-0008', 'action' => 'exportar']))->toBeTrue()
        ->and(tandaDAudit(['entity' => 'Datos del cliente', 'entity_id' => 'CLI-0008', 'action' => 'exportar_descargado']))->toBeTrue();
});

it('un paquete vencido ya no se descarga y queda marcado como vencido', function () {
    actingAsSeed('U01');
    Queue::fake();
    $export = $this->postJson('/api/v1/crm/clients/CLI-0008/data-exports', [])->assertStatus(202)->json('data');
    tandaDBuildExport($export['id']);
    withinTenant(tenantA(), fn () => DB::table('crm_data_exports')->where('id', $export['id'])->update(['expires_at' => now()->subDay()]));

    expect($this->getJson("/api/v1/crm/data-exports/{$export['id']}/download"))->toBeApiError(410, 'ARCO-07');
    expect($this->getJson('/api/v1/crm/clients/CLI-0008/data-exports')->json('data.0.status'))->toBe('vencido');
});

it('solo atiende una solicitud ARCO del mismo cliente y Ventas con cartera propia no exporta', function () {
    actingAsSeed('U01');
    Queue::fake();
    expect($this->postJson('/api/v1/crm/clients/CLI-0008/data-exports', ['case' => 'CAS-99999']))->toBeApiError(422, 'ARCO-04');

    actingAsSeed('U03');
    $denied = $this->postJson('/api/v1/crm/clients/CLI-0008/data-exports', []);
    expect($denied->status())->toBe(403)->and($denied->json('required_permissions'))->not->toBeEmpty();
    Queue::assertNothingPushed();
});

it('otra agencia no ve ni descarga el paquete', function () {
    actingAsSeed('U01');
    Queue::fake();
    $export = $this->postJson('/api/v1/crm/clients/CLI-0008/data-exports', [])->assertStatus(202)->json('data');
    tandaDBuildExport($export['id']);

    actingAsTenantBAdmin();
    expect($this->getJson("/api/v1/crm/data-exports/{$export['id']}/download"))->toBeApiError(404);
});
