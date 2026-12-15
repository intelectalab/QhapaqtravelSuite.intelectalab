<?php

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
    freezeBusinessToday();
});

function atribAnuncio(): array
{
    return [
        'first' => ['utm_source' => 'Facebook', 'utm_medium' => 'paid', 'utm_campaign' => 'cusco-verano', 'utm_content' => 'video-15s', 'landing' => 'https://andes.kipucontrol.pe/tours/cusco?utm_source=facebook', 'at' => '2026-01-10T15:00:00Z'],
        'last' => ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'marca-andes', 'utm_term' => 'agencia cusco', 'landing' => '/contacto'],
    ];
}

function atribSolicitud(array $overrides = []): array
{
    return [
        'name' => 'Rosa Huamán Flores',
        'email' => 'rosa.atribucion@viajera.pe',
        'phone' => '+51 955 112 233',
        'destinations' => ['cusco'],
        'start_date' => '2026-10-20',
        'adults' => 2,
        'consent' => true,
        ...$overrides,
    ];
}

function atribDe(string $table, string $value, string $column = 'code'): ?array
{
    return json_decode((string) withinTenant(tenantA(), fn () => DB::table($table)->where($column, $value)->value('attribution')), true);
}

function atribWidgetDate(string $slug): string
{
    foreach (['2026-11', '2026-12', '2027-01'] as $month) {
        foreach (test()->getJson("/api/v1/public/products/{$slug}/calendar?mes={$month}&viajeros=2", siteOf())->assertOk()->json('data.days') as $day) {
            if ($day['sellable']) {
                return $day['date'];
            }
        }
    }

    throw new RuntimeException('Sin fecha vendible');
}

function atribComprador(): array
{
    return [
        'name' => 'Lucía Benavides Ortiz', 'email' => 'lucia.atribucion@checkout.pe', 'phone' => '+51 944 222 333', 'country' => 'Perú', 'doc_type' => 'DNI', 'doc_number' => '41236587', 'billing_type' => 'Boleta',
        'passengers' => webTravelers(2), 'pay_mode' => 'total', 'method' => 'transferencia', 'operation_ref' => 'OP-778899', 'terms' => true, 'privacy' => true,
    ];
}

it('un lead que entra desde un anuncio conserva fuente, medio y campaña del primer y del último contacto', function () {
    $code = $this->postJson('/api/v1/public/leads', atribSolicitud(['attribution' => atribAnuncio()]), siteOf(extra: critical()))->assertCreated()->json('data.code');
    $attribution = atribDe('crm_leads', $code);

    expect($attribution['first'])->toMatchArray(['source' => 'facebook', 'medium' => 'paid', 'campaign' => 'cusco-verano', 'content' => 'video-15s', 'landing' => '/tours/cusco'])
        ->and($attribution['first']['at'])->toStartWith('2026-01-10')
        ->and($attribution['last'])->toMatchArray(['source' => 'google', 'medium' => 'cpc', 'campaign' => 'marca-andes', 'term' => 'agencia cusco'])
        ->and(rowOf('crm_leads', $code)->utm_campaign)->toBe('marca-andes');

    actingAsSeed('U02');
    $detail = $this->getJson("/api/v1/crm/leads/{$code}")->assertOk()->json('data.attribution');
    expect($detail['first']['label'])->toBe('facebook / paid')
        ->and($detail['last']['label'])->toBe('google / cpc')
        ->and($detail['same'])->toBeFalse();
});

it('el clic de un anuncio sin utm se reconoce por su identificador, y también sirven los parámetros sueltos y la red de origen', function () {
    $click = $this->postJson('/api/v1/public/leads', atribSolicitud(['attribution' => ['last' => ['gclid' => 'Cj0KCQ-prueba', 'utm_campaign' => 'busqueda-cusco']]]), siteOf(extra: critical()))->assertCreated()->json('data.code');
    $flat = $this->postJson('/api/v1/public/leads', atribSolicitud(['email' => 'boletin.atribucion@viajera.pe', 'utm_source' => 'boletin', 'utm_medium' => 'email', 'utm_campaign' => 'dic-2026']), siteOf(extra: critical()))->assertCreated()->json('data.code');
    $social = $this->postJson('/api/v1/public/leads', atribSolicitud(['email' => 'insta.atribucion@viajera.pe', 'attribution' => ['last' => ['referrer' => 'https://l.instagram.com/']]]), siteOf(extra: critical()))->assertCreated()->json('data.code');

    expect(atribDe('crm_leads', $click)['last'])->toMatchArray(['source' => 'google', 'medium' => 'cpc', 'campaign' => 'busqueda-cusco', 'click' => 'gclid'])
        ->and(atribDe('crm_leads', $flat)['first'])->toMatchArray(['source' => 'boletin', 'medium' => 'email', 'campaign' => 'dic-2026'])
        ->and(atribDe('crm_leads', $flat)['last']['campaign'])->toBe('dic-2026')
        ->and(atribDe('crm_leads', $social)['last'])->toMatchArray(['source' => 'instagram', 'medium' => 'social', 'referrer' => 'l.instagram.com'])
        ->and(rowOf('crm_leads', $social)->utm_campaign)->toBeNull();
});

