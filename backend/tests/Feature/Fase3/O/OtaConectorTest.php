<?php

use App\Domain\Growth\Ota\OtaPlatformSettings;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

const OTAO_PRODUCT = 'CUS-HUM-FD';

function otaoPlatform(): void
{
    app(OtaPlatformSettings::class)->store('getyourguide', true, 'sandbox', [
        'inbound_user' => 'gyg-entrada',
        'inbound_password' => 'gyg-entrada-clave',
        'outbound_user' => 'gyg-salida',
        'outbound_password' => 'gyg-salida-clave',
    ], null, (string) platformUser()->getKey());
}

function otaoDeparture(int $free): array
{
    return withinTenant(tenantA(), function () use ($free): array {
        $product = DB::table('catalog_products')->where('code', OTAO_PRODUCT)->first(['id']);
        $departure = DB::table('catalog_product_departures')->where('product_id', $product->id)->where('departure_date', '>', BUSINESS_TODAY)
            ->whereNotIn('status', ['cerrada', 'cancelada'])->orderBy('departure_date')->orderBy('departure_time')->first(['id', 'departure_date', 'departure_time', 'sold']);
        DB::table('catalog_product_departures')->where('id', $departure->id)->update(['capacity' => (int) $departure->sold + $free, 'status' => 'abierta']);
        DB::table('catalog_product_departures')->where('product_id', $product->id)->where('departure_date', $departure->departure_date)->where('id', '<>', $departure->id)->update(['status' => 'cerrada']);
        DB::table('catalog_availability_holds')->where('departure_id', $departure->id)->where('status', 'hold')->update(['status' => 'liberada', 'released_reason' => 'Prueba']);

        return ['id' => (string) $departure->id, 'date' => (string) $departure->departure_date];
    });
}

function otaoConnect(string $ota, array $extra = []): array
{
    actingAsSeed('U01');

    return test()->postJson('/api/v1/channels/ota/connections', ['ota' => $ota, 'name' => "Canal {$ota}", 'commission_pct' => 20, 'client_id' => 'CLI-0003', ...$extra])->assertCreated()->json('data');
}

function otao_gyg_call(string $method, string $path, array $body = []): TestResponse
{
    $server = ['PHP_AUTH_USER' => 'gyg-entrada', 'PHP_AUTH_PW' => 'gyg-entrada-clave', 'HTTP_ACCEPT' => 'application/json'];

    return $method === 'GET'
        ? test()->call('GET', $path, $body, [], [], $server)
        : test()->call('POST', $path, [], [], [], [...$server, 'CONTENT_TYPE' => 'application/json'], json_encode(['data' => $body]));
}

function otaoGygSetup(int $free = 4): array
{
    otaoPlatform();
    $departure = otaoDeparture($free);
    $connection = otaoConnect('getyourguide');
    $mapping = test()->putJson("/api/v1/channels/ota/connections/{$connection['code']}/mappings/".OTAO_PRODUCT, ['status' => 'activo', 'price_mode' => 'fijo', 'fixed_price' => 150])->assertOk()->json('data');

    expect($mapping['ota_product_ref'])->toBe($connection['public_token'].'.'.OTAO_PRODUCT);

    return ['connection' => $connection, 'product' => $mapping['ota_product_ref'], ...$departure];
}

function otaoVacancies(array $setup): array
{
    $rows = otao_gyg_call('GET', '/api/v1/ota/getyourguide/1/get-availabilities', ['productId' => $setup['product'], 'fromDateTime' => "{$setup['date']}T00:00:00", 'toDateTime' => "{$setup['date']}T23:59:59"])->assertOk()->json('data.availabilities');

    return array_column($rows, 'vacancies');
}

