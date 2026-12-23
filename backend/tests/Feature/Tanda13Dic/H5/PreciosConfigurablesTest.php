<?php

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    lockSeededBookings();
    Queue::fake();
    freezeBusinessToday();
    mergeTenantSetting('currency', ['price_with_tax' => true, 'rounding' => '0.01']);
    withinTenant(tenantA(), fn () => DB::table('catalog_dynamic_price_rules')->update(['active' => false]));
});

function h5DynamicRule(string $code, string $adjust, array $channels): void
{
    withinTenant(tenantA(), fn () => DB::table('catalog_dynamic_price_rules')->insert([
        'id' => (string) Str::uuid7(), 'code' => $code, 'name' => "Regla {$code}", 'basis' => 'dia_semana',
        'conditions' => json_encode(['weekdays' => [1, 2, 3, 4, 5, 6, 7]]), 'adjust_pct' => $adjust, 'floor_pct' => '-30', 'ceiling_pct' => '50',
        'priority' => 10, 'channels' => '{'.implode(',', $channels).'}', 'active' => true,
    ]));
}

function h5LimitRule(string $ref, string $kind, string $value): void
{
    withinTenant(tenantA(), fn () => DB::table('catalog_price_rules')->insert([
        'ref' => $ref, 'name' => "{$kind} de prueba", 'kind' => $kind, 'value' => $value, 'scope' => 'CUS-HUM-FD · PEN por pax',
        'product_id' => idOf('catalog_products', 'CUS-HUM-FD'), 'currency' => 'PEN', 'priority' => 1, 'status' => 'activa',
    ]));
}

function h5QuoteUnit(string $client = 'CLI-0003'): string
{
    $date = (string) departureRow('SAL-0403')->departure_date;

    return (string) test()->postJson('/api/v1/quotes/pricing/preview', [
        'client_code' => $client, 'title' => 'Laguna Humantay', 'currency' => 'PEN', 'travel_from' => $date, 'travel_to' => $date, 'pax_adt' => 2, 'tax_pct' => 18,
        'items' => [['product_code' => 'CUS-HUM-FD', 'date' => $date, 'qty' => 1, 'pax' => 2, 'segment' => 'Adulto']],
    ])->assertOk()->json('data.lines.0.unit_price');
}

function h5B2bPrice(): array
{
    return test()->postJson('/api/v1/b2b/reservations/quote-price', ['product' => 'CUS-HUM-FD', 'date' => '2026-10-06', 'adults' => 2])->assertOk()->json('data');
}

function h5Times(string $amount, string $factor): string
{
    return bcadd(bcmul($amount, $factor, 4), '0.005', 2);
}

function h5PatchPrices(string $section, array $changes): TestResponse
{
    $values = test()->getJson('/api/v1/settings')->json("data.sections.{$section}.values") ?? [];
    $version = (int) withinTenant(tenantA(), fn () => DB::table('sys_settings')->where('section', $section)->value('lock_version'));

    return test()->patchJson("/api/v1/settings/{$section}", [...$values, ...$changes], ['If-Match' => (string) $version]);
}

it('los ajustes de precios vuelven con el comportamiento de hoy, se guardan auditados y rechazan valores fuera de la lista', function () {
    actingAsSeed('U01');
    $catalog = $this->getJson('/api/v1/settings')->assertOk()->json('data.sections.catalog.values');

    expect($catalog['price_limits_mode'])->toBe('simulador')
        ->and($catalog['b2b_net_follows_season'])->toBeTrue()
        ->and($catalog['b2b_pvp_web_rules'])->toBeFalse()
        ->and($catalog['quote_b2b_agency_rules'])->toBeFalse();

    h5PatchPrices('catalog', ['price_limits_mode' => 'aplicar', 'b2b_net_follows_season' => false, 'b2b_pvp_web_rules' => true, 'quote_b2b_agency_rules' => true])->assertOk();

    $stored = withinTenant(tenantA(), fn () => json_decode((string) DB::table('sys_settings')->where('section', 'catalog')->value('values'), true));
    expect($stored['price_limits_mode'])->toBe('aplicar')
        ->and($stored['b2b_net_follows_season'])->toBeFalse()
        ->and($stored['quote_b2b_agency_rules'])->toBeTrue()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Configuración')->whereIn('entity_id', ['catalog.price_limits_mode', 'catalog.b2b_net_follows_season', 'catalog.b2b_pvp_web_rules', 'catalog.quote_b2b_agency_rules'])->count()))->toBe(4)
        ->and(h5PatchPrices('catalog', ['price_limits_mode' => 'bloquear'])->status())->toBe(422);

    actingAsSeed('U03');
    expect($this->patchJson('/api/v1/settings/catalog', ['price_limits_mode' => 'aplicar']))->toBeApiError(403);
});

