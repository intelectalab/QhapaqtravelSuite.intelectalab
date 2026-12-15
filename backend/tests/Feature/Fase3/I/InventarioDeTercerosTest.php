<?php

use App\Domain\Finance\Support\Consolidation;
use App\Domain\Finance\Support\ProfitabilityReport;
use App\Domain\Integrations\Contracts\TravelInventory;
use App\Domain\Integrations\Fake\FakeTravelInventory;
use App\Jobs\ReconcileThirdPartyBookings;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    FakeTravelInventory::$overrides = [];
    withinTenant(tenantA(), fn () => DB::table('catalog_dynamic_price_rules')->update(['active' => false]));
});

afterEach(fn () => FakeTravelInventory::$overrides = []);

function invProvider(): string
{
    return (string) withinTenant(tenantA(), fn () => DB::table('catalog_providers')->where('ref', 'PRV-001')->value('id'));
}

function invSearch(string $quote, array $criteria = []): array
{
    return test()->postJson("/api/v1/quotes/{$quote}/external-offers/search", ['kind' => 'hotel', 'destination' => 'Cusco', 'pax' => 2, 'date_from' => '2027-03-10', 'date_to' => '2027-03-12', ...$criteria])->assertOk()->json('data.results');
}

function invAdd(string $quote, array $result, array $extra = []): TestResponse
{
    return test()->postJson("/api/v1/quotes/{$quote}/external-offers", ['provider' => $result['provider'], 'offer_ref' => $result['offer_ref'], ...$extra], critical());
}

function invOfferRow(string $offerRef): object
{
    return withinTenant(tenantA(), fn () => DB::table('quote_external_offers')->where('offer_ref', $offerRef)->first());
}

function invConverted(int $index = 0, string $quote = 'COT-2026-00188'): array
{
    actingAsSeed('U03');
    $result = invSearch($quote)[$index];
    invAdd($quote, $result)->assertOk();
    $approved = approvedQuote($quote);
    $code = test()->postJson("/api/v1/quotes/{$quote}/convert", [], critical((int) $approved->lock_version, idem('inv-conv')))->assertCreated()->json('data.code');
    $offer = invOfferRow($result['offer_ref']);
    $service = withinTenant(tenantA(), fn () => DB::table('booking_reservation_services')->where('id', $offer->reservation_service_id)->first());

    return ['code' => $code, 'result' => $result, 'offer' => $offer, 'service' => $service];
}

function invAudited(array $where): bool
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where($where)->exists());
}

function invServicePayable(string $serviceId): ?object
{
    return withinTenant(tenantA(), fn () => DB::table('fin_payables')->where('reservation_service_id', $serviceId)->where('kind', 'servicio')->where('status', '<>', 'cancelada')->first());
}

