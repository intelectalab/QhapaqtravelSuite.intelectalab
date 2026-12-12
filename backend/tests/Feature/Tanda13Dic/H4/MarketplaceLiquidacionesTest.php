<?php

use App\Domain\Booking\Rules\RuleResolver;
use App\Domain\Growth\Marketplace\MarketplacePolicy;
use App\Domain\Growth\Marketplace\MarketplaceSettlements;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Shared\Jobs\JobCatalog;
use App\Jobs\MarketplaceSettlements as MarketplaceSettlementsJob;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    withinTenant(tenantB(), fn () => DB::table('sys_booking_rules')->updateOrInsert(['tenant_id' => tenantB()->getKey(), 'code' => 'R-MARKETPLACE'], ['rule_group' => 'Funciones del plan', 'name' => 'Marketplace entre agencias', 'description' => 'Red B2B entre agencias para la prueba.', 'enabled' => true, 'params' => '{}', 'params_schema' => '{}', 'scope' => '{}', 'product_override' => false, 'is_custom' => false, 'min_plan' => 'Professional', 'sort_order' => 999]));
    RuleResolver::invalidate(tenantB()->getKey());
});

function h4Join(Tenant $tenant, bool $on = true): void
{
    withinTenant($tenant, function () use ($on) {
        $values = (array) json_decode((string) (DB::table('sys_settings')->where('section', 'channels')->value('values') ?? '{}'), true);
        DB::table('sys_settings')->updateOrInsert(['section' => 'channels'], ['values' => json_encode([...$values, 'marketplace' => $on]), 'updated_at' => now()]);
    });
}

function h4Product(): string
{
    return (string) withinTenant(tenantA(), fn () => DB::table('catalog_products')->whereNull('deleted_at')->where('status', 'ACTIVE')->where('availability_model', '<>', 'POR_SALIDA')->orderBy('code')->value('code'));
}

function h4Client(): string
{
    return withinTenant(tenantB(), fn () => (string) DB::table('crm_clients')->insertGetId([
        'code' => 'CLI-8'.random_int(100, 999),
        'kind' => 'persona',
        'name' => 'Carmen Quispe Mamani',
        'doc_type' => 'DNI',
        'doc_number' => (string) random_int(40000000, 49999999),
        'email' => 'carmen.quispe@correo.pe',
        'country' => 'Perú',
        'segment_code' => 'Directo',
        'owner_id' => seedUser('U01', tenantB())->getKey(),
        'tags' => '{}',
    ]));
}

function h4Sale(object $test, string $terms = 'prepago'): array
{
    h4Join(tenantA());
    h4Join(tenantB());
    actingAsSeed('U01');
    $listing = $test->postJson('/api/v1/marketplace/listings', ['product' => h4Product(), 'reseller_commission_pct' => 15])->assertCreated()->json('data');

    actingAsTenantBAdmin();
    $partnership = $test->postJson('/api/v1/marketplace/partnerships', ['listing' => $listing['id'], 'payment_terms' => $terms, 'credit_limit' => 5000])->assertCreated()->json('data');

    actingAsSeed('U01');
    $test->postJson("/api/v1/marketplace/partnerships/{$partnership['id']}/decide", ['decision' => 'aceptar'])->assertOk();

    actingAsTenantBAdmin();
    $order = $test->postJson('/api/v1/marketplace/orders', ['listing' => $listing['id'], 'client_id' => h4Client(), 'pax' => 2, 'travel_date' => now()->addDays(30)->toDateString(), 'gross_amount' => 500], critical())
        ->assertCreated()->assertJsonPath('data.status', 'confirmada')->json('data');

    return ['listing' => $listing, 'partnership' => $partnership, 'order' => $order];
}

function h4Version(string $section): array
{
    return ['If-Match' => (string) test()->getJson('/api/v1/settings')->assertOk()->json("data.sections.{$section}.lock_version")];
}

function h4Mkp(): ConnectionInterface
{
    return DB::connection('pgsql_platform');
}