function otaoBook(array $setup, string $reference, int $pax = 2): TestResponse
{
    $slot = otao_gyg_call('GET', '/api/v1/ota/getyourguide/1/get-availabilities', ['productId' => $setup['product'], 'fromDateTime' => "{$setup['date']}T00:00:00", 'toDateTime' => "{$setup['date']}T23:59:59"])->json('data.availabilities.0.dateTime');
    $items = [['category' => 'ADULT', 'count' => $pax]];
    $reservation = otao_gyg_call('POST', '/api/v1/ota/getyourguide/1/reserve', ['productId' => $setup['product'], 'dateTime' => $slot, 'bookingItems' => $items, 'gygBookingReference' => $reference])->assertOk()->json('data.reservationReference');

    expect($reservation)->toStartWith($setup['connection']['public_token'].'.HLD-');

    return otao_gyg_call('POST', '/api/v1/ota/getyourguide/1/book', [
        'productId' => $setup['product'],
        'reservationReference' => $reservation,
        'gygBookingReference' => $reference,
        'currency' => 'USD',
        'dateTime' => $slot,
        'bookingItems' => $items,
        'travelers' => [['firstName' => 'Emma', 'lastName' => 'Larsen', 'email' => 'emma.larsen@example.com', 'phoneNumber' => '+45 2012 3456'], ['firstName' => 'Jonas', 'lastName' => 'Larsen']],
    ]);
}

function otaoBooking(string $reference): ?object
{
    return withinTenant(tenantA(), fn () => DB::table('channel_ota_bookings')->where('ota_booking_ref', $reference)->first());
}

it('incidencia 13: una venta directa baja la disponibilidad que ve la OTA y se publica sola en GetYourGuide', function () {
    Http::preventStrayRequests();
    Http::fake(['supplier-api.getyourguide.com/*' => Http::response(['data' => ['status' => 'ok']])]);
    config(['integrations.drivers.ota' => 'live']);
    $setup = otaoGygSetup(4);

    expect(otaoVacancies($setup))->toBe([4]);

    $this->postJson('/api/v1/reservations', ['client_id' => 'CLI-0003', 'product_id' => OTAO_PRODUCT, 'adt' => 3, 'departure_id' => $setup['id']], critical())->assertCreated();

    expect(otaoVacancies($setup))->toBe([1]);
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/1/notify-availability-update')
        && $request['data']['productId'] === $setup['product']
        && collect($request['data']['availabilities'])->contains(fn (array $slot): bool => str_starts_with($slot['dateTime'], $setup['date']) && $slot['vacancies'] === 1)
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('gyg-salida:gyg-salida-clave')));
});

it('incidencia 13: una reserva hecha en GetYourGuide entra con sus pasajeros y su canal de origen, y un reenvío no la duplica', function () {
    $setup = otaoGygSetup(4);

    $first = otaoBook($setup, 'GYG-RT-1001')->assertOk()->json('data');
    $booking = otaoBooking('GYG-RT-1001');

    expect($first['bookingReference'])->toStartWith('OTA-')
        ->and($booking->status)->toBe('confirmada')
        ->and($booking->source)->toBe('api')
        ->and($booking->hold_id)->not->toBeNull();

    $reservation = withinTenant(tenantA(), fn () => DB::table('booking_reservations')->where('id', $booking->reservation_id)->first());
    $passengers = withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('reservation_id', $booking->reservation_id)->orderBy('seq')->get());
    $snapshot = json_decode((string) $reservation->catalog_snapshot, true);

    expect($reservation->status)->toBe('confirmada')
        ->and($snapshot['ota']['ota'])->toBe('GetYourGuide')
        ->and($snapshot['ota']['connection'])->toBe($setup['connection']['code'])
        ->and($snapshot['ota']['booking_ref'])->toBe('GYG-RT-1001')
        ->and($passengers->pluck('full_name')->all())->toBe(['Emma Larsen', 'Jonas Larsen'])
        ->and($passengers->first()->email)->toBe('emma.larsen@example.com')
        ->and((bool) $passengers->first()->is_placeholder)->toBeFalse()
        ->and(otaoVacancies($setup))->toBe([2]);

    expect(otaoBook($setup, 'GYG-RT-1001')->json('data.bookingReference') ?? otao_gyg_call('POST', '/api/v1/ota/getyourguide/1/book', ['productId' => $setup['product'], 'gygBookingReference' => 'GYG-RT-1001', 'dateTime' => $setup['date'].'T00:00:00', 'bookingItems' => [['category' => 'ADULT', 'count' => 2]]])->json('data.bookingReference'))->toBe($first['bookingReference']);
    expect(withinTenant(tenantA(), fn () => DB::table('channel_ota_bookings')->where('ota_booking_ref', 'GYG-RT-1001')->count()))->toBe(1);

    $this->getJson('/api/v1/channels/ota/bookings?filter[connection]='.$setup['connection']['code'])->assertOk()
        ->assertJsonPath('data.0.source', 'api')
        ->assertJsonPath('data.0.reservation', $reservation->code);
});

