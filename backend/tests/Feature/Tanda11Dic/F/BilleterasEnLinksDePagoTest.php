<?php

use App\Domain\Integrations\Data\PaymentRequest;
use App\Domain\Integrations\Payments\Adapters\IzipayGateway;
use App\Domain\Integrations\Payments\GatewayAccount;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
});

function tfbLink(array $methods): array
{
    actingAsSeed('U01');
    $link = test()->postJson('/api/v1/finance/payment-links', ['receivable_id' => 'CXC-00714', 'amount' => '120.00', 'methods' => $methods], critical())->assertCreated()->json('data');
    withinTenant(tenantA(), function () use ($link): void {
        DB::table('fin_payment_links')->where('code', $link['code'])->update(['currency' => 'PEN']);
        DB::table('fin_receivables')->where('code', 'CXC-00714')->update(['currency' => 'PEN']);
    });

    return [...$link, 'token' => (string) substr((string) $link['url'], strrpos((string) $link['url'], '/') + 1)];
}

function tfbConnect(string $provider, array $credentials): void
{
    Http::fake([
        'api.culqi.com/v2/charges?limit=1' => Http::response(['data' => [], 'paging' => []]),
        'api.mercadopago.com/users/me' => Http::response(['id' => 1, 'nickname' => 'AGENCIA_TEST']),
        'api.micuentaweb.pe/api-payment/V4/Charge/SDKTest' => Http::response(['status' => 'SUCCESS', 'answer' => ['value' => 'kipucontrol']]),
    ]);
    actingAsSeed('U01');
    test()->postJson('/api/v1/finance/gateways', ['provider' => $provider, 'account_ref' => 'Comercio '.$provider.' '.Str::random(6), 'currency' => 'PEN', 'status' => 'activa', 'mode' => 'sandbox', 'credentials' => $credentials], critical())->assertOk();
}

it('con la pasarela de la agencia, Yape se cobra con el celular y el código de aprobación y el link queda pagado', function () {
    $link = tfbLink(['card', 'yape', 'plin']);

    $view = $this->getJson("/api/v1/public/pay/{$link['token']}", siteOf())->assertOk()->json('data.methods');
    $flows = collect($view)->pluck('flow', 'key');
    expect($flows->all())->toBe(['card' => 'tarjeta', 'yape' => 'codigo', 'plin' => 'externo'])
        ->and(collect($view)->firstWhere('key', 'yape')['hint'])->toContain('Código de aprobación');

    expect($this->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'yape'], siteOf(extra: critical())))->toBeApiError(422, 'VALIDATION_ERROR');
    expect($this->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'yape', 'phone' => '987654321', 'otp' => '000000'], siteOf(extra: critical())))->toBeApiError(422, 'PAYMENT_DECLINED');

    $paid = $this->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'yape', 'phone' => '987654321', 'otp' => '123456'], siteOf(extra: critical()))->assertOk()->json('data');
    $payment = rowOf('fin_payments', $paid['payment']);

    expect($paid['result'])->toBe('aprobado')
        ->and($payment->method)->toBe('yape')
        ->and($payment->reference)->toStartWith('SBX-YAPE-')
        ->and(rowOf('fin_payment_links', $link['code'])->status)->toBe('pagado');
});

it('Plin sigue el flujo de la pasarela cuando ninguna lo cobra directo', function () {
    $link = tfbLink(['plin']);

    $pending = $this->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'plin'], siteOf(extra: critical()))->assertOk()->json('data');

    expect($pending['result'])->toBe('pendiente')->and(rowOf('fin_payment_links', $link['code'])->status)->toBe('activo');
});

it('Culqi: crea el token de Yape con la llave pública y cobra el cargo con la llave secreta', function () {
    tfbConnect('culqi', ['public_key' => 'pk_test_kipu123', 'secret_key' => 'sk_test_kipu456']);
    $link = tfbLink(['yape']);
    Http::fake([
        'secure.culqi.com/v2/tokens/yape' => Http::response(['object' => 'token', 'id' => 'ype_test_7Hd2kL0'], 201),
        'api.culqi.com/v2/charges' => Http::response(['object' => 'charge', 'id' => 'chr_test_yape01', 'source' => [], 'outcome' => ['type' => 'venta_exitosa']], 201),
    ]);

    $paid = $this->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'yape', 'phone' => '900000001', 'otp' => '946627'], siteOf(extra: critical()))->assertOk()->json('data');

    expect($paid['result'])->toBe('aprobado')->and(rowOf('fin_payments', $paid['payment'])->reference)->toBe('chr_test_yape01');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://secure.culqi.com/v2/tokens/yape' && $request->hasHeader('Authorization', 'Bearer pk_test_kipu123') && $request['number_phone'] === '900000001' && $request['otp'] === '946627' && $request['amount'] === '12000');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.culqi.com/v2/charges' && $request->hasHeader('Authorization', 'Bearer sk_test_kipu456') && $request['source_id'] === 'ype_test_7Hd2kL0' && $request['currency_code'] === 'PEN');
});