it('la agencia entra al marketplace con el canal de Configuración y al salir se pausan sus publicaciones', function () {
    actingAsSeed('U01');
    expect($this->postJson('/api/v1/marketplace/listings', ['product' => h4Product(), 'reseller_commission_pct' => 15]))->toBeApiError(409, 'MKT-OPT-IN');
    $this->getJson('/api/v1/marketplace/listings')->assertOk()->assertJsonPath('data.joined', false)->assertJsonPath('data.default_commission_pct', 15)->assertJsonPath('data.platform_fee_pct', '1.00');

    $channels = collect($this->getJson('/api/v1/settings')->assertOk()->json('data.channels'));
    expect($channels->firstWhere('key', 'marketplace'))->toMatchArray(['enabled' => false, 'allowed' => true]);
    $body = $channels->mapWithKeys(fn (array $channel): array => [$channel['key'] => $channel['enabled']])->all();
    $this->patchJson('/api/v1/settings/channels', [...$body, 'marketplace' => true], h4Version('channels'))->assertOk();

    $listing = $this->postJson('/api/v1/marketplace/listings', ['product' => h4Product(), 'reseller_commission_pct' => 15])->assertCreated()->assertJsonPath('data.status', 'publicado')->json('data');

    $this->patchJson('/api/v1/settings/channels', [...$body, 'marketplace' => false], h4Version('channels'))->assertOk()->assertJsonPath('meta.warnings.0', fn (string $text) => str_contains($text, 'pausamos tus 1 publicaciones'));
    expect(h4Mkp()->table('platform_marketplace_listings')->where('id', $listing['id'])->value('status'))->toBe('pausado');
    expect($this->patchJson("/api/v1/marketplace/listings/{$listing['id']}", ['status' => 'publicado']))->toBeApiError(409, 'MKT-OPT-IN');
});