it('incidencia 13: sin cupo la OTA recibe NO_AVAILABILITY y una credencial ajena AUTHORIZATION_FAILURE', function () {
    $setup = otaoGygSetup(1);
    $slot = otao_gyg_call('GET', '/api/v1/ota/getyourguide/1/get-availabilities', ['productId' => $setup['product'], 'fromDateTime' => "{$setup['date']}T00:00:00", 'toDateTime' => "{$setup['date']}T23:59:59"])->json('data.availabilities.0.dateTime');

    otao_gyg_call('POST', '/api/v1/ota/getyourguide/1/reserve', ['productId' => $setup['product'], 'dateTime' => $slot, 'bookingItems' => [['category' => 'ADULT', 'count' => 3]], 'gygBookingReference' => 'GYG-FULL'])
        ->assertOk()->assertJsonPath('errorCode', 'NO_AVAILABILITY');

    $this->call('GET', '/api/v1/ota/getyourguide/1/get-availabilities', ['productId' => $setup['product'], 'fromDateTime' => "{$setup['date']}T00:00:00", 'toDateTime' => "{$setup['date']}T23:59:59"], [], [], ['PHP_AUTH_USER' => 'gyg-entrada', 'PHP_AUTH_PW' => 'otra-clave'])
        ->assertOk()->assertJsonPath('errorCode', 'AUTHORIZATION_FAILURE');
    otao_gyg_call('GET', '/api/v1/ota/getyourguide/1/get-availabilities', ['productId' => 'zzzzzzzzzzzz.'.OTAO_PRODUCT, 'fromDateTime' => "{$setup['date']}T00:00:00", 'toDateTime' => "{$setup['date']}T23:59:59"])
        ->assertOk()->assertJsonPath('errorCode', 'AUTHORIZATION_FAILURE');
});

it('incidencia 13: cancelar en el sistema libera el cupo, avisa y deja la cancelación pendiente en la OTA hasta marcarla', function () {
    Http::preventStrayRequests();
    Http::fake(['supplier-api.getyourguide.com/*' => Http::response(['data' => ['status' => 'ok']])]);
    config(['integrations.drivers.ota' => 'live']);
    $setup = otaoGygSetup(4);
    otaoBook($setup, 'GYG-RT-2001')->assertOk();
    $booking = otaoBooking('GYG-RT-2001');
    $code = (string) withinTenant(tenantA(), fn () => DB::table('booking_reservations')->where('id', $booking->reservation_id)->value('code'));
    Http::fake(['supplier-api.getyourguide.com/*' => Http::response(['data' => ['status' => 'ok']])]);

    $this->postJson("/api/v1/reservations/{$code}/cancel", ['reason' => 'Cambio de planes', 'detail' => 'El pasajero avisó por correo a la agencia.'], critical(reservationLock($code)))->assertOk();

    $flagged = otaoBooking('GYG-RT-2001');
    expect($flagged->ota_cancel_status)->toBe('pendiente')
        ->and($flagged->ota_cancel_note)->toContain('GYG-RT-2001')
        ->and(otaoVacancies($setup))->toBe([4])
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Reserva OTA')->where('action', 'cancelacion_pendiente')->exists()))->toBeTrue();
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/1/notify-availability-update')
        && collect($request['data']['availabilities'])->contains(fn (array $slot): bool => str_starts_with($slot['dateTime'], $setup['date']) && $slot['vacancies'] === 4));

    $this->getJson('/api/v1/channels/ota/connections')->assertOk()->assertJsonPath('data.kpis.pending_cancellations', 1);
    $this->getJson('/api/v1/channels/ota/bookings?filter[ota_cancel_status]=pendiente')->assertOk()->assertJsonPath('data.0.ota_cancel_label', 'Cancelar en la OTA');

    $this->postJson("/api/v1/channels/ota/bookings/{$booking->id}/cancelled-in-ota")->assertOk()->assertJsonPath('data.ota_cancel_status', 'hecha');
    $this->postJson("/api/v1/channels/ota/bookings/{$booking->id}/cancelled-in-ota")->assertStatus(409);

    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Reserva OTA')->where('action', 'cancelar_en_ota')->exists()))->toBeTrue();
    otao_gyg_call('POST', '/api/v1/ota/getyourguide/1/cancel-booking', ['productId' => $setup['product'], 'gygBookingReference' => 'GYG-RT-2001', 'bookingReference' => 'x'])->assertOk()->assertJsonPath('errorCode', 'BOOKING_ALREADY_CANCELED');
});

