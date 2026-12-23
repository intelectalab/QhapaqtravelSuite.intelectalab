<?php

use App\Domain\Finance\Events\PaymentApplied;
use App\Domain\Tracking\Actions\ConversionWorkflow;
use App\Domain\Tracking\Support\ConversionRetries;
use App\Domain\Tracking\Support\TagScope;
use App\Jobs\RecordSiteConversion;
use App\Jobs\RetryFailedConversions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

require_once __DIR__.'/SeguimientoHelpers.php';

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    segCleanSlate();
    Queue::fake();
});

function convMap(array $events): void
{
    actingAsSeed('U01');
    $tag = test()->postJson('/api/v1/marketing/tracking/tags', ['provider' => 'meta_pixel', 'name' => 'Meta', 'measurement_id' => '738201945563121', 'server_side' => true, 'secret' => 'tok-prueba'], critical())->assertCreated()->json('data.code');

    foreach ($events as $event) {
        test()->putJson("/api/v1/marketing/tracking/conversions/{$tag}/{$event}", ['provider_event' => 'Purchase', 'send_value' => true, 'server_side' => true])->assertOk();
    }

    app('auth')->forgetGuards();
}

function convOrder(bool $marketing): array
{
    $slug = (string) withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('code', 'CUS-PKG-5D4N')->value('slug'));
    $date = collect(['2026-11', '2026-12'])->flatMap(fn (string $month) => test()->getJson("/api/v1/public/products/{$slug}/calendar?mes={$month}&viajeros=2", siteOf())->assertOk()->json('data.days'))->firstWhere('sellable', true)['date'];
    $cart = (string) test()->postJson('/api/v1/public/carts/current/items', ['product' => $slug, 'date' => $date, 'adults' => 2], siteOf(extra: critical()))->assertCreated()->json('data.token');

    return test()->withCredentials()->withUnencryptedCookie('ah_cart', $cart)->postJson('/api/v1/public/checkout/orders', [
        'name' => 'Lucía Paredes Soto', 'email' => 'lucia.conversion@checkout.pe', 'phone' => '+51 966 333 445', 'country' => 'Perú', 'doc_type' => 'DNI', 'doc_number' => '47889911', 'billing_type' => 'Boleta',
        'passengers' => webTravelers(2), 'pay_mode' => 'total', 'terms' => true, 'privacy' => true, 'marketing' => $marketing,
    ], siteOf(extra: critical()))->assertCreated()->json('data');
}

function convPay(array $order, array $payment): void
{
    test()->postJson("/api/v1/public/orders/{$order['code']}/payments", $payment, siteOf(extra: [...critical(), 'X-Order-Token' => $order['token']]))->assertOk();
}

function convRunQueued(): void
{
    foreach (Queue::pushed(RecordSiteConversion::class) as $job) {
        withinTenant(tenantA(), fn () => app()->call([$job, 'handle']));
    }
}

function convRows(string $event): array
{
    return withinTenant(tenantA(), fn () => DB::table('mkt_conversion_dispatches')->where('internal_event', $event)->get()->all());
}

function convDispatch(array $extra = []): int
{
    return withinTenant(tenantA(), fn () => (int) DB::table('mkt_conversion_dispatches')->insertGetId([
        'event_id' => (string) Str::uuid7(), 'mapping_id' => DB::table('mkt_conversion_mappings')->value('id'), 'internal_event' => 'compra', 'channel' => 'servidor',
        'status' => 'fallido', 'attempts' => 1, 'error' => 'Sin respuesta', 'occurred_at' => now()->subHour(), ...$extra,
    ]));
}

it('SEG-09: el pago aprobado registra una sola compra con el total del pedido', function () {
    convMap(['compra']);
    $order = convOrder(true);
    convRunQueued();
    expect(convRows('compra'))->toBe([]);

    convPay($order, ['method' => 'tarjeta', 'card_token' => 'tok_ok_1111', 'card_holder' => 'LUCIA PAREDES']);
    convRunQueued();
    convRunQueued();

    $rows = convRows('compra');
    $saved = withinTenant(tenantA(), fn () => DB::table('channel_ecom_orders')->where('code', $order['code'])->first(['id', 'total', 'currency']));
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->status)->toBe('enviado')
        ->and($rows[0]->order_id)->toBe($saved->id)
        ->and($rows[0]->value)->toBe($saved->total)
        ->and($rows[0]->currency)->toBe($saved->currency);
});

it('SEG-07: sin consentimiento de marketing la compra se anota y no se envía', function () {
    convMap(['compra']);
    convPay(convOrder(false), ['method' => 'tarjeta', 'card_token' => 'tok_ok_1111']);
    convRunQueued();

    expect(convRows('compra')[0]->status)->toBe('sin_consentimiento')->and((int) convRows('compra')[0]->attempts)->toBe(0);
});

it('SEG-09: un pago por validar es compra pendiente y no compra', function () {
    convMap(['compra', 'compra_pendiente', 'inicio_pago']);
    $order = convOrder(true);
    convPay($order, ['method' => 'transferencia', 'operation_ref' => '00918273']);
    convRunQueued();

    expect(convRows('compra_pendiente'))->toHaveCount(1)->and(convRows('inicio_pago'))->toHaveCount(1)->and(convRows('compra'))->toBe([]);
});

