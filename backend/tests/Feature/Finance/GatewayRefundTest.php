<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
});

function refundCardPayment(): object
{
    actingAsSeed('U07');
    $link = test()->postJson('/api/v1/finance/payment-links', ['receivable_id' => 'CXC-00714', 'amount' => '100.00', 'methods' => ['card']], critical())->assertCreated()->json('data');
    $token = (string) substr((string) $link['url'], strrpos((string) $link['url'], '/') + 1);
    $code = test()->postJson("/api/v1/public/pay/{$token}/checkout", ['method' => 'card', 'card_token' => 'tok_ok_4242'], siteOf(extra: critical()))->assertOk()->json('data.payment');

    return withinTenant(tenantA(), fn () => DB::table('fin_payments')->where('code', $code)->first());
}

function refundPending(object $source, string $amount): string
{
    $code = 'PAG-RF'.random_int(10000, 99999);
    withinTenant(tenantA(), fn () => DB::table('fin_payments')->insert(['id' => (string) Str::uuid7(), 'code' => $code, 'reservation_id' => $source->reservation_id, 'kind' => 'reembolso', 'source' => 'reserva', 'method' => 'Reembolso (mismo medio de pago)', 'amount' => $amount, 'currency' => $source->currency, 'fx_rate' => $source->fx_rate, 'paid_on' => now()->toDateString(), 'status' => 'pendiente']));

    return $code;
}

function refundRow(string $code): array
{
    actingAsSeed('U07');

    return collect(test()->getJson('/api/v1/finance/payments')->assertOk()->json('data.rows'))->firstWhere('code', $code);
}

function refundConnectedAs(object $source, string $provider, array $credentials): string
{
    Http::fake(['api.culqi.com/v2/charges?limit=1' => Http::response(['data' => []]), 'apisandbox.vnforappstest.com/api.security/v1/security' => Http::response('eyJ.token.niubiz', 201)]);
    actingAsSeed('U01');
    $account = (string) test()->postJson('/api/v1/finance/gateways', ['provider' => $provider, 'account_ref' => 'Comercio '.Str::random(6), 'currency' => $source->currency, 'status' => 'activa', 'mode' => 'sandbox', 'credentials' => $credentials], critical())->assertOk()->json('data.id');
    withinTenant(tenantA(), fn () => DB::table('fin_payment_fees')->where('payment_id', $source->id)->update(['gateway_account_id' => $account]));

    return $account;
}

it('Finanzas: un reembolso pendiente se devuelve por la pasarela al cobro con tarjeta y queda hecho con la referencia', function () {
    $source = refundCardPayment();
    $code = refundPending($source, '40.00');
    $row = refundRow($code);

    expect(collect($row['gateway_refund'])->pluck('code'))->toContain($source->code)
        ->and(collect($row['gateway_refund'])->firstWhere('code', $source->code)['refundable'])->toBe('100.00');

    $done = $this->postJson("/api/v1/finance/payments/{$code}/gateway-refund", ['source' => $source->code, 'lock_version' => $row['lock_version']], critical())->assertOk()->json('data');
    $refund = withinTenant(tenantA(), fn () => DB::table('fin_payments')->where('code', $code)->first());

    expect($done['reference'])->toBe('FAKE-REF-'.$source->reference)
        ->and($refund->status)->toBe('confirmado')
        ->and($refund->refund_source_id)->toBe($source->id)
        ->and($refund->gateway_refund_ref)->toBe('FAKE-REF-'.$source->reference)
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Pago', 'entity_id' => $code, 'action' => 'reembolso_por_pasarela'])->exists()))->toBeTrue()
        ->and(refundRow($code)['gateway_refund_ref'])->toBe('FAKE-REF-'.$source->reference);

    expect($this->postJson("/api/v1/finance/payments/{$code}/gateway-refund", ['source' => $source->code], critical()))->toBeApiError(409, 'FIN-REFUND');

    $second = refundPending($source, '70.00');
    expect(collect(refundRow($second)['gateway_refund'])->firstWhere('code', $source->code)['refundable'])->toBe('60.00')
        ->and($this->postJson("/api/v1/finance/payments/{$second}/gateway-refund", ['source' => $source->code], critical()))->toBeApiError(422, 'FIN-REFUND-AMOUNT');
});

