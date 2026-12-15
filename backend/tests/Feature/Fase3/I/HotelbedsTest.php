<?php

use App\Domain\Integrations\Adapters\HotelbedsClient;
use App\Domain\Integrations\Contracts\TravelInventory;
use App\Domain\Platform\Support\TravelInventorySettings;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const HB_KEY = 'a1b2c3d4e5f6a7b8c9d0e1f2';

const HB_SECRET = 'Secreto123';

const HB_RATE_A = '20270310|20270312|W|1|1001|DBL.ST|NOR|BB|1~2~0||N@06~~2a1b~-1~N~~~NOR~AAA';

const HB_RATE_B = '20270310|20270312|W|1|1002|DBL.SU|NRF|RO|1~2~0||N@06~~2a1c~-1~N~~~NOR~BBB';

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    withinTenant(tenantA(), fn () => DB::table('catalog_dynamic_price_rules')->update(['active' => false]));
});

function hbReady(): void
{
    config(['integrations.drivers.travel_inventory' => 'hotelbeds']);
    app()->forgetInstance(TravelInventory::class);
    app(TravelInventorySettings::class)->store([], ['api_key' => HB_KEY, 'secret' => HB_SECRET], (string) DB::connection('pgsql_platform')->table('platform_users')->value('id'));
}

function hbAudited(array $where): bool
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where($where)->exists());
}

function hbRate(string $key, string $net, string $class, array $policies): array
{
    return ['rateKey' => $key, 'rateClass' => $class, 'rateType' => 'BOOKABLE', 'net' => $net, 'boardName' => 'BED AND BREAKFAST', 'paymentType' => 'AT_WEB', 'rooms' => 1, 'adults' => 2, 'children' => 0, 'cancellationPolicies' => $policies];
}

function hbAvailability(): array
{
    return ['hotels' => ['hotels' => [
        ['code' => 1001, 'name' => 'Hotel Plaza Cusco', 'categoryName' => '4 ESTRELLAS', 'destinationName' => 'Cusco', 'currency' => 'USD', 'rooms' => [
            ['code' => 'DBL.ST', 'name' => 'DOUBLE STANDARD', 'rates' => [hbRate(HB_RATE_A, '310.40', 'NOR', [['amount' => '155.20', 'from' => '2027-03-07T23:59:00-05:00']])]],
        ]],
        ['code' => 1002, 'name' => 'Hotel Barato', 'categoryName' => '3 ESTRELLAS', 'destinationName' => 'Cusco', 'currency' => 'USD', 'rooms' => [
            ['code' => 'DBL.SU', 'name' => 'DOUBLE SUPERIOR', 'rates' => [hbRate(HB_RATE_B, '180.00', 'NRF', [['amount' => '180.00', 'from' => '2026-12-01T00:00:00-05:00']])]],
        ]],
        ['code' => 1003, 'name' => 'Hotel en euros', 'categoryName' => '5 ESTRELLAS', 'destinationName' => 'Cusco', 'currency' => 'EUR', 'rooms' => [
            ['code' => 'DBL.ST', 'name' => 'DOUBLE', 'rates' => [hbRate('EUR|KEY', '100.00', 'NOR', [])]],
        ]],
    ]]];
}

function hbCheckRate(string $key, string $net): array
{
    return ['hotel' => ['checkIn' => '2027-03-10', 'checkOut' => '2027-03-12', 'code' => 1001, 'name' => 'Hotel Plaza Cusco', 'categoryName' => '4 ESTRELLAS', 'destinationName' => 'Cusco', 'currency' => 'USD', 'rooms' => [
        ['code' => 'DBL.ST', 'name' => 'DOUBLE STANDARD', 'rates' => [hbRate($key, $net, 'NOR', [['amount' => '155.20', 'from' => '2027-03-07T23:59:00-05:00']])]],
    ]]];
}

