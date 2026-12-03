<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

function crPaxRow(string $code): ?object
{
    $id = rowOf('catalog_products', $code)->id;

    return withinTenant(tenantA(), fn () => DB::table('catalog_pax_rules')->where('product_id', $id)->first());
}

function crSave(object $test, string $code, array $ratio): object
{
    $editor = $test->getJson("/api/v1/catalog/products/{$code}/editor")->assertOk();
    $lock = (int) $editor->json('data.lock_version');

    return $test->patchJson("/api/v1/catalog/products/{$code}", [...$editor->json('data.master'), 'child_ratio' => $ratio, 'lock_version' => $lock], critical($lock));
}

function crSimulate(object $test, string $code, int $adults, int $children): array
{
    return $test->postJson("/api/v1/catalog/products/{$code}/pax-rules/simulate", ['adt' => $adults, 'chd' => $children], critical())->assertOk()->json('data');
}

beforeEach(function () {
    lockCatalogProducts();
    Queue::fake();
});

it('muestra en el formulario la regla de adultos por niños que hereda de la agencia', function () {
    actingAsSeed('U01');

    $this->getJson('/api/v1/catalog/products/LOR-AMZ-4D/editor')->assertOk()
        ->assertJsonPath('data.child_ratio.inherited', true)
        ->assertJsonPath('data.child_ratio.enabled', true)
        ->assertJsonPath('data.child_ratio.adults', 1);
    $this->getJson('/api/v1/catalog/products/form-options')->assertOk()->assertJsonStructure(['data' => ['child_ratio' => ['enabled', 'adults', 'children']]]);
});

it('guarda desde el formulario un mínimo de adultos por cada grupo de niños y el motor lo exige', function () {
    actingAsSeed('U01');

    crSave($this, 'LOR-AMZ-4D', ['enabled' => true, 'adults' => 2, 'children' => 5])->assertOk();
    $row = crPaxRow('LOR-AMZ-4D');
    expect($row)->not->toBeNull()
        ->and((bool) $row->children_ratio_enabled)->toBeTrue()
        ->and((int) $row->adults_per_children)->toBe(2)
        ->and((int) $row->max_children_per_adult)->toBe(5)
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Producto')->where('entity_id', 'LOR-AMZ-4D')->where('action', 'reglas_pasajeros')->value('after_value')))->toBe('Mínimo 2 adultos por cada 5 niño(s)');

    $short = crSimulate($this, 'LOR-AMZ-4D', 3, 6);
    expect($short['ok'])->toBeFalse()
        ->and($short['errors'])->toContain('Se necesitan al menos 2 adultos por cada 5 niño(s): con 6 niño(s) van 4 adultos.')
        ->and(crSimulate($this, 'LOR-AMZ-4D', 4, 6)['errors'])->not->toContain('Se necesitan al menos 2 adultos por cada 5 niño(s): con 6 niño(s) van 4 adultos.')
        ->and(crSimulate($this, 'LOR-AMZ-4D', 2, 5)['errors'])->toBe([]);

    $this->getJson('/api/v1/catalog/products/LOR-AMZ-4D/editor')->assertOk()
        ->assertJsonPath('data.child_ratio.inherited', false)
        ->assertJsonPath('data.child_ratio.adults', 2)
        ->assertJsonPath('data.child_ratio.children', 5);
});

it('apaga la restricción y deja reservar cualquier cantidad de niños con un adulto', function () {
    actingAsSeed('U01');

    crSave($this, 'LOR-AMZ-4D', ['enabled' => false, 'adults' => 1, 'children' => 2])->assertOk();

    expect((bool) crPaxRow('LOR-AMZ-4D')->children_ratio_enabled)->toBeFalse()
        ->and(crSimulate($this, 'LOR-AMZ-4D', 1, 6)['errors'])->toBe([]);
    $this->getJson('/api/v1/catalog/products/LOR-AMZ-4D/pax-rules')->assertOk()->assertJsonPath('data.effective.children_ratio_enabled', false);
});

it('no toca las reglas si el formulario no cambia la proporción y valida los rangos', function () {
    actingAsSeed('U01');
    crSave($this, 'LOR-AMZ-4D', ['enabled' => true, 'adults' => 1, 'children' => 2])->assertOk();
    expect(crPaxRow('LOR-AMZ-4D'))->toBeNull();

    crSave($this, 'LOR-AMZ-4D', ['enabled' => true, 'adults' => 0, 'children' => 11])->assertStatus(422)->assertJsonValidationErrors(['child_ratio.adults', 'child_ratio.children']);
});

it('el panel de pasajeros guarda la proporción y la clásica de un adulto mantiene su mensaje', function () {
    actingAsSeed('U01');
    $lock = (int) rowOf('catalog_products', 'CUS-GAS-EXP')->lock_version;
    $body = ['adult_min_age' => 12, 'child_min_age' => 4, 'child_max_age' => 11, 'infant_max_age' => 3, 'child_pays' => true, 'child_price_pct' => 50, 'infant_allowed' => true, 'infant_pays' => false, 'max_children_per_adult' => 3, 'max_infants_per_adult' => 1, 'min_adults' => 1, 'children_ratio_enabled' => true, 'adults_per_children' => 1];

    $this->putJson('/api/v1/catalog/products/CUS-GAS-EXP/pax-rules', $body, critical($lock))->assertOk()
        ->assertJsonPath('data.values.adults_per_children', 1)
        ->assertJsonPath('data.effective.max_children_per_adult', 3);

    expect(crSimulate($this, 'CUS-GAS-EXP', 1, 4)['errors'])->toContain('Máximo 3 niño(s) de 4 a 11 años por cada adulto.');
    $this->putJson('/api/v1/catalog/products/CUS-GAS-EXP/pax-rules', [...$body, 'adults_per_children' => 11], critical())->assertStatus(422)->assertJsonValidationErrors('adults_per_children');
});