it('si la persona vuelve por otro anuncio, el lead abierto guarda el nuevo último contacto y conserva el primero', function () {
    $first = $this->postJson('/api/v1/public/leads', atribSolicitud(['attribution' => ['last' => ['utm_source' => 'facebook', 'utm_medium' => 'paid', 'utm_campaign' => 'cusco-verano']]]), siteOf(extra: critical()))->assertCreated()->json('data.code');
    $second = $this->postJson('/api/v1/public/leads', atribSolicitud(['attribution' => ['last' => ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'marca-andes']]]), siteOf(extra: critical()))->assertCreated()->json('data');

    expect($second['duplicate'])->toBeTrue()
        ->and(atribDe('crm_leads', $first)['first']['campaign'])->toBe('cusco-verano')
        ->and(atribDe('crm_leads', $first)['last']['campaign'])->toBe('marca-andes')
        ->and(rowOf('crm_leads', $first)->utm_campaign)->toBe('marca-andes');

    $this->postJson('/api/v1/public/leads', atribSolicitud(['attribution' => ['last' => ['landing' => '/']]]), siteOf(extra: critical()))->assertCreated();
    expect(atribDe('crm_leads', $first)['last']['campaign'])->toBe('marca-andes');
});

it('el contacto para cotizar y el chat del sitio llevan el origen hasta el lead que crea la bandeja', function () {
    $contact = $this->postJson('/api/v1/public/contact', [
        'name' => 'Gabriela Ríos', 'email' => 'gabriela.atribucion@correo.pe', 'reason' => 'cotizar', 'message' => 'Quiero cotizar un viaje a Arequipa para mayo.', 'consent' => true,
        'attribution' => atribAnuncio(),
    ], siteOf(extra: critical()))->assertCreated()->json('data');

    expect(atribDe('crm_leads', $contact['lead'])['last']['campaign'])->toBe('marca-andes')
        ->and(atribDe('collab_conversations', $contact['code'])['first']['campaign'])->toBe('cusco-verano');

    $chat = $this->postJson('/api/v1/public/chat/sessions', [
        'name' => 'Ana Torres', 'email' => 'ana.atribucion@viajes.pe', 'message' => '¿Tienen cupos para Machu Picchu en diciembre?', 'consent' => true,
        'attribution' => ['last' => ['utm_source' => 'tiktok', 'utm_medium' => 'paid', 'utm_campaign' => 'machu-picchu-dic']],
    ], siteOf())->assertCreated()->json('data');

    actingAsSeed('U02');
    $lead = $this->postJson("/api/v1/inbox/conversations/{$chat['session']}/lead", ['name' => 'Ana Torres', 'email' => 'ana.atribucion@viajes.pe', 'channel' => 'web', 'source' => 'formulario_web', 'interest' => 'paquete'], critical())->assertCreated()->json('data.code');

    expect(atribDe('crm_leads', $lead)['last'])->toMatchArray(['source' => 'tiktok', 'medium' => 'paid', 'campaign' => 'machu-picchu-dic'])
        ->and(atribDe('crm_leads', $lead)['first']['campaign'])->toBe('machu-picchu-dic');
});