function hbFake(array $extra = []): void
{
    Http::preventStrayRequests();
    Http::fake([
        'api.test.hotelbeds.com/hotel-api/1.0/hotels' => Http::response(hbAvailability()),
        'api.test.hotelbeds.com/hotel-api/1.0/checkrates' => Http::response(hbCheckRate(HB_RATE_A, '310.40')),
        'api.test.hotelbeds.com/hotel-api/1.0/bookings' => Http::response(['booking' => ['reference' => '102-3344556', 'status' => 'CONFIRMED', 'totalNet' => 310.40, 'currency' => 'USD']]),
        'api.test.hotelbeds.com/hotel-api/1.0/bookings/*' => fn (Request $request) => $request->method() === 'DELETE'
            ? Http::response(['booking' => ['reference' => '102-3344556', 'cancellationReference' => 'CXL-998877', 'status' => 'CANCELLED', 'currency' => 'USD', 'hotel' => ['cancellationAmount' => 155.20]]])
            : Http::response(['booking' => ['reference' => '102-3344556', 'status' => 'CONFIRMED', 'totalNet' => 310.40, 'currency' => 'USD']]),
        ...$extra,
    ]);
}

it('el adaptador de Hotelbeds busca con firma, ordena por tarifa neta, trae las políticas y descarta monedas que no se convierten', function () {
    hbReady();
    hbFake();
    actingAsSeed('U03');

    $results = $this->postJson('/api/v1/quotes/COT-2026-00188/external-offers/search', ['kind' => 'hotel', 'destination' => 'Cusco', 'pax' => 2, 'date_from' => '2027-03-10', 'date_to' => '2027-03-12'])->assertOk()->json('data.results');

    expect($results)->toHaveCount(2)
        ->and($results[0]['offer_ref'])->toBe(HB_RATE_B)
        ->and($results[0]['refundable'])->toBeFalse()
        ->and($results[1]['summary'])->toContain('Hotel Plaza Cusco')->toContain('2 noches')
        ->and($results[1]['provider_net_amount'])->toBe('310.40')
        ->and($results[1]['cancellation_policies'][0]['amount'])->toBe('155.20')
        ->and($results[1]['free_until'])->toStartWith('2027-03-07');

    Http::assertSent(function (Request $request): bool {
        $timestamp = time();
        $signatures = [HotelbedsClient::signature(HB_KEY, HB_SECRET, $timestamp), HotelbedsClient::signature(HB_KEY, HB_SECRET, $timestamp - 1), HotelbedsClient::signature(HB_KEY, HB_SECRET, $timestamp - 2)];

        return str_ends_with($request->url(), '/hotel-api/1.0/hotels')
            && $request->header('Api-key')[0] === HB_KEY
            && in_array($request->header('X-Signature')[0], $signatures, true)
            && abs($request['geolocation']['latitude'] - (-13.5320)) < 0.001
            && $request['occupancies'][0] === ['rooms' => 1, 'adults' => 2, 'children' => 0]
            && $request['stay'] === ['checkIn' => '2027-03-10', 'checkOut' => '2027-03-12'];
    });

    expect($this->postJson('/api/v1/quotes/COT-2026-00188/external-offers/search', ['kind' => 'hotel', 'destination' => 'Ciudad Inventada', 'pax' => 2]))->toBeApiError(422, 'DESTINATION_UNKNOWN');
    expect($this->postJson('/api/v1/quotes/COT-2026-00188/external-offers/search', ['kind' => 'hotel', 'destination' => 'Cusco', 'pax' => 30]))->toBeApiError(422, 'GROUP_TOO_LARGE');
    expect($this->postJson('/api/v1/quotes/COT-2026-00188/external-offers/search', ['kind' => 'aereo', 'origin' => 'LIM', 'destination' => 'CUZ']))->toBeApiError(409, 'INTEGRATION_UNAVAILABLE');
});