it('PR-08: el precio mínimo de las reglas solo cuenta en el simulador salvo que la agencia lo aplique a la venta', function () {
    actingAsSeed('U01');
    $base = h5QuoteUnit();
    $floor = bcadd($base, '100', 2);
    h5LimitRule('PR-H5-MIN', 'Precio mínimo', $floor);

    expect(h5QuoteUnit())->toBe($base);

    mergeTenantSetting('catalog', ['price_limits_mode' => 'aplicar']);
    expect(h5QuoteUnit())->toBe($floor);

    withinTenant(tenantA(), fn () => DB::table('catalog_price_rules')->where('ref', 'PR-H5-MIN')->update(['status' => 'inactiva']));
    h5LimitRule('PR-H5-MAX', 'Precio máximo', bcsub($base, '10', 2));
    expect(h5QuoteUnit())->toBe(bcsub($base, '10', 2));
});

it('neto B2B: sigue la temporada por defecto (spec 16 §8.1); apagado queda fijo como en el prototipo', function () {
    actingAsSeed('U13');
    $base = h5B2bPrice();
    withinTenant(tenantA(), fn () => DB::table('catalog_seasons')->insert([
        'id' => (string) Str::uuid7(), 'ref' => 'TMP-H5', 'name' => 'Feria H5', 'type' => 'Fecha especial',
        'date_from' => '2026-10-06', 'date_to' => '2026-10-06', 'priority' => 0, 'factor' => '1.25', 'status' => 'activa',
    ]));

    $seasonal = h5B2bPrice();
    expect($seasonal['net_unit'])->toBe(h5Times($base['net_list'], '1.25'));

    mergeTenantSetting('catalog', ['b2b_net_follows_season' => false]);
    $fixed = h5B2bPrice();
    expect($fixed['net_unit'])->toBe($base['net_list'])
        ->and($fixed['net_total'])->toBe(bcmul($base['net_list'], '2', 2));
});

it('PVP sugerido: por defecto es la tarifa pública; con el ajuste lleva las reglas del sitio web', function () {
    actingAsSeed('U13');
    $base = h5B2bPrice();
    h5DynamicRule('PDN-H5-W', '10.00', ['web']);

    expect(h5B2bPrice()['pvp_total'])->toBe($base['pvp_total']);

    mergeTenantSetting('catalog', ['b2b_pvp_web_rules' => true]);
    $web = h5B2bPrice();
    expect($web['pvp_total'])->toBe(bcmul(h5Times(bcdiv($base['pvp_total'], '2', 2), '1.10'), '2', 2))
        ->and($web['net_unit'])->toBe($base['net_unit']);
});

it('PVP sugerido: sube con el recargo de agencias y no baja con un descuento', function () {
    actingAsSeed('U13');
    $base = h5B2bPrice();
    h5DynamicRule('PDN-H5-UP', '15.00', ['b2b']);
    $raised = h5B2bPrice();

    expect($raised['pvp_total'])->toBe(bcmul(h5Times(bcdiv($base['pvp_total'], '2', 2), '1.15'), '2', 2))
        ->and((float) $raised['margin'])->toBeGreaterThan((float) $base['margin']);

    withinTenant(tenantA(), fn () => DB::table('catalog_dynamic_price_rules')->where('code', 'PDN-H5-UP')->update(['adjust_pct' => '-10.00']));
    app()->forgetScopedInstances();
    expect(h5B2bPrice()['pvp_total'])->toBe($base['pvp_total']);
});

it('cotización para una agencia aliada: por defecto usa las reglas internas; con el ajuste, las del canal agencias', function () {
    actingAsSeed('U01');
    $base = h5QuoteUnit('CLI-0007');
    $direct = h5QuoteUnit('CLI-0003');
    h5DynamicRule('PDN-H5-B', '10.00', ['b2b']);

    expect(h5QuoteUnit('CLI-0007'))->toBe($base);

    mergeTenantSetting('catalog', ['quote_b2b_agency_rules' => true]);
    expect(h5QuoteUnit('CLI-0007'))->toBe(h5Times($base, '1.10'))
        ->and(h5QuoteUnit('CLI-0003'))->toBe($direct);
});