it('desde una cotización se busca y se agrega un hotel no contratado: el precio sale de la tarifa neta más el margen de la agencia', function () {
    mergeTenantSetting('policies', ['third_party_markup_pct' => 20]);
    actingAsSeed('U03');

    $results = invSearch('COT-2026-00188');
    $first = $results[0];
    expect($first['provider'])->toBe('hotelbeds')
        ->and($first['provider_currency'])->toBe('USD')
        ->and($first['markup_pct'])->toBe('20.00')
        ->and($first['fx_rate'])->toBeNull()
        ->and($first['sell_amount'])->toBe(bcmul($first['net_amount'], '1.20', 2))
        ->and($first['margin_amount'])->toBe(bcsub($first['sell_amount'], $first['net_amount'], 2))
        ->and($first['cancellation_policies'])->not->toBeEmpty()
        ->and($results[1]['free_until'])->toStartWith('2027-03-07');

    $state = invAdd('COT-2026-00188', $first)->assertOk()->json('data');
    $row = invOfferRow($first['offer_ref']);
    expect($row->provider_net_amount)->toBe($first['net_amount'])
        ->and($row->provider_currency)->toBe('USD')
        ->and($row->markup_pct)->toBe('20.00')
        ->and($row->sell_amount)->toBe($first['sell_amount'])
        ->and(json_decode((string) $row->cancellation_policies, true))->toHaveCount(1)
        ->and($state['external_margin'])->toBe(bcsub($first['sell_amount'], $first['net_amount'], 2))
        ->and($state['kinds'])->toContain('hotel')
        ->and($state['markup_pct'])->toBe('20.00')
        ->and($state['external_offers'][0]['refundable'])->toBeFalse()
        ->and(invAudited(['entity' => 'Cotización', 'entity_id' => 'COT-2026-00188', 'action' => 'agregar_oferta']))->toBeTrue();

    invAdd('COT-2026-00188', $results[1], ['markup_pct' => 10])->assertOk();
    expect(invOfferRow($results[1]['offer_ref'])->sell_amount)->toBe(bcmul($results[1]['net_amount'], '1.10', 2))
        ->and(invOfferRow($results[1]['offer_ref'])->markup_pct)->toBe('10.00');

    invAdd('COT-2026-00188', $results[2], ['markup_pct' => 150])->assertStatus(422)->assertJsonValidationErrors(['markup_pct']);
});

it('una tarifa en otra moneda se convierte con el tipo de cambio de Tesorería o el de la cotización en dólares, y queda guardado', function () {
    app()->instance(TravelInventory::class, new FakeTravelInventory('USD'));
    actingAsSeed('U02');
    $rate = (string) withinTenant(tenantA(), fn () => DB::table('fin_fx_rates')->where('currency_code', 'USD')->orderByDesc('rate_date')->orderByDesc('effective_at')->value('rate_pen'));

    $result = invSearch('COT-2026-00191')[1];
    $fx = bcadd($rate, '0', 6);
    expect($result['provider_currency'])->toBe('USD')
        ->and($result['currency'])->toBe('PEN')
        ->and($result['fx_rate'])->toBe($fx)
        ->and($result['net_amount'])->toBe(bcadd(bcmul($result['provider_net_amount'], $fx, 3), '0.005', 2));

    invAdd('COT-2026-00191', $result)->assertOk();
    expect(invOfferRow($result['offer_ref'])->fx_rate)->toBe($fx)
        ->and(invOfferRow($result['offer_ref'])->provider_net_amount)->toBe($result['provider_net_amount']);

    app()->instance(TravelInventory::class, new FakeTravelInventory('PEN'));
    actingAsSeed('U03');
    $soles = invSearch('COT-2026-00188')[1];
    expect($soles['provider_currency'])->toBe('PEN')
        ->and($soles['fx_rate'])->toBe(bcadd((string) rowOf('quote_quotes', 'COT-2026-00188')->fx_rate, '0', 6))
        ->and($soles['currency'])->toBe('USD');
});

it('al convertir, el hotel entra con el costo neto del proveedor, genera su cuenta por pagar y la rentabilidad de la reserva lo refleja', function () {
    mergeTenantSetting('policies', ['third_party_provider_id' => invProvider(), 'third_party_markup_pct' => 20]);
    ['code' => $code, 'result' => $result, 'offer' => $offer, 'service' => $service] = invConverted();

    expect($offer->status)->toBe('emitida')
        ->and($offer->reconciliation_status)->toBe('pendiente')
        ->and($service->cost_amount)->toBe($result['provider_net_amount'])
        ->and($service->price_amount)->toBe($result['sell_amount'])
        ->and($service->provider_id)->toBe(invProvider())
        ->and($service->confirmation_code)->toBe($offer->pnr);

    $payable = invServicePayable($service->id);
    expect($payable)->not->toBeNull()
        ->and($payable->amount)->toBe($result['provider_net_amount'])
        ->and($payable->currency)->toBe('USD')
        ->and($payable->provider_id)->toBe(invProvider());

    withinTenant(tenantA(), function () use ($code, $offer, $service) {
        $reservation = DB::table('booking_reservations')->where('code', $code)->first();
        $row = app(ProfitabilityReport::class)->overview()['rows']->firstWhere('code', $code);
        $money = app(Consolidation::class);
        $own = DB::table('booking_reservation_services')->where('reservation_id', $reservation->id)->where('id', '<>', $offer->reservation_service_id)->whereNotIn('status', ['cancelado', 'cancelada', 'rechazado'])->get()
            ->sum(fn (object $s) => $money->pen($s->cost_amount, $s->currency, $s->fx_rate ?? $reservation->fx_rate));
        $external = $money->pen($service->cost_amount, $service->currency, $service->fx_rate);

        expect(round($row['cost_pen'] - $own, 2))->toBe(round($external, 2))
            ->and($row['margin_pen'])->toBe(round($row['income_pen'] - $row['cost_pen'], 2));
    });
});

