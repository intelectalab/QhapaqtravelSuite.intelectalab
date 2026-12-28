<?php

use App\Domain\Integrations\Fake\FakePaymentGateway;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
});

function recargoActivo(bool $on = true): void
{
    withinTenant(tenantA(), fn () => DB::table('fin_gateway_accounts')->where('provider', 'pasarela_local')->update(['pass_fee_to_customer' => $on]));
}

function recargoLink(): array
{
    actingAsSeed('U07');
    $link = test()->postJson('/api/v1/finance/payment-links', ['receivable_id' => 'CXC-00714', 'amount' => '100.00', 'methods' => ['card', 'yape']], critical())->assertCreated()->json('data');

    return [...$link, 'token' => (string) substr((string) $link['url'], strrpos((string) $link['url'], '/') + 1)];
}

function recargoCuota(): object
{
    return withinTenant(tenantA(), fn () => DB::table('fin_receivables as f')->join('booking_reservations as r', 'r.id', '=', 'f.reservation_id')->where('f.code', 'CXC-00714')->first(['f.paid_amount', 'r.id as reservation_id', 'r.total_amount', 'r.currency']));
}

function recargoFilas(string $reservationId): array
{
    return withinTenant(tenantA(), fn () => DB::table('fin_receivables as f')->join('fin_payments as p', 'p.receivable_id', '=', 'f.id')->where('f.reservation_id', $reservationId)->where('f.concept', 'like', 'Recargo por pago con tarjeta%')->get(['f.amount', 'f.status', 'f.kind', 'p.reference', 'p.amount as paid', 'p.status as payment_status'])->all());
}

function recargoPedido(): array
{
    $slug = (string) withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('code', 'CUS-PKG-5D4N')->value('slug'));
    $date = collect(['2026-11', '2026-12', '2027-01'])->flatMap(fn (string $month): array => test()->getJson("/api/v1/public/products/{$slug}/calendar?mes={$month}&viajeros=2", siteOf())->assertOk()->json('data.days'))->firstWhere('sellable', true)['date'];
    $cart = (string) test()->postJson('/api/v1/public/carts/current/items', ['product' => $slug, 'date' => $date, 'adults' => 2], siteOf(extra: critical()))->assertCreated()->json('data.token');

    return test()->withCredentials()->withUnencryptedCookie('ah_cart', $cart)->postJson('/api/v1/public/checkout/orders', [
        'name' => 'Rosa Paredes Luna', 'email' => 'rosa.recargo@checkout.pe', 'phone' => '+51 966 333 445', 'country' => 'Perú', 'doc_type' => 'DNI', 'doc_number' => '47889911', 'billing_type' => 'Boleta',
        'passengers' => webTravelers(2), 'pay_mode' => 'total', 'terms' => true, 'privacy' => true,
    ], siteOf(extra: critical()))->assertCreated()->json('data');
}

it('VT-09: el link muestra el recargo antes de pagar, lo cobra y lo deja como un cargo aparte', function () {
    recargoActivo();
    $before = recargoCuota();
    $link = recargoLink();
    test()->getJson("/api/v1/public/pay/{$link['token']}", siteOf())->assertOk()->assertJsonPath('data.amount', '100.00')->assertJsonPath('data.card_surcharge', ['amount' => '4.71', 'total' => '104.71']);

    $paid = test()->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'card', 'card_token' => 'tok_ok_4242'], siteOf(extra: critical()))->assertOk()->json('data');
    $after = recargoCuota();
    $rows = recargoFilas($before->reservation_id);

    expect($paid['amount'])->toBe('104.71')
        ->and(bcsub((string) $after->paid_amount, (string) $before->paid_amount, 2))->toBe('100.00')
        ->and(bcsub((string) $after->total_amount, (string) $before->total_amount, 2))->toBe('4.71')
        ->and($rows)->toHaveCount(1)
        ->and((string) $rows[0]->amount)->toBe('4.71')
        ->and($rows[0]->kind)->toBe('cargo')
        ->and($rows[0]->status)->toBe('pagada')
        ->and($rows[0]->payment_status)->toBe('aplicado');
});