it('con Hotelbeds se agrega la tarifa revalidada, se reserva al convertir con el titular y se anula con el importe que informa el proveedor', function () {
    hbReady();
    hbFake();
    actingAsSeed('U03');

    $this->postJson('/api/v1/quotes/COT-2026-00188/external-offers', ['provider' => 'hotelbeds', 'offer_ref' => HB_RATE_A], critical())->assertOk();
    $offer = withinTenant(tenantA(), fn () => DB::table('quote_external_offers')->where('offer_ref', HB_RATE_A)->first());
    expect($offer->provider_net_amount)->toBe('310.40');

    $held = collect($this->postJson("/api/v1/quotes/COT-2026-00188/external-offers/{$offer->id}/hold")->assertOk()->json('data.external_offers'))->firstWhere('id', $offer->id);
    expect($held['status'])->toBe('retenida')
        ->and(hbAudited(['entity' => 'Cotización', 'entity_id' => 'COT-2026-00188', 'action' => 'retener_oferta']))->toBeTrue();

    $approved = approvedQuote('COT-2026-00188');
    $code = $this->postJson('/api/v1/quotes/COT-2026-00188/convert', [], critical((int) $approved->lock_version, idem('hb-conv')))->assertCreated()->json('data.code');
    expect(withinTenant(tenantA(), fn () => DB::table('quote_external_offers')->where('id', $offer->id)->value('pnr')))->toBe('102-3344556');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && str_ends_with($request->url(), '/hotel-api/1.0/bookings')
        && $request['rooms'][0]['rateKey'] === HB_RATE_A && $request['holder']['name'] !== '' && $request['clientReference'] === 'COT-2026-00188');

    actingAsSeed('U01');
    $this->postJson("/api/v1/reservations/{$code}/cancel", ['reason' => 'Cliente desistió', 'detail' => 'Ya no viaja.'], critical(reservationLock($code)))->assertOk();
    $after = withinTenant(tenantA(), fn () => DB::table('quote_external_offers')->where('id', $offer->id)->first());
    expect($after->status)->toBe('anulada')
        ->and($after->cancellation_ref)->toBe('CXL-998877')
        ->and($after->penalty_amount)->toBe('155.20');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_contains($request->url(), '/bookings/102-3344556') && str_contains($request->url(), 'cancellationFlag=CANCELLATION'));
});

it('sin clave de Hotelbeds en la consola no se ofrece inventario aunque el adaptador esté activo', function () {
    config(['integrations.drivers.travel_inventory' => 'hotelbeds']);
    app()->forgetInstance(TravelInventory::class);
    Http::preventStrayRequests();
    actingAsSeed('U03');

    $state = $this->getJson('/api/v1/quotes/COT-2026-00188/external-offers')->assertOk()->json('data');
    expect($state['available'])->toBeFalse()
        ->and($state['kinds'])->toBe([]);
    expect($this->postJson('/api/v1/quotes/COT-2026-00188/external-offers/search', ['kind' => 'hotel', 'destination' => 'Cusco']))->toBeApiError(409, 'INTEGRATION_UNAVAILABLE');
});

it('el Super Admin guarda la cuenta de Hotelbeds: se prueba antes de guardar, queda cifrada, no se devuelve y se audita', function () {
    Http::preventStrayRequests();
    Http::fake(['api.test.hotelbeds.com/hotel-api/1.0/status' => Http::sequence()->push(['status' => 'OK'])->push(['error' => ['message' => 'Invalid signature']], 401)->push(['status' => 'OK'])]);
    actingAsPlatform();

    $summary = $this->putJson('/api/v1/platform/integrations/travel-inventory', ['api_key' => HB_KEY, 'secret' => HB_SECRET, 'offer_minutes' => 45])->assertOk()->json('data');
    expect($summary['status'])->toBe('sin_probar')
        ->and($summary['offer_minutes'])->toBe(45)
        ->and(collect($summary['credentials'])->pluck('set')->all())->toBe([true, true])
        ->and(json_encode($summary))->not->toContain(HB_SECRET)->not->toContain(HB_KEY);

    $stored = (array) json_decode((string) DB::connection('pgsql_platform')->table('platform_settings')->where('key', TravelInventorySettings::KEY)->value('value'), true);
    expect($stored['credentials'])->not->toContain(HB_KEY)
        ->and(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity_id', 'Secreto')->exists())->toBeTrue();

    expect($this->putJson('/api/v1/platform/integrations/travel-inventory', ['secret' => 'OtroSecreto9']))->toBeApiError(422, 'CFG-INV-01');
    expect($this->putJson('/api/v1/platform/integrations/travel-inventory', ['api_key' => HB_KEY]))->toBeApiError(422, 'CFG-BR-01');

    $tested = $this->postJson('/api/v1/platform/integrations/travel-inventory/test')->assertOk()->json('data');
    expect($tested['test']['ok'])->toBeTrue()
        ->and($tested['status'])->toBe('lista');
    $this->getJson('/api/v1/platform/integrations/travel-inventory')->assertOk()->assertJsonPath('data.status', 'lista')->assertJsonMissingPath('data.credentials.0.value');

    $this->putJson('/api/v1/platform/integrations/travel-inventory', ['api_key' => 'con espacios'])->assertStatus(422)->assertJsonValidationErrors(['api_key']);
});