it('incidencia 13: si GetYourGuide cancela, la reserva se cancela, el cupo vuelve y repetir la llamada no falla', function () {
    $setup = otaoGygSetup(4);
    otaoBook($setup, 'GYG-RT-3001')->assertOk();

    otao_gyg_call('POST', '/api/v1/ota/getyourguide/1/cancel-booking', ['productId' => $setup['product'], 'gygBookingReference' => 'GYG-RT-3001'])->assertOk()->assertJsonMissingPath('errorCode');
    otao_gyg_call('POST', '/api/v1/ota/getyourguide/1/cancel-booking', ['productId' => $setup['product'], 'gygBookingReference' => 'GYG-RT-3001'])->assertOk()->assertJsonMissingPath('errorCode');

    $booking = otaoBooking('GYG-RT-3001');
    expect($booking->status)->toBe('cancelada')
        ->and(withinTenant(tenantA(), fn () => DB::table('booking_reservations')->where('id', $booking->reservation_id)->value('status')))->toBe('cancelada')
        ->and(otaoVacancies($setup))->toBe([4]);
});

it('incidencia 13: el cupo por OTA y el cierre de ventas limitan lo que se publica', function () {
    $setup = otaoGygSetup(6);
    $url = "/api/v1/channels/ota/connections/{$setup['connection']['code']}/mappings/".OTAO_PRODUCT;

    $this->putJson($url, ['status' => 'activo', 'price_mode' => 'fijo', 'fixed_price' => 150, 'allotment' => 2])->assertOk()->assertJsonPath('data.allotment', 2);
    expect(otaoVacancies($setup))->toBe([2]);

    $this->putJson($url, ['status' => 'activo', 'price_mode' => 'fijo', 'fixed_price' => 150, 'stop_sale' => true])->assertOk()->assertJsonPath('data.stop_sale', true);
    expect(array_sum(otaoVacancies($setup)))->toBe(0);

    $this->putJson($url, ['allotment' => 9000])->assertUnprocessable()->assertJsonValidationErrors('allotment');
});

it('incidencia 13: Civitatis consulta por OCTO con el token emitido y confirma la reserva con su contacto', function () {
    otaoDeparture(4);
    $connection = otaoConnect('civitatis');
    $token = $connection['issued_token'];
    $this->putJson("/api/v1/channels/ota/connections/{$connection['code']}/mappings/".OTAO_PRODUCT, ['status' => 'activo', 'price_mode' => 'fijo', 'fixed_price' => 150])->assertOk();
    $date = otaoDeparture(4)['date'];
    $headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json', 'Octo-Capabilities' => 'octo/pricing'];

    expect(strlen($token))->toBe(40)->and($this->getJson('/api/v1/channels/ota/connections')->json('data.connections.0'))->not->toHaveKey('issued_token');
    $this->getJson('/api/v1/ota/civitatis/octo/products', ['Authorization' => 'Bearer token-equivocado', 'Accept' => 'application/json'])->assertUnauthorized();
    $this->getJson('/api/v1/ota/civitatis/octo/products', $headers)->assertOk()->assertJsonPath('0.id', OTAO_PRODUCT);

    $slot = $this->postJson('/api/v1/ota/civitatis/octo/availability', ['productId' => OTAO_PRODUCT, 'optionId' => 'DEFAULT', 'localDateStart' => $date, 'localDateEnd' => $date], $headers)->assertOk()->json('0');
    expect($slot['vacancies'])->toBe(4)->and($slot['unitPricing'][0]['retail'] ?? $slot['unitPricing'][0]['net'] ?? null)->not->toBeNull();

    $uuid = '0f3a1c52-7d1e-4f39-9a51-3b8f2d6e1c01';
    $this->postJson('/api/v1/ota/civitatis/octo/bookings', ['uuid' => $uuid, 'productId' => OTAO_PRODUCT, 'optionId' => 'DEFAULT', 'availabilityId' => $slot['id'], 'unitItems' => [['unitId' => 'adult'], ['unitId' => 'adult']]], $headers)
        ->assertOk()->assertJsonPath('status', 'ON_HOLD');
    $this->postJson("/api/v1/ota/civitatis/octo/bookings/{$uuid}/confirm", ['resellerReference' => 'CIV-778899', 'contact' => ['fullName' => 'Lucía Pereira', 'emailAddress' => 'lucia@example.com']], $headers)
        ->assertOk()->assertJsonPath('status', 'CONFIRMED')->assertJsonPath('resellerReference', 'CIV-778899');

    $booking = otaoBooking($uuid);
    expect($booking->status)->toBe('confirmada')->and($booking->ota_alt_ref)->toBe('CIV-778899')
        ->and(withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('reservation_id', $booking->reservation_id)->where('seq', 1)->value('full_name')))->toBe('Lucía Pereira');

    $this->deleteJson("/api/v1/ota/civitatis/octo/bookings/{$uuid}", [], $headers)->assertOk()->assertJsonPath('status', 'CANCELLED');
    expect(otaoBooking($uuid)->status)->toBe('cancelada');
});