it('la comisión sugerida y los días de crédito del marketplace se guardan en Configuración › Catálogo con su auditoría', function () {
    actingAsSeed('U01');
    $version = ['If-Match' => (string) $this->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.sections.catalog.values.marketplace_credit_days', 15)->json('data.sections.catalog.lock_version')];
    $this->patchJson('/api/v1/settings/catalog', ['site_min_photos' => 0, 'marketplace_commission_pct' => 12, 'marketplace_credit_days' => 30], $version)->assertOk();

    $this->getJson('/api/v1/settings')->assertJsonPath('data.sections.catalog.values.marketplace_commission_pct', 12)->assertJsonPath('data.sections.catalog.values.marketplace_credit_days', 30);
    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Configuración')->where('entity_id', 'catalog.marketplace_credit_days')->exists()))->toBeTrue();
    $this->patchJson('/api/v1/settings/catalog', ['site_min_photos' => 0, 'marketplace_credit_days' => 91], h4Version('catalog'))->assertUnprocessable()->assertJsonValidationErrors(['marketplace_credit_days']);
});

it('SC-11: la venta deja la cuenta por cobrar del vendedor y la cuenta por pagar del revendedor con el mismo monto y vencimiento', function () {
    $withCredit = fn () => withinTenant(tenantA(), function () {
        $values = (array) json_decode((string) (DB::table('sys_settings')->where('section', 'catalog')->value('values') ?? '{}'), true);
        DB::table('sys_settings')->updateOrInsert(['section' => 'catalog'], ['values' => json_encode([...$values, 'marketplace_credit_days' => 20]), 'updated_at' => now()]);
    });
    $withCredit();
    $sale = h4Sale($this, 'credito');
    $row = h4Mkp()->table('platform_marketplace_orders')->where('id', $sale['order']['id'])->first();
    $due = now('America/Lima')->addDays(30 + 20)->toDateString();

    $receivable = withinTenant(tenantA(), fn () => DB::table('fin_receivables')->where('reservation_id', $row->seller_reservation_ref)->get());
    expect($receivable)->toHaveCount(1)
        ->and($receivable[0]->kind)->toBe('b2b')
        ->and((string) $receivable[0]->amount)->toBe('425.00')
        ->and((string) $receivable[0]->due_date)->toBe($due);

    $payable = withinTenant(tenantB(), fn () => DB::table('fin_payables as p')->join('catalog_providers as v', 'v.id', '=', 'p.provider_id')->where('p.reservation_id', $row->reseller_reservation_ref)->first(['p.*', 'v.ruc', 'v.type', 'v.payment_terms']));
    expect($payable)->not->toBeNull()
        ->and((string) $payable->amount)->toBe('425.00')
        ->and((string) $payable->due_date)->toBe($due)
        ->and($payable->ruc)->toBe((string) tenantA()->ruc)
        ->and($payable->type)->toBe('Operador')
        ->and($payable->payment_terms)->toBe('Crédito 20 días');
    expect(withinTenant(tenantB(), fn () => DB::table('audit_events')->where('entity', 'Proveedor')->where('action', 'crear_desde_marketplace')->exists()))->toBeTrue();
});

it('la venta queda rechazada si la agencia que vende salió del marketplace', function () {
    $sale = h4Sale($this);
    h4Join(tenantA(), false);

    actingAsTenantBAdmin();
    expect($this->postJson('/api/v1/marketplace/orders', ['listing' => $sale['listing']['id'], 'client_id' => h4Client(), 'pax' => 1, 'travel_date' => now()->addDays(25)->toDateString(), 'gross_amount' => 200], critical()))->toBeApiError(409, 'MKT-NO-CUPO');
});

it('la liquidación cierra el periodo vencido, marca las ventas como liquidadas y factura el 1 % en la suscripción del vendedor', function () {
    $sale = h4Sale($this);
    $settlements = app(MarketplaceSettlements::class);

    $settlements->run(CarbonImmutable::now('America/Lima'));
    expect(h4Mkp()->table('platform_marketplace_settlements')->where('partnership_id', $sale['partnership']['id'])->exists())->toBeFalse();

    $count = $settlements->run(CarbonImmutable::now('America/Lima')->addMonth());
    $settlement = h4Mkp()->table('platform_marketplace_settlements')->where('partnership_id', $sale['partnership']['id'])->first();

    expect($count['settlements'])->toBeGreaterThanOrEqual(1)
        ->and($settlement->period_kind)->toBe('mensual')
        ->and((string) $settlement->period_from)->toBe(now('America/Lima')->startOfMonth()->toDateString())
        ->and((string) $settlement->gross_amount)->toBe('500.00')
        ->and((string) $settlement->net_amount)->toBe('425.00')
        ->and((string) $settlement->platform_fee_amount)->toBe('5.00')
        ->and($settlement->fee_status)->toBe('facturada')
        ->and(h4Mkp()->table('platform_marketplace_orders')->where('id', $sale['order']['id'])->value('status'))->toBe('liquidada');

    $line = h4Mkp()->table('platform_invoice_lines')->where('invoice_id', $settlement->fee_invoice_id)->first();
    expect((string) $line->amount)->toBe('5.00')
        ->and($line->description)->toContain($settlement->code)
        ->and(h4Mkp()->table('platform_invoices')->where('id', $settlement->fee_invoice_id)->value('tenant_id'))->toBe(tenantA()->getKey())
        ->and(h4Mkp()->table('audit_events')->whereNull('tenant_id')->where('entity', 'Liquidación marketplace')->where('entity_id', $settlement->code)->where('action', 'liquidar')->exists())->toBeTrue();

    $again = $settlements->run(CarbonImmutable::now('America/Lima')->addMonth());
    expect(h4Mkp()->table('platform_marketplace_settlements')->where('partnership_id', $sale['partnership']['id'])->count())->toBe(1)
        ->and($again['invoiced'])->toBe(0);

    actingAsSeed('U01');
    $mine = $this->getJson('/api/v1/marketplace/settlements')->assertOk()->json('data.settlements.0');
    expect($mine)->toMatchArray(['code' => $settlement->code, 'role' => 'vendedor', 'platform_fee_amount' => '5.00', 'fee_status' => 'facturada', 'net_amount' => '425.00'])
        ->and($mine['balance'])->toMatchArray(['kind' => 'cobrar', 'pending' => '425.00'])
        ->and($mine['orders'][0]['code'])->toBe($sale['order']['code']);
    $this->getJson('/api/v1/marketplace/orders')->assertOk()->assertJsonPath('data.orders.0.settlement', $settlement->code)->assertJsonPath('data.orders.0.status', 'liquidada');

    actingAsTenantBAdmin();
    $theirs = $this->getJson('/api/v1/marketplace/settlements')->assertOk()->json('data.settlements.0');
    expect($theirs)->toMatchArray(['code' => $settlement->code, 'role' => 'revendedor', 'platform_fee_amount' => null, 'fee_status' => null])
        ->and($theirs['balance'])->toMatchArray(['kind' => 'pagar', 'pending' => '425.00']);
});

it('con un mínimo para facturar la tarifa se acumula y con «solo registro» no se factura', function () {
    PlatformSettings::write(MarketplacePolicy::KEY, ['fee_pct' => '1.00', 'period' => 'semanal', 'min_fee' => '50.00', 'fee_invoice' => 'suscripcion'], null);
    $sale = h4Sale($this);
    $settlements = app(MarketplaceSettlements::class);

    $count = $settlements->run(CarbonImmutable::now('America/Lima')->addWeek());
    $settlement = h4Mkp()->table('platform_marketplace_settlements')->where('partnership_id', $sale['partnership']['id'])->first();
    expect($settlement->period_kind)->toBe('semanal')
        ->and((string) $settlement->period_from)->toBe(now('America/Lima')->startOfWeek()->toDateString())
        ->and($settlement->fee_status)->toBe('por_facturar')
        ->and($count['below_minimum'])->toBeGreaterThanOrEqual(1);

    PlatformSettings::write(MarketplacePolicy::KEY, ['fee_pct' => '1.00', 'period' => 'semanal', 'min_fee' => '0', 'fee_invoice' => 'suscripcion'], null);
    $settlements->run(CarbonImmutable::now('America/Lima')->addWeek());
    expect(h4Mkp()->table('platform_marketplace_settlements')->where('id', $settlement->id)->value('fee_status'))->toBe('facturada');

    PlatformSettings::write(MarketplacePolicy::KEY, ['fee_pct' => '1.00', 'period' => 'semanal', 'min_fee' => '0', 'fee_invoice' => 'solo_registro'], null);
    actingAsTenantBAdmin();
    $this->postJson('/api/v1/marketplace/orders', ['listing' => $sale['listing']['id'], 'client_id' => h4Client(), 'pax' => 1, 'travel_date' => now()->addDays(25)->toDateString(), 'gross_amount' => 300], critical())->assertCreated();
    h4Mkp()->table('platform_marketplace_orders')->whereNull('settlement_id')->where('partnership_id', $sale['partnership']['id'])->update(['created_at' => now()->addWeek()]);
    $settlements->run(CarbonImmutable::now('America/Lima')->addWeeks(2));
    expect(h4Mkp()->table('platform_marketplace_settlements')->where('partnership_id', $sale['partnership']['id'])->orderByDesc('period_from')->value('fee_status'))->toBe('solo_registro');
});

it('consola: lee y cambia la tarifa, el periodo, el mínimo y el comprobante; la alianza nueva toma la tarifa vigente', function () {
    actingAsPlatform();
    $this->getJson('/api/v1/platform/marketplace/settings')->assertOk()->assertJsonPath('data.fee_pct', '1.00')->assertJsonPath('data.period', 'mensual')->assertJsonPath('data.fee_invoice', 'suscripcion');
    $this->putJson('/api/v1/platform/marketplace/settings', ['fee_pct' => 2.5, 'period' => 'quincenal', 'min_fee' => 20, 'fee_invoice' => 'suscripcion'])->assertOk()->assertJsonPath('data.fee_pct', '2.50')->assertJsonPath('data.min_fee', '20.00');
    expect($this->putJson('/api/v1/platform/marketplace/settings', ['fee_pct' => 2.5, 'period' => 'quincenal', 'min_fee' => 20, 'fee_invoice' => 'suscripcion']))->toBeApiError(422, 'CFG-BR-01');
    $this->putJson('/api/v1/platform/marketplace/settings', ['fee_pct' => 11, 'period' => 'anual', 'min_fee' => -1, 'fee_invoice' => 'otro'])->assertUnprocessable()->assertJsonValidationErrors(['fee_pct', 'period', 'min_fee', 'fee_invoice']);
    expect(h4Mkp()->table('audit_events')->whereNull('tenant_id')->where('entity', 'Marketplace')->where('action', 'actualizar')->count())->toBe(3);

    $sale = h4Sale($this);
    expect($sale['partnership']['platform_fee_pct'])->toBe('2.50')
        ->and($sale['order']['platform_fee_amount'])->toBe('12.50');

    actingAsPlatform();
    $this->getJson('/api/v1/platform/marketplace/settlements')->assertOk()->assertJsonPath('data.pending.orders', fn (int $orders) => $orders >= 1)->assertJsonPath('data.policy.period', 'quincenal');
});

it('las rutas de la consola del marketplace no se abren sin sesión de consola ni con una sesión de agencia', function () {
    $this->getJson('/api/v1/platform/marketplace/settlements')->assertUnauthorized();
    $this->putJson('/api/v1/platform/marketplace/settings', ['fee_pct' => 1])->assertUnauthorized();

    actingAsSeed('U01');
    expect($this->getJson('/api/v1/platform/marketplace/settings')->status())->toBeIn([401, 403]);
});

it('la liquidación es una tarea de plataforma registrada en el catálogo de tareas', function () {
    expect(JobCatalog::PLATFORM['PLT-MKP-1'])->toMatchArray(['class' => MarketplaceSettlementsJob::class, 'queue' => 'critical'])
        ->and(JobCatalog::forClass(MarketplaceSettlementsJob::class)['code'])->toBe('PLT-MKP-1');

    $job = new MarketplaceSettlementsJob;
    $job->handle();
    expect($job->runResult)->toBeString()->not->toBeEmpty();
});