it('un pago que no viene del sitio no registra conversiones', function () {
    convMap(['compra']);
    $payment = withinTenant(tenantA(), fn () => DB::table('fin_payments as p')->join('booking_reservations as r', 'r.id', '=', 'p.reservation_id')->whereNull('r.ecom_order_id')->value('p.id'));
    withinTenant(tenantA(), fn () => PaymentApplied::dispatch((string) $payment, null));

    Queue::assertNotPushed(RecordSiteConversion::class);
});

it('los formularios del sitio registran su conversión y sin mapeo no se encola nada', function () {
    $contact = fn () => $this->postJson('/api/v1/public/contact', ['name' => 'Rosa Vega Luna', 'email' => 'rosa.conv@correo.pe', 'reason' => 'cotizar', 'message' => 'Quiero viajar a Cusco en julio con mi familia.', 'consent' => true], siteOf(extra: critical()))->assertSuccessful();
    $contact();
    Queue::assertNotPushed(RecordSiteConversion::class);

    convMap(['lead_contacto', 'lead_cotizacion', 'chat_web']);
    $contact();
    $this->postJson('/api/v1/public/chat/sessions', ['name' => 'Rosa Vega', 'email' => 'rosa.conv@correo.pe', 'message' => 'Hola', 'consent' => true], siteOf(extra: critical()))->assertCreated();
    convRunQueued();

    expect(convRows('lead_contacto'))->toHaveCount(1)->and(convRows('chat_web'))->toHaveCount(1)->and(convRows('lead_cotizacion'))->toBe([]);
});

it('sin proveedor real el envío queda pendiente y no gasta intentos', function () {
    convMap(['compra']);
    config(['integrations.require_real' => true]);
    $result = withinTenant(tenantA(), fn () => app(ConversionWorkflow::class)->record(TagScope::tenant(), 'compra', (string) Str::uuid7(), '100.00', 'PEN', true));

    expect($result[0]['status'])->toBe('pendiente')
        ->and((int) convRows('compra')[0]->attempts)->toBe(0)
        ->and(withinTenant(tenantA(), fn () => app(ConversionRetries::class)->run(TagScope::tenant()))['sent'])->toBe(0);
});

it('SEG-10: reintenta los fallidos cuando toca y respeta el máximo de 10', function () {
    convMap(['compra']);
    $due = convDispatch();
    $early = convDispatch(['attempts' => 5]);
    $spent = convDispatch(['attempts' => 10, 'occurred_at' => now()->subDays(20)]);
    $waiting = convDispatch(['status' => 'pendiente', 'attempts' => 0, 'error' => null]);
    withinTenant(tenantA(), fn () => (new RetryFailedConversions)->handle());

    $status = fn (int $id) => withinTenant(tenantA(), fn () => DB::table('mkt_conversion_dispatches')->where('id', $id)->value('status'));
    expect($status($due))->toBe('enviado')->and($status($early))->toBe('fallido')->and($status($spent))->toBe('fallido')->and($status($waiting))->toBe('enviado');
});

it('SEG-10: avisa al administrador al tercer fallo y borra los envíos de más de 90 días', function () {
    convMap(['compra']);
    withinTenant(tenantA(), fn () => DB::table('mkt_tracking_tags')->update(['secret_ref' => null]));
    convDispatch(['attempts' => 2, 'occurred_at' => now()->subHours(3)]);
    $old = convDispatch(['occurred_at' => now()->subDays(91)]);
    withinTenant(tenantA(), fn () => (new RetryFailedConversions)->handle());

    expect(withinTenant(tenantA(), fn () => DB::table('mkt_conversion_dispatches')->where('id', $old)->exists()))->toBeFalse()
        ->and(withinTenant(tenantA(), fn () => DB::table('notif_messages')->where('audience', 'internal')->where('subject', 'like', 'Hay conversiones%')->exists()))->toBeTrue();
});

it('la reserva en la vitrina cuenta para la vitrina y para la agencia dueña del tour', function () {
    lockShowcase();
    convMap(['reserva_vitrina']);
    $platform = DB::connection('pgsql_platform');
    $listing = $platform->table('platform_showcase_listings as l')->join('platform_showcase_agencies as a', 'a.id', '=', 'l.agency_id')->where('a.tenant_id', tenantA()->getKey())->where('l.status', 'publicado')
        ->first(['l.slug', 'l.agency_id', DB::raw('l.languages[1] as language'), DB::raw('l.start_times[1] as time')]);
    $tag = $platform->table('platform_tracking_tags')->insertGetId(['code' => 'PTG-0901', 'provider' => 'meta_pixel', 'name' => 'Meta vitrina', 'measurement_id' => '738201945563122', 'site' => 'vitrina', 'consent_category' => 'marketing', 'status' => 'activo', 'secret_ref' => 'vault://prueba', 'approved_by' => platformUser()->getKey(), 'approved_at' => now()], 'id');
    $platform->table('platform_conversion_mappings')->insert(['tag_id' => $tag, 'internal_event' => 'reserva_vitrina', 'provider_event' => 'Purchase', 'server_side' => true]);

    $this->postJson("/api/v1/showcase/listings/{$listing->slug}/bookings", ['name' => 'Ana Ruiz Paz', 'email' => 'ana.conv@correo.pe', 'date' => now('America/Lima')->addDays(3)->toDateString(), 'time' => $listing->time, 'pax' => 2, 'language' => $listing->language, 'marketing_consent' => true, 'terms' => true, 'consent' => true], critical())->assertSuccessful();
    convRunQueued();

    expect($platform->table('platform_conversion_dispatches')->where('agency_id', $listing->agency_id)->pluck('status')->all())->toBe(['enviado'])
        ->and(convRows('reserva_vitrina'))->toHaveCount(1);
});