it('incidencia 13: Viator verifica la clave por operador y reserva por el sobre v1 con referencia del proveedor', function () {
    $date = otaoDeparture(4)['date'];
    $connection = otaoConnect('viator', ['account_ref' => 'SUP-7788', 'api_key' => 'viator-clave-operador-1']);
    $this->putJson("/api/v1/channels/ota/connections/{$connection['code']}/mappings/".OTAO_PRODUCT, ['ota_product_ref' => 'VIA-HUM', 'ota_option_ref' => 'VIA-HUM-AM', 'status' => 'activo', 'price_mode' => 'fijo', 'fixed_price' => 150])->assertOk();
    $headers = ['X-Api-Key' => 'viator-clave-operador-1', 'Accept' => 'application/json'];

    $this->postJson('/api/v1/ota/viator/v2/availability/check', ['supplierId' => 'SUP-7788', 'productCode' => 'VIA-HUM', 'tourGradeCode' => 'VIA-HUM-AM', 'travelDate' => $date, 'paxMix' => [['ageBand' => 'ADULT', 'numberOfTravelers' => 2]]], ['X-Api-Key' => 'otra', 'Accept' => 'application/json'])->assertUnauthorized();

    $booking = $this->postJson('/api/v1/ota/viator/booking', ['requestType' => 'BookingRequest', 'data' => [
        'ApiKey' => 'viator-clave-operador-1',
        'SupplierId' => 'SUP-7788',
        'BookingReference' => 'BR-554433',
        'TravelDate' => $date,
        'SupplierProductCode' => 'VIA-HUM',
        'TourOptions' => ['SupplierOptionCode' => 'VIA-HUM-AM'],
        'Traveller' => [['GivenName' => 'Ana', 'Surname' => 'Souza', 'LeadTraveller' => true, 'AgeBand' => 'ADULT'], ['GivenName' => 'Rui', 'Surname' => 'Souza', 'AgeBand' => 'ADULT']],
        'ContactDetail' => ['ContactType' => 'email', 'ContactValue' => 'ana@example.com'],
    ]], $headers)->assertOk();

    expect($booking->json('data.TransactionStatus.Status'))->toBe('CONFIRMED')
        ->and($booking->json('data.SupplierConfirmationNumber'))->toStartWith('OTA-')
        ->and(otaoBooking('BR-554433')->status)->toBe('confirmada');
});

it('incidencia 13: sin la conexión certificada la OTA aparece «Sin configurar» y no deja conectar', function () {
    config(['integrations.require_real' => true]);
    actingAsSeed('U01');

    $otas = collect($this->getJson('/api/v1/channels/ota/connections')->assertOk()->json('data.otas'))->keyBy('value');
    expect($otas['getyourguide']['state_label'])->toBe('Sin configurar')->and($otas['getyourguide']['ready'])->toBeFalse()
        ->and($otas['otro']['ready'])->toBeTrue();

    expect($this->postJson('/api/v1/channels/ota/connections', ['ota' => 'getyourguide', 'name' => 'GetYourGuide']))->toBeApiError(409, 'OTA-NOT-CONFIGURED');
    $this->call('GET', '/api/v1/ota/getyourguide/1/get-availabilities', ['productId' => 'x.y'], [], [], ['PHP_AUTH_USER' => 'a', 'PHP_AUTH_PW' => 'b'])->assertOk()->assertJsonPath('errorCode', 'AUTHORIZATION_FAILURE');
});