it('Finanzas: solo se devuelve contra un cobro con tarjeta de la misma reserva; un cobro manual no es origen', function () {
    $source = refundCardPayment();
    $code = refundPending($source, '10.00');
    $manual = withinTenant(tenantA(), fn () => DB::table('fin_payments')->where('kind', 'cobro')->where('method', '<>', 'tarjeta_e_commerce')->where('reservation_id', '<>', $source->reservation_id)->value('code'));

    actingAsSeed('U07');
    expect($this->postJson("/api/v1/finance/payments/{$code}/gateway-refund", ['source' => $manual], critical()))->toBeApiError(422, 'FIN-REFUND-SOURCE')
        ->and($this->postJson("/api/v1/finance/payments/{$source->code}/gateway-refund", ['source' => $source->code], critical()))->toBeApiError(409, 'FIN-REFUND')
        ->and($this->postJson("/api/v1/finance/payments/{$code}/gateway-refund", [], critical()))->toBeApiError(422);

    actingAsSeed('U03');
    expect($this->postJson("/api/v1/finance/payments/{$code}/gateway-refund", ['source' => $source->code], critical()))->toBeApiError(403);
});

it('Culqi: la devolución llama a /refunds con el cargo y el monto; si Culqi la rechaza el reembolso sigue pendiente y queda auditado', function () {
    $source = refundCardPayment();
    refundConnectedAs($source, 'culqi', ['public_key' => 'pk_test_kipu123', 'secret_key' => 'sk_test_kipu456']);
    $code = refundPending($source, '25.00');

    Http::fake(['api.culqi.com/v2/refunds' => Http::sequence()->push(['merchant_message' => 'El cargo ya fue devuelto.'], 400)->push(['object' => 'refund', 'id' => 'ref_test_77'], 201)]);
    actingAsSeed('U07');

    expect($this->postJson("/api/v1/finance/payments/{$code}/gateway-refund", ['source' => $source->code], critical()))->toBeApiError(409, 'FIN-REFUND-GATEWAY');
    expect(withinTenant(tenantA(), fn () => DB::table('fin_payments')->where('code', $code)->value('status')))->toBe('pendiente')
        ->and(auditExists(['entity' => 'Pago', 'entity_id' => $code, 'action' => 'reembolso_rechazado_pasarela']))->toBeTrue();

    $this->postJson("/api/v1/finance/payments/{$code}/gateway-refund", ['source' => $source->code], critical())->assertOk()->assertJsonPath('data.reference', 'ref_test_77')->assertJsonPath('data.gateway', 'Culqi');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.culqi.com/v2/refunds' && $request['amount'] === 2500 && $request['charge_id'] === $source->reference);
});

it('Niubiz: solo anula la venta completa; una devolución parcial se rechaza sin llamar a Niubiz', function () {
    $source = refundCardPayment();
    refundConnectedAs($source, 'niubiz', ['merchant_id' => '456879852', 'user' => 'integraciones@kipu.pe', 'password' => 'clave-niubiz']);
    $code = refundPending($source, '30.00');
    $option = collect(refundRow($code)['gateway_refund'])->firstWhere('code', $source->code);

    expect($option['full_only'])->toBeTrue()->and($option['gateway'])->toBe('Niubiz');
    expect($this->postJson("/api/v1/finance/payments/{$code}/gateway-refund", ['source' => $source->code], critical()))->toBeApiError(422, 'FIN-REFUND-FULL');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/reverse/'));
});

it('Finanzas: una devolución que ya salió a la tarjeta no se revierte, así el cobro de origen no se devuelve dos veces', function () {
    $source = refundCardPayment();
    $code = refundPending($source, '40.00');
    $this->postJson("/api/v1/finance/payments/{$code}/gateway-refund", ['source' => $source->code], critical())->assertOk();
    $lock = (int) withinTenant(tenantA(), fn () => DB::table('fin_payments')->where('code', $code)->value('lock_version'));

    expect($this->postJson("/api/v1/finance/payments/{$code}/revert", ['reason' => 'Prueba de reversión'], critical($lock)))->toBeApiError(409, 'FIN-REFUND-SENT')
        ->and(withinTenant(tenantA(), fn () => DB::table('fin_payments')->where('code', $code)->value('status')))->toBe('confirmado');
});
