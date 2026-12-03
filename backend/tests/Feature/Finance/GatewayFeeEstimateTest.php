<?php

use App\Domain\Integrations\Fake\FakePaymentGateway;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

function feeLink(): array
{
    actingAsSeed('U07');
    $link = test()->postJson('/api/v1/finance/payment-links', ['receivable_id' => 'CXC-00714', 'amount' => '100.00', 'methods' => ['card', 'yape']], critical())->assertCreated()->json('data');

    return [...$link, 'token' => (string) substr((string) $link['url'], strrpos((string) $link['url'], '/') + 1)];
}

function feeOf(string $paymentCode): ?object
{
    return withinTenant(tenantA(), fn () => DB::table('fin_payment_fees as f')->join('fin_payments as p', 'p.id', '=', 'f.payment_id')->where('p.code', $paymentCode)->first(['f.*']));
}

function feeReservation(): object
{
    return withinTenant(tenantA(), fn () => DB::table('fin_receivables as r')->join('booking_reservations as b', 'b.id', '=', 'r.reservation_id')->where('r.code', 'CXC-00714')->first(['b.id', 'b.code']));
}

it('VT-08: el cobro con tarjeta de un link crea la comisión estimada de la pasarela con la fórmula del neto', function () {
    $link = feeLink();
    $paid = test()->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'card', 'card_token' => 'tok_ok_4242'], siteOf(extra: critical()))->assertOk()->json('data');
    $fee = feeOf($paid['payment']);
    $gateway = withinTenant(tenantA(), fn () => DB::table('fin_gateway_accounts')->where('id', $fee->gateway_account_id)->first());

    expect($fee)->not->toBeNull()
        ->and($fee->status)->toBe('estimado')
        ->and($gateway->provider)->toBe('pasarela_local')
        ->and((string) $fee->gross)->toBe('100.00')
        ->and((string) $fee->fee)->toBe('3.99')
        ->and((string) $fee->fee_tax)->toBe('0.72')
        ->and((string) $fee->net)->toBe((string) BigDecimal::of($fee->gross)->minus($fee->fee)->minus($fee->fee_tax)->minus($fee->fx_spread)->toScale(2));
});

it('VT-08: el pago informado por Yape no genera comisión de pasarela', function () {
    $link = feeLink();
    test()->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'yape'], siteOf(extra: critical()))->assertOk();
    $raw = json_encode(['id' => 'evt_'.uniqid(), 'type' => 'payment.approved', 'data' => ['tenant_id' => (string) tenantA()->getKey(), 'reference' => $link['code'], 'scope' => 'payment_link', 'method' => 'yape', 'txn_id' => 'SBX-YAPE-FEE']]);
    test()->call('POST', '/api/v1/webhooks/payments/sandbox', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_GATEWAY_SIGNATURE' => FakePaymentGateway::sign($raw)], $raw)->assertOk();
    $code = (string) withinTenant(tenantA(), fn () => DB::table('fin_payments')->where('reference', 'SBX-YAPE-FEE')->value('code'));

    expect($code)->not->toBe('')->and(feeOf($code))->toBeNull();
});

it('VT-08: sin una pasarela de tarjeta activa el cobro se registra sin comisión estimada', function () {
    withinTenant(tenantA(), fn () => DB::table('fin_gateway_accounts')->where('provider', 'pasarela_local')->update(['status' => 'pausada']));
    $link = feeLink();
    $paid = test()->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'card', 'card_token' => 'tok_ok_4242'], siteOf(extra: critical()))->assertOk()->json('data');

    expect(feeOf($paid['payment']))->toBeNull();
});

it('VT-08: la rentabilidad y la liquidación de la reserva descuentan la comisión de la pasarela', function () {
    $reservation = feeReservation();
    actingAsSeed('U07');
    $rowOf = fn () => collect(test()->getJson('/api/v1/finance/profitability')->assertOk()->json('data.rows'))->firstWhere('code', $reservation->code);
    $before = $rowOf();
    $statementBefore = test()->getJson("/api/v1/finance/reservations/{$reservation->code}/settlement")->assertOk()->json('data.statement');

    $link = feeLink();
    $paid = test()->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'card', 'card_token' => 'tok_ok_4242'], siteOf(extra: critical()))->assertOk()->json('data');
    $fee = feeOf($paid['payment']);
    $fx = (string) withinTenant(tenantA(), fn () => DB::table('fin_payments')->where('code', $paid['payment'])->value('fx_rate'));
    $cost = BigDecimal::of($fee->fee)->plus($fee->fee_tax)->plus($fee->fx_spread)->multipliedBy($fee->currency === 'PEN' ? '1' : $fx)->toScale(2, RoundingMode::HALF_UP);

    actingAsSeed('U07');
    $after = $rowOf();
    $statement = test()->getJson("/api/v1/finance/reservations/{$reservation->code}/settlement")->assertOk()->json('data.statement');

    expect(round($after['gateway_fees_pen'] - $before['gateway_fees_pen'], 2))->toBe(round((float) (string) $cost, 2))
        ->and(round($before['net_pen'] - $after['net_pen'], 2))->toBe(round((float) (string) $cost, 2))
        ->and((string) BigDecimal::of($statement['gateway_fees'])->minus($statementBefore['gateway_fees']))->toBe((string) $cost->toScale(2))
        ->and((string) BigDecimal::of($statementBefore['net'])->minus($statement['net']))->toBe((string) $cost->toScale(2));
});