it('cancelar la reserva anula la reserva del proveedor, cobra la penalidad de su política y la deja como cuenta por pagar', function () {
    mergeTenantSetting('policies', ['third_party_provider_id' => invProvider()]);
    ['code' => $code, 'result' => $result, 'offer' => $offer] = invConverted(0);
    actingAsSeed('U01');

    $preview = $this->postJson("/api/v1/reservations/{$code}/cancellation/preview")->assertOk()->json('data');
    expect($preview['external'])->toHaveCount(1)
        ->and($preview['external'][0]['penalty'])->toBe($result['provider_net_amount'])
        ->and($preview['external_note'])->toContain('cobra');

    $this->postJson("/api/v1/reservations/{$code}/cancel", ['reason' => 'Cliente desistió', 'detail' => 'Ya no viaja.'], critical(reservationLock($code)))->assertOk();

    $after = invOfferRow($result['offer_ref']);
    $penalty = withinTenant(tenantA(), fn () => DB::table('fin_payables')->where('id', $after->penalty_payable_id)->first());
    expect($after->status)->toBe('anulada')
        ->and($after->penalty_amount)->toBe($result['provider_net_amount'])
        ->and($after->cancellation_ref)->toBe('CXL-'.$offer->pnr)
        ->and($penalty->kind)->toBe('costo_adicional')
        ->and($penalty->cost_type)->toBe('penalidad_proveedor')
        ->and($penalty->amount)->toBe($result['provider_net_amount'])
        ->and($penalty->provider_id)->toBe(invProvider())
        ->and(reservationRow($code)->status)->toBe('cancelada')
        ->and(invAudited(['entity' => 'Reserva', 'entity_id' => $code, 'action' => 'anular_oferta']))->toBeTrue();
});

it('cancelar solo el hotel reembolsable antes de su plazo lo anula sin penalidad y cancela su cuenta por pagar', function () {
    mergeTenantSetting('policies', ['third_party_provider_id' => invProvider()]);
    ['code' => $code, 'result' => $result, 'service' => $service] = invConverted(1);
    actingAsSeed('U01');

    $preview = $this->postJson("/api/v1/reservations/{$code}/services/cancel/preview", ['services' => [$service->code]])->assertOk()->json('data');
    expect($preview['external'][0]['penalty'])->toBe('0.00')
        ->and($preview['external_note'])->toBe('El proveedor anula sin penalidad.');

    $this->postJson("/api/v1/reservations/{$code}/services/cancel", ['services' => [$service->code], 'reason' => 'Cambio de planes', 'detail' => 'Se queda con un amigo.'], critical(reservationLock($code)))->assertOk();

    $after = invOfferRow($result['offer_ref']);
    expect($after->status)->toBe('anulada')
        ->and($after->penalty_amount)->toBe('0.00')
        ->and($after->penalty_payable_id)->toBeNull()
        ->and(invServicePayable($service->id))->toBeNull();
});