it('incidencia 13: la consola activa GetYourGuide con claves cifradas, las prueba y audita cada cambio', function () {
    actingAsPlatform();

    $this->putJson('/api/v1/platform/integrations/ota/getyourguide', ['enabled' => true, 'mode' => 'sandbox'])->assertStatus(422)->assertJsonPath('code', 'CFG-OTA-01');

    $data = $this->putJson('/api/v1/platform/integrations/ota/getyourguide', ['enabled' => true, 'mode' => 'sandbox', 'secrets' => [
        'inbound_user' => 'gyg-entrada', 'inbound_password' => 'gyg-entrada-clave', 'outbound_user' => 'gyg-salida', 'outbound_password' => 'gyg-salida-clave',
    ]])->assertOk()->json('data');
    $gyg = collect($data['otas'])->firstWhere('ota', 'getyourguide');

    expect($gyg['state'])->toBe('activa')->and(json_encode($data))->not->toContain('gyg-salida-clave')
        ->and((string) DB::connection('pgsql_platform')->table('platform_settings')->where('key', OtaPlatformSettings::KEY)->value('value'))->not->toContain('gyg-salida-clave')
        ->and(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity', 'Conexión de plataforma con OTA')->where('action', 'actualizar')->count())->toBeGreaterThanOrEqual(5);

    $this->postJson('/api/v1/platform/integrations/ota/getyourguide/test')->assertOk()->assertJsonPath('data.test.ok', true);
    $this->putJson('/api/v1/platform/integrations/ota/getyourguide', ['enabled' => true, 'mode' => 'sandbox'])->assertStatus(422)->assertJsonPath('code', 'CFG-BR-01');
    $this->putJson('/api/v1/platform/integrations/ota/expedia', ['enabled' => true, 'mode' => 'sandbox'])->assertNotFound();
});

it('incidencia 13: los demás pasos de cada protocolo responden como piden GetYourGuide, Viator y Civitatis', function () {
    $setup = otaoGygSetup(4);
    $slot = otao_gyg_call('GET', '/api/v1/ota/getyourguide/1/get-availabilities', ['productId' => $setup['product'], 'fromDateTime' => "{$setup['date']}T00:00:00", 'toDateTime' => "{$setup['date']}T23:59:59"])->json('data.availabilities.0.dateTime');
    $hold = otao_gyg_call('POST', '/api/v1/ota/getyourguide/1/reserve', ['productId' => $setup['product'], 'dateTime' => $slot, 'bookingItems' => [['category' => 'ADULT', 'count' => 3]], 'gygBookingReference' => 'GYG-HOLD-1'])->json('data.reservationReference');
    expect(otaoVacancies($setup))->toBe([1]);
    otao_gyg_call('POST', '/api/v1/ota/getyourguide/1/cancel-reservation', ['reservationReference' => $hold, 'gygBookingReference' => 'GYG-HOLD-1'])->assertOk()->assertJsonMissingPath('errorCode');
    expect(otaoVacancies($setup))->toBe([4]);

    otao_gyg_call('GET', "/api/v1/ota/getyourguide/1/suppliers/{$setup['connection']['public_token']}/products")->assertOk()->assertJsonPath('data.products.0.productId', $setup['product']);
    otao_gyg_call('POST', '/api/v1/ota/getyourguide/1/notify', ['notificationType' => 'PRODUCT_DEACTIVATION', 'productId' => $setup['product'], 'description' => 'Producto retirado del catálogo'])->assertOk()->assertJsonMissingPath('errorCode');
    $deactivated = $this->getJson("/api/v1/channels/ota/connections/{$setup['connection']['code']}/mappings")->json('data.mappings.0');
    expect($deactivated['status'])->toBe('error')->and($deactivated['last_error'])->toContain('Producto retirado del catálogo');

    $viator = otaoConnect('viator', ['account_ref' => 'SUP-8899', 'api_key' => 'viator-clave-operador-2']);
    $this->putJson("/api/v1/channels/ota/connections/{$viator['code']}/mappings/".OTAO_PRODUCT, ['ota_product_ref' => 'VIA-HUM', 'ota_option_ref' => 'VIA-HUM-AM', 'status' => 'activo', 'price_mode' => 'fijo', 'fixed_price' => 150])->assertOk();
    $key = ['X-Api-Key' => 'viator-clave-operador-2', 'Accept' => 'application/json'];

    $this->postJson('/api/v1/ota/viator/tourlist', ['requestType' => 'TourListRequest', 'data' => ['SupplierId' => 'SUP-8899']], $key)->assertOk()->assertJsonPath('data.Tour.0.SupplierProductCode', 'VIA-HUM');
    $this->postJson('/api/v1/ota/viator/v2/availability/calendar', ['supplierId' => 'SUP-8899', 'productOptionIds' => ['VIA-HUM-AM'], 'startDate' => $setup['date'], 'endDate' => $setup['date']], $key)->assertOk()->assertJsonPath('productOptions.0.dates.0.date', $setup['date']);
    $this->postJson('/api/v1/ota/viator/v2/reserve', ['supplierId' => 'SUP-8899', 'productOptionId' => 'VIA-HUM-AM', 'travelDate' => $setup['date'], 'totalTravelers' => 9, 'bookingReference' => 'BR-FULL'], $key)->assertOk()->assertJsonPath('status', 'NOT_RESERVED')->assertJsonPath('reason', 'SOLD_OUT');
    $this->postJson('/api/v1/ota/viator/v2/reserve', ['supplierId' => 'SUP-8899', 'productOptionId' => 'VIA-HUM-AM', 'travelDate' => $setup['date'], 'totalTravelers' => 2, 'bookingReference' => 'BR-77'], $key)->assertOk()->assertJsonPath('status', 'RESERVED');
    $this->postJson('/api/v1/ota/viator/booking', ['data' => ['SupplierId' => 'SUP-8899', 'BookingReference' => 'BR-77', 'TravelDate' => $setup['date'], 'SupplierProductCode' => 'VIA-HUM', 'TourOptions' => ['SupplierOptionCode' => 'VIA-HUM-AM'], 'Traveller' => [['GivenName' => 'Ana', 'Surname' => 'Souza'], ['GivenName' => 'Rui', 'Surname' => 'Souza']]]], $key)->assertOk()->assertJsonPath('data.TransactionStatus.Status', 'CONFIRMED');
    $this->postJson('/api/v1/ota/viator/booking-amendment', ['data' => ['SupplierId' => 'SUP-8899', 'BookingReference' => 'BR-77']], $key)->assertOk()->assertJsonPath('data.TransactionStatus.Status', 'REJECTED');
    $this->postJson('/api/v1/ota/viator/booking-cancellation', ['data' => ['SupplierId' => 'SUP-8899', 'BookingReference' => 'BR-77', 'Reason' => 'Cliente enfermo']], $key)->assertOk()->assertJsonPath('data.TransactionStatus.Status', 'CONFIRMED');
    $this->postJson('/api/v1/ota/viator/booking-cancellation', ['data' => ['SupplierId' => 'SUP-8899', 'BookingReference' => 'BR-77']], $key)->assertOk()->assertJsonPath('data.TransactionStatus.Status', 'CONFIRMED');
    expect(otaoBooking('BR-77')->status)->toBe('cancelada');

    $civitatis = otaoConnect('civitatis');
    $this->putJson("/api/v1/channels/ota/connections/{$civitatis['code']}/mappings/".OTAO_PRODUCT, ['status' => 'activo'])->assertOk();
    $bearer = ['Authorization' => "Bearer {$civitatis['issued_token']}", 'Accept' => 'application/json'];
    $availability = $this->postJson('/api/v1/ota/civitatis/octo/availability', ['productId' => OTAO_PRODUCT, 'localDateStart' => $setup['date'], 'localDateEnd' => $setup['date']], $bearer)->json('0.id');
    $uuid = '7b0c2f10-5a8e-4c51-8d0e-9a6c1b2d3e44';
    $this->postJson('/api/v1/ota/civitatis/octo/bookings', ['uuid' => $uuid, 'productId' => OTAO_PRODUCT, 'availabilityId' => $availability, 'unitItems' => [['unitId' => 'adult']]], $bearer)->assertOk();
    $this->postJson("/api/v1/ota/civitatis/octo/bookings/{$uuid}/cancel", [], $bearer)->assertOk()->assertJsonPath('status', 'CANCELLED');
    expect(otaoBooking($uuid))->toBeNull();
});