it('VT-09: Yape no lleva recargo aunque la pasarela lo traslade', function () {
    recargoActivo();
    $before = recargoCuota();
    $link = recargoLink();
    test()->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'yape'], siteOf(extra: critical()))->assertOk();
    $raw = json_encode(['id' => 'evt_'.uniqid(), 'type' => 'payment.approved', 'data' => ['tenant_id' => (string) tenantA()->getKey(), 'reference' => $link['code'], 'scope' => 'payment_link', 'method' => 'yape', 'txn_id' => 'SBX-YAPE-REC']]);
    test()->call('POST', '/api/v1/webhooks/payments/sandbox', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_GATEWAY_SIGNATURE' => FakePaymentGateway::sign($raw)], $raw)->assertOk();

    expect(recargoFilas($before->reservation_id))->toBe([])->and((string) recargoCuota()->total_amount)->toBe((string) $before->total_amount);
});

it('VT-09: sin trasladar la comisión no se muestra ni se cobra recargo', function () {
    recargoActivo(false);
    $before = recargoCuota();
    $link = recargoLink();
    test()->getJson("/api/v1/public/pay/{$link['token']}", siteOf())->assertOk()->assertJsonPath('data.card_surcharge', null);
    $paid = test()->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'card', 'card_token' => 'tok_ok_4242'], siteOf(extra: critical()))->assertOk()->json('data');

    expect($paid['amount'])->toBe('100.00')->and(recargoFilas($before->reservation_id))->toBe([]);
});

it('VT-09: el pedido web cobra el recargo una sola vez, aunque la pasarela repita el aviso', function () {
    recargoActivo();
    $order = recargoPedido();
    $headers = fn (): array => siteOf(extra: [...critical(), 'X-Order-Token' => $order['token']]);
    $view = test()->getJson("/api/v1/public/orders/{$order['code']}", $headers())->assertOk()->json('data');
    $session = test()->postJson("/api/v1/public/orders/{$order['code']}/payment-session", [], $headers())->assertCreated()->json('data');

    expect($view['card_surcharge']['total'])->toBe(bcadd((string) $view['due'], $view['card_surcharge']['amount'], 2))
        ->and($session['amount'])->toBe($view['card_surcharge']['total'])
        ->and($session['surcharge'])->toBe($view['card_surcharge']['amount']);

    test()->postJson("/api/v1/public/orders/{$order['code']}/payments", ['method' => 'tarjeta', 'card_token' => 'tok_ok_1111', 'card_holder' => 'ROSA PAREDES', 'session_id' => $session['session_id']], $headers())->assertOk();
    $row = withinTenant(tenantA(), fn () => DB::table('channel_ecom_orders')->where('code', $order['code'])->first(['id', 'total', 'status']));
    $attempt = withinTenant(tenantA(), fn () => DB::table('channel_ecom_payment_attempts')->where('order_id', $row->id)->first(['amount', 'gateway_txn_id']));
    $raw = json_encode(['id' => 'evt_'.uniqid(), 'type' => 'payment.approved', 'data' => ['tenant_id' => (string) tenantA()->getKey(), 'reference' => $order['code'], 'txn_id' => $attempt->gateway_txn_id]]);
    test()->call('POST', '/api/v1/webhooks/payments/sandbox', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_GATEWAY_SIGNATURE' => FakePaymentGateway::sign($raw)], $raw)->assertOk()->assertJsonPath('data.result', 'duplicado');
    $reservation = (string) withinTenant(tenantA(), fn () => DB::table('booking_reservations')->where('ecom_order_id', $row->id)->value('id'));

    expect($row->status)->toBe('confirmado')
        ->and((string) $attempt->amount)->toBe($view['card_surcharge']['total'])
        ->and((string) $row->total)->toBe($view['card_surcharge']['total'])
        ->and(recargoFilas($reservation))->toHaveCount(1)
        ->and(test()->getJson("/api/v1/public/orders/{$order['code']}", $headers())->assertOk()->json('data.due'))->toBe('0.00');
});