it('si el proveedor no anula, la cancelación responde 422 sin tocar la reserva; si ya la tenía anulada, se registra y sigue', function () {
    ['code' => $code, 'offer' => $offer] = invConverted(1);
    actingAsSeed('U01');
    FakeTravelInventory::$overrides[$offer->pnr] = ['cancel_error' => 'Sistema del proveedor en mantenimiento'];

    expect($this->postJson("/api/v1/reservations/{$code}/cancel", ['reason' => 'Cliente desistió', 'detail' => 'Ya no viaja.'], critical(reservationLock($code))))->toBeApiError(422, 'EXTERNAL_CANCEL_FAILED');
    expect(reservationRow($code)->status)->not->toBe('cancelada')
        ->and(invOfferRow($offer->offer_ref)->status)->toBe('emitida')
        ->and(auditExists(['entity' => 'Reserva', 'entity_id' => $code, 'action' => 'anular_oferta_fallida']))->toBeTrue();

    FakeTravelInventory::$overrides[$offer->pnr] = ['cancel_error' => 'La reserva ya está anulada', 'status' => 'cancelada'];
    $this->postJson("/api/v1/reservations/{$code}/cancel", ['reason' => 'Cliente desistió', 'detail' => 'Ya no viaja.'], critical(reservationLock($code)))->assertOk();
    expect(invOfferRow($offer->offer_ref)->status)->toBe('anulada');
});

it('la conciliación compara el costo con el proveedor y la cuenta por pagar, y deja aceptar el monto del proveedor cuando cambió', function () {
    mergeTenantSetting('policies', ['third_party_provider_id' => invProvider()]);
    ['code' => $code, 'offer' => $offer, 'service' => $service] = invConverted();
    actingAsSeed('U01');

    $list = $this->getJson('/api/v1/finance/third-party-bookings')->assertOk()->json('data');
    $row = collect($list['rows'])->firstWhere('id', $offer->id);
    expect($row['reservation_code'])->toBe($code)
        ->and($row['reconciliation_status'])->toBe('pendiente')
        ->and($row['payable']['amount'])->toBe($service->cost_amount)
        ->and($list['provider_linked'])->toBeTrue();

    $done = $this->postJson('/api/v1/finance/third-party-bookings/reconcile')->assertOk()->json('data');
    expect($done['summary']['conciliada'])->toBeGreaterThanOrEqual(1)
        ->and(invOfferRow($offer->offer_ref)->reconciliation_status)->toBe('conciliada');

    $higher = bcadd((string) $service->cost_amount, '12.50', 2);
    FakeTravelInventory::$overrides[$offer->pnr] = ['net_amount' => $higher];
    withinTenant(tenantA(), fn () => DB::table('quote_external_offers')->where('id', $offer->id)->update(['reconciliation_status' => 'pendiente']));
    $this->postJson('/api/v1/finance/third-party-bookings/reconcile')->assertOk();
    $diff = invOfferRow($offer->offer_ref);
    expect($diff->reconciliation_status)->toBe('diferencia')
        ->and($diff->provider_confirmed_net)->toBe($higher)
        ->and($diff->reconciliation_note)->toContain('El proveedor cobra');

    $accepted = $this->postJson("/api/v1/finance/third-party-bookings/{$offer->id}/accept-provider-amount")->assertOk()->json('data');
    expect($accepted['reconciliation_status'])->toBe('conciliada')
        ->and($accepted['cost_amount'])->toBe($higher)
        ->and(invServicePayable($service->id)->amount)->toBe($higher)
        ->and(invAudited(['entity' => 'Reserva', 'entity_id' => $code, 'action' => 'aceptar_monto_proveedor']))->toBeTrue();

    expect($this->postJson("/api/v1/finance/third-party-bookings/{$offer->id}/accept-provider-amount"))->toBeApiError(409, 'RECONCILIATION_NOT_PENDING');

    withinTenant(tenantA(), function () use ($offer, $service) {
        DB::table('quote_external_offers')->where('id', $offer->id)->update(['reconciliation_status' => 'diferencia', 'provider_confirmed_net' => '999.00']);
        DB::table('fin_payables')->where('reservation_service_id', $service->id)->where('kind', 'servicio')->update(['approved_at' => now(), 'status' => 'aprobada']);
    });
    expect($this->postJson("/api/v1/finance/third-party-bookings/{$offer->id}/accept-provider-amount"))->toBeApiError(409, 'PAYABLE_LOCKED');
});