it('Mercado Pago: tokeniza Yape con la clave pública y crea el pago con payment_method_id yape', function () {
    tfbConnect('mercadopago', ['public_key' => 'TEST-pub-kipu', 'access_token' => 'TEST-token-kipu', 'webhook_secret' => 'mp-secreto-kipu']);
    $link = tfbLink(['yape']);
    Http::fake([
        'api.mercadopago.com/platforms/pci/yape/v1/payment*' => Http::response(['id' => 'ff8080814c11e237014c1ff593b57b4d', 'live_mode' => false]),
        'api.mercadopago.com/v1/payments' => Http::response(['id' => 1319421823, 'status' => 'approved', 'status_detail' => 'accredited']),
    ]);

    $paid = $this->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'yape', 'phone' => '911111111', 'otp' => '123456'], siteOf(extra: critical()))->assertOk()->json('data');

    expect($paid['result'])->toBe('aprobado')->and(rowOf('fin_payments', $paid['payment'])->reference)->toBe('1319421823');
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.mercadopago.com/platforms/pci/yape/v1/payment?public_key=TEST-pub-kipu') && $request['phoneNumber'] === '911111111' && $request['otp'] === '123456' && Str::isUuid((string) $request['requestId']));
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.mercadopago.com/v1/payments' && $request['payment_method_id'] === 'yape' && $request['token'] === 'ff8080814c11e237014c1ff593b57b4d' && $request['installments'] === 1 && $request->hasHeader('X-Idempotency-Key'));
});

it('Mercado Pago: un Yape rechazado no paga el link y explica el motivo', function () {
    tfbConnect('mercadopago', ['public_key' => 'TEST-pub-kipu', 'access_token' => 'TEST-token-kipu', 'webhook_secret' => 'mp-secreto-kipu']);
    $link = tfbLink(['yape']);
    Http::fake([
        'api.mercadopago.com/platforms/pci/yape/v1/payment*' => Http::response(['id' => 'ff8080814c11e237014c1ff593b57b4d']),
        'api.mercadopago.com/v1/payments' => Http::response(['id' => 1319421824, 'status' => 'rejected', 'status_detail' => 'cc_rejected_insufficient_amount']),
    ]);

    $error = $this->postJson("/api/v1/public/pay/{$link['token']}/checkout", ['method' => 'yape', 'phone' => '911111111', 'otp' => '123456'], siteOf(extra: critical()));

    expect($error)->toBeApiError(422, 'PAYMENT_DECLINED');
    expect($error->json('message'))->toContain('saldo')
        ->and(rowOf('fin_payment_links', $link['code'])->status)->toBe('activo');
});

it('Izipay: PagoEfectivo queda detrás del adaptador y el link sigue con el flujo de la pasarela', function () {
    tfbConnect('izipay', ['shop_id' => '12345678', 'password' => 'testpassword_kipu', 'public_key' => '12345678:testpublickey_kipu', 'hmac_key' => 'hmac-kipu']);
    $link = tfbLink(['card', 'pagoefectivo']);

    $view = $this->getJson("/api/v1/public/pay/{$link['token']}", siteOf())->assertOk()->json('data.methods');
    $result = (new IzipayGateway(new GatewayAccount('id', 'tenant', 'izipay', 'sandbox', 'PEN', [], null)))->payWallet('pagoefectivo', new PaymentRequest('LPG-1', '10.00', 'PEN', 'pagoefectivo', 'a@b.pe'), '987654321', '123456');

    expect(collect($view)->firstWhere('key', 'pagoefectivo')['flow'])->toBe('externo')
        ->and($result->ok)->toBeFalse()
        ->and($result->message)->toContain('PagoEfectivo');
});
