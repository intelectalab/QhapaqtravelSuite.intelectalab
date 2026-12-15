<?php

use App\Domain\Crm\Support\ClientDocument;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Fiscal\Ruc;
use App\Domain\Shared\Fiscal\RucRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

function f4tRucBody(array $extra = []): array
{
    return ['kind' => 'empresa', 'name' => 'Textiles del Sur S.A.C.', 'doc_type' => 'RUC', 'email' => 'ruc.'.Str::lower(Str::random(8)).'@prueba.pe', 'country' => 'Perú', 'confirm_duplicate' => true, ...$extra];
}

function f4tProviderBody(array $extra = []): array
{
    return ['name' => 'Transportes Andinos S.A.C.', 'type' => 'Transporte', 'ruc' => '20100047218', 'contact_name' => 'Rosa Quispe', 'contract_start' => '2026-01-01', 'contract_end' => '2027-12-31', 'currency' => 'PEN', ...$extra];
}

it('calcula el dígito verificador del RUC por módulo 11', function (string $ruc, bool $valid) {
    expect(Ruc::isValid($ruc))->toBe($valid);
})->with([
    'RUC de empresa real' => ['20100047218', true],
    'RUC de SUNAT' => ['20131312955', true],
    'resto 1 da dígito 0' => [Ruc::withCheckDigit('1010742187'), true],
    'último dígito cambiado' => ['20100047219', false],
    'prefijo inválido' => ['30100047218', false],
    'diez dígitos' => ['2010004721', false],
]);

it('rechaza en el alta de cliente un RUC con dígito verificador incorrecto, con mensaje claro', function () {
    actingAsSeed('U01');

    $response = $this->postJson('/api/v1/crm/clients', f4tRucBody(['doc_number' => '20100047219']));

    expect($response)->toBeApiError(422, 'CRM-BR-15');
    expect($response->json('message'))->toContain('dígito verificador');
    $this->postJson('/api/v1/crm/clients', f4tRucBody(['doc_number' => Ruc::withCheckDigit('20'.random_int(10000000, 99999999))]))->assertCreated();
});

it('el cliente con un RUC antiguo que no cumple el dígito se puede editar sin cambiarlo', function () {
    expect(ClientDocument::normalize('empresa', 'RUC', '20100047219', 'Perú', '20100047219'))->toBe('20100047219')
        ->and(fn () => ClientDocument::normalize('empresa', 'RUC', '20100047219', 'Perú', '20100047218'))->toThrow(ApiException::class);
});

it('el proveedor valida el dígito al crearlo y respeta el RUC antiguo al editarlo', function () {
    Queue::fake();
    lockCatalogProducts();
    actingAsSeed('U05');

    $this->postJson('/api/v1/catalog/providers', f4tProviderBody(['ruc' => '20100047219']))->assertStatus(422)->assertJsonPath('errors.ruc.0', Ruc::CHECK_MESSAGE);
    $ref = (string) $this->postJson('/api/v1/catalog/providers', f4tProviderBody())->assertCreated()->json('data.ref');

    withinTenant(tenantA(), fn () => DB::table('catalog_providers')->where('ref', $ref)->update(['ruc' => '20100047219']));
    $this->patchJson("/api/v1/catalog/providers/{$ref}", f4tProviderBody(['ruc' => '20100047219', 'city' => 'Cusco']))->assertOk();
    $this->patchJson("/api/v1/catalog/providers/{$ref}", f4tProviderBody(['ruc' => '20131312954']))->assertStatus(422)->assertJsonValidationErrors(['ruc']);
});

it('la factura del checkout del sitio rechaza un RUC mal tecleado', function () {
    $rules = fn (string $ruc) => validator(['ruc' => $ruc], ['ruc' => [new RucRule]]);

    expect($rules('20100047218')->passes())->toBeTrue()
        ->and($rules('20100047219')->errors()->first('ruc'))->toBe(Ruc::CHECK_MESSAGE)
        ->and($rules('3010004721')->errors()->first('ruc'))->toBe(Ruc::FORMAT_MESSAGE);
});