it('sin proveedor vinculado el hotel se emite sin cuenta por pagar, la conversión lo avisa y la conciliación lo marca; la tarea diaria lo revisa', function () {
    actingAsSeed('U03');
    $result = invSearch('COT-2026-00188')[1];
    invAdd('COT-2026-00188', $result)->assertOk();
    $approved = approvedQuote('COT-2026-00188');
    $check = collect($this->getJson('/api/v1/quotes/COT-2026-00188/conversion-preview')->assertOk()->json('data.checks'))->firstWhere('key', 'external_offers');
    expect($check['detail'])->toContain('Vincula el proveedor');

    $this->postJson('/api/v1/quotes/COT-2026-00188/convert', [], critical((int) $approved->lock_version, idem('inv-sin')))->assertCreated();
    $offer = invOfferRow($result['offer_ref']);
    expect($offer->reconciliation_status)->toBe('sin_proveedor')
        ->and(invServicePayable((string) $offer->reservation_service_id))->toBeNull();

    dispatch_sync((new ReconcileThirdPartyBookings)->forTenant((string) tenantA()->getKey()));
    expect(invOfferRow($result['offer_ref'])->reconciliation_status)->toBe('sin_proveedor')
        ->and(invOfferRow($result['offer_ref'])->reconciliation_note)->toContain('Políticas comerciales');
});

it('otra agencia no ve ni acepta las reservas con proveedores externos de A, y Ventas no entra a la conciliación', function () {
    ['offer' => $offer] = invConverted();

    actingAsTenantBAdmin();
    $json = json_encode($this->getJson('/api/v1/finance/third-party-bookings')->assertOk()->json());
    expect($json)->not->toContain((string) $offer->id)->not->toContain((string) $offer->pnr);
    expect($this->postJson("/api/v1/finance/third-party-bookings/{$offer->id}/accept-provider-amount"))->toBeApiError(404);

    actingAsSeed('U03');
    $this->getJson('/api/v1/finance/third-party-bookings')->assertForbidden()->assertJsonPath('required_permissions', ['finance.payables']);
});

it('el margen sobre la tarifa neta y el proveedor vinculado se guardan en Políticas comerciales, auditados y validados', function () {
    actingAsSeed('U01');
    $patch = function (array $changes): TestResponse {
        $values = test()->getJson('/api/v1/settings')->json('data.sections.policies.values');
        $version = (int) withinTenant(tenantA(), fn () => DB::table('sys_settings')->where('section', 'policies')->value('lock_version'));

        return test()->patchJson('/api/v1/settings/policies', [...$values, ...$changes], ['If-Match' => (string) $version]);
    };

    $patch(['third_party_markup_pct' => 18, 'third_party_provider_id' => invProvider()])->assertOk();
    $values = withinTenant(tenantA(), fn () => json_decode((string) DB::table('sys_settings')->where('section', 'policies')->value('values'), true));
    expect($values['third_party_markup_pct'])->toBe(18)
        ->and($values['third_party_provider_id'])->toBe(invProvider())
        ->and(invAudited(['entity' => 'Configuración', 'entity_id' => 'policies.third_party_markup_pct']))->toBeTrue();

    expect($patch(['third_party_markup_pct' => 101])->status())->toBe(422)
        ->and($patch(['third_party_provider_id' => '019b0000-0000-7000-8000-000000000000'])->status())->toBe(422);
});