it('el lead que se registra por la API del back-office acepta el origen, y sin origen queda vacío', function () {
    actingAsSeed('U02');
    $with = $this->postJson('/api/v1/crm/leads', ['name' => 'Carlos Medina', 'email' => 'carlos.atribucion@prueba.pe', 'channel' => 'web', 'source' => 'formulario_web', 'interest' => 'paquete', 'utm_source' => 'wordpress', 'utm_medium' => 'plugin', 'utm_campaign' => 'blog-cusco'])->assertCreated()->json('data.code');
    $without = $this->postJson('/api/v1/crm/leads', ['name' => 'Elena Paz', 'email' => 'elena.atribucion@prueba.pe', 'channel' => 'web', 'source' => 'formulario_web', 'interest' => 'paquete'])->assertCreated()->json('data.code');

    expect(atribDe('crm_leads', $with)['last'])->toMatchArray(['source' => 'wordpress', 'medium' => 'plugin', 'campaign' => 'blog-cusco'])
        ->and(rowOf('crm_leads', $without)->attribution)->toBeNull()
        ->and($this->getJson("/api/v1/crm/leads/{$without}")->assertOk()->json('data.attribution'))->toBeNull();
});

it('el widget lleva el origen del anuncio desde el traspaso hasta la reserva web', function () {
    $key = (string) withinTenant(tenantA(), fn () => DB::table('channel_widget_config')->value('public_key'));
    $product = withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('code', 'CUS-PKG-5D4N')->first(['code', 'slug']));
    $handoff = $this->postJson('/api/v1/public/widget-handoffs', [
        'product' => $product->code, 'date' => atribWidgetDate($product->slug), 'adults' => 2, 'currency' => 'USD', 'origin' => 'https://blog.andeshorizonte.pe/tours',
        'attribution' => ['first' => ['utm_source' => 'facebook', 'utm_medium' => 'paid', 'utm_campaign' => 'cusco-verano'], 'last' => ['utm_source' => 'blog', 'utm_medium' => 'referral', 'utm_campaign' => 'widget-blog']],
    ], ['X-KipuControl-Key' => $key, ...critical()])->assertCreated()->json('data');

    expect(atribDe('channel_widget_handoffs', $handoff['code'])['last']['campaign'])->toBe('widget-blog');

    $cart = $this->postJson('/api/v1/public/carts', ['handoff' => $handoff['code']], siteOf(extra: critical()))->assertCreated()->json('data');
    $cartId = (string) withinTenant(tenantA(), fn () => DB::table('channel_widget_handoffs')->where('code', $handoff['code'])->value('cart_id'));
    expect(atribDe('channel_web_carts', $cartId, 'id')['first']['campaign'])->toBe('cusco-verano');

    $this->withCredentials()->withUnencryptedCookie('ah_cart', $cart['token'])->postJson('/api/v1/public/checkout/orders', atribComprador(), siteOf(extra: critical()))->assertCreated();
    $orderId = (string) withinTenant(tenantA(), fn () => DB::table('channel_ecom_orders')->where('cart_id', $cartId)->value('id'));

    expect(atribDe('booking_reservations', $orderId, 'ecom_order_id'))->toMatchArray([
        'first' => ['source' => 'facebook', 'medium' => 'paid', 'campaign' => 'cusco-verano', 'at' => atribDe('channel_web_carts', $cartId, 'id')['first']['at']],
        'last' => ['source' => 'blog', 'medium' => 'referral', 'campaign' => 'widget-blog', 'at' => atribDe('channel_web_carts', $cartId, 'id')['last']['at']],
    ]);
});

it('la compra directa en el sitio guarda en la reserva el origen que envía el checkout', function () {
    $token = (string) $this->postJson('/api/v1/public/carts/current/items', ['product' => 'laguna-humantay-full-day', 'date' => '2026-10-04', 'adults' => 2], siteOf(extra: critical()))->assertCreated()->json('data.token');
    $this->withCredentials()->withUnencryptedCookie('ah_cart', $token)->postJson('/api/v1/public/checkout/orders', [
        ...atribComprador(),
        'attribution' => ['last' => ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'humantay-full-day']],
    ], siteOf(extra: critical()))->assertCreated();
    $orderId = (string) withinTenant(tenantA(), fn () => DB::table('channel_ecom_orders')->where('customer_email', 'lucia.atribucion@checkout.pe')->orderByDesc('ordered_at')->value('id'));
    $reservation = (string) withinTenant(tenantA(), fn () => DB::table('booking_reservations')->where('ecom_order_id', $orderId)->value('code'));

    expect(atribDe('booking_reservations', $reservation)['last'])->toMatchArray(['source' => 'google', 'medium' => 'cpc', 'campaign' => 'humantay-full-day']);

    actingAsSeed('U01');
    expect($this->getJson("/api/v1/reservations/{$reservation}")->assertOk()->json('data.attribution.last.label'))->toBe('google / cpc');
});
