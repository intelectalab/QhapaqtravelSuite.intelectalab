<?php

use App\Domain\Integrations\Payments\Adapters\IzipayGateway;
use App\Domain\Integrations\Payments\Adapters\MercadoPagoGateway;
use App\Domain\Integrations\Payments\Adapters\NiubizGateway;
use App\Domain\Integrations\Payments\GatewayAccount;
use App\Domain\Platform\Support\IntegrationSecrets;
use App\Domain\Platform\Support\SubscriptionGateway;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    lockPlatformBilling();
    $this->withoutMiddleware(ThrottleRequests::class);
    Http::preventStrayRequests();
});

const SG_CULQI = ['public_key' => 'pk_test_kipuplat', 'secret_key' => 'sk_test_kipuplat'];

function sgDb(): ConnectionInterface
{
    return DB::connection('pgsql_platform');
}

function sgCulqiOn(): void
{
    app(SubscriptionGateway::class)->store(['provider' => 'culqi', 'mode' => 'sandbox', 'enabled' => true, 'secrets' => IntegrationSecrets::seal(SG_CULQI)], null);
}

function sgInvoiceInDunning(): string
{
    $id = (string) sgDb()->table('platform_invoices')->where('tenant_id', tenantA()->getKey())->orderByDesc('number')->value('id');
    sgDb()->table('platform_invoices')->where('id', $id)->update(['status' => 'failed', 'paid_at' => null, 'payment_ref' => null, 'dunning_failed_at' => '2026-09-28', 'dunning_retries_done' => 0, 'dunning_next_retry_at' => '2026-09-30 15:00:00+00']);
    sgDb()->table('payment_attempts')->where('invoice_id', $id)->delete();

    return $id;
}

function sgCulqiCard(): void
{
    sgDb()->table('payment_methods')->where('tenant_id', tenantA()->getKey())->update(['is_default' => false, 'status' => 'removed']);
    sgDb()->table('payment_methods')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => tenantA()->getKey(), 'gateway_token' => 'crd_test_guardada1', 'gateway_provider' => 'culqi', 'brand' => 'Visa', 'last4' => '1111', 'exp_month' => 9, 'exp_year' => 2030, 'holder' => 'AGENCIA ANDES', 'is_default' => true, 'status' => 'active', 'created_at' => now()]);
}

it('consola: elige Culqi, guarda las llaves cifradas, prueba la conexión y enciende el cobro; Niubiz no se puede encender', function () {
    actingAsPlatform();
    $initial = $this->getJson('/api/v1/platform/settings/subscription-gateway')->assertOk()->json('data');

    expect(collect($initial['providers'])->pluck('recurring', 'value')->all())->toBe(['izipay' => true, 'culqi' => true, 'niubiz' => false, 'mercadopago' => true]);

    expect($this->putJson('/api/v1/platform/settings/subscription-gateway', ['provider' => 'niubiz', 'mode' => 'sandbox', 'enabled' => true, 'credentials' => ['merchant_id' => '456879852', 'user' => 'api@kipu.pe', 'password' => 'x']], critical()))->toBeApiError(422, 'CFG-GATEWAY-RECURRING')
        ->and($this->putJson('/api/v1/platform/settings/subscription-gateway', ['provider' => 'culqi', 'mode' => 'sandbox', 'enabled' => true, 'credentials' => ['public_key' => 'pk_live_1', 'secret_key' => 'sk_live_1']], critical()))->toBeApiError(422, 'VT-GATEWAY-MODE');

    Http::fake(['api.culqi.com/v2/charges?limit=1' => Http::response(['data' => []])]);
    $saved = $this->putJson('/api/v1/platform/settings/subscription-gateway', ['provider' => 'culqi', 'mode' => 'sandbox', 'enabled' => true, 'credentials' => SG_CULQI], critical())->assertOk()->json('data');

    expect($saved['status'])->toBe('encendido')
        ->and($saved['check_status'])->toBe('ok')
        ->and(json_encode($saved))->not->toContain('sk_test_kipuplat')
        ->and(collect($saved['credentials'])->every(fn (array $field) => $field['set']))->toBeTrue()
        ->and((string) sgDb()->table('platform_settings')->where('key', 'subscription_gateway')->value('value'))->not->toContain('sk_test_kipuplat')
        ->and(sgDb()->table('audit_events')->whereNull('tenant_id')->where(['entity' => 'Cobro de suscripciones', 'action' => 'configurar'])->exists())->toBeTrue();

    $this->postJson('/api/v1/platform/settings/subscription-gateway/test', [], critical())->assertOk()->assertJsonPath('data.check_status', 'ok');
});

it('consola: si la prueba de conexión falla al encender, guarda las llaves pero deja el cobro apagado', function () {
    actingAsPlatform();
    Http::fake(['api.culqi.com/v2/charges?limit=1' => Http::response(['object' => 'error'], 401)]);

    expect($this->putJson('/api/v1/platform/settings/subscription-gateway', ['provider' => 'culqi', 'mode' => 'sandbox', 'enabled' => true, 'credentials' => SG_CULQI], critical()))->toBeApiError(422, 'CFG-GATEWAY-TEST');
    expect($this->getJson('/api/v1/platform/settings/subscription-gateway')->json('data'))->toMatchArray(['status' => 'apagado', 'check_status' => 'error']);
});

it('agencia: con Culqi encendido registra la tarjeta en Culqi (cliente y tarjeta) y la factura se cobra con esa tarjeta', function () {
    sgCulqiOn();
    actingAsSeed('U01');
    $setup = $this->postJson('/api/v1/billing/payment-methods/setup-intent')->assertOk()->json('data');

    expect($setup['gateway'])->toBe('culqi')
        ->and($setup['card_session']['embed']['provider'])->toBe('culqi')
        ->and($setup['card_session']['embed']['public_key'])->toBe('pk_test_kipuplat')
        ->and($this->getJson('/api/v1/billing/subscription')->json('data.card_gateway'))->toMatchArray(['provider' => 'culqi', 'embedded' => true]);

    Http::fake([
        'api.culqi.com/v2/customers?*' => Http::response(['data' => []]),
        'api.culqi.com/v2/customers' => Http::response(['object' => 'customer', 'id' => 'cus_test_andes'], 201),
        'api.culqi.com/v2/cards' => Http::response(['object' => 'card', 'id' => 'crd_test_andes9', 'source' => ['last_four' => '4242', 'iin' => ['card_brand' => 'Mastercard']]], 201),
    ]);
    $this->putJson('/api/v1/billing/payment-methods/default', ['session' => $setup['session'], 'token' => 'tkn_test_nueva1', 'holder' => 'Mariela Quispe'], critical())->assertOk()->assertJsonPath('data.method', 'Mastercard •••• 4242');
    $method = sgDb()->table('payment_methods')->where('tenant_id', tenantA()->getKey())->where('is_default', true)->first();

    expect($method->gateway_token)->toBe('crd_test_andes9')->and($method->gateway_provider)->toBe('culqi');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.culqi.com/v2/cards' && $request['customer_id'] === 'cus_test_andes' && $request['token_id'] === 'tkn_test_nueva1');

    $id = sgInvoiceInDunning();
    Http::fake(['api.culqi.com/v2/charges' => Http::response(['object' => 'charge', 'id' => 'chr_test_suscripcion', 'source' => ['card_number' => '545454******4242']], 201)]);
    actingAsPlatform();
    $this->postJson("/api/v1/platform/invoices/{$id}/retry", [], critical())->assertOk()->assertJsonPath('data.result', 'succeeded');

    $invoice = sgDb()->table('platform_invoices')->where('id', $id)->first();
    expect($invoice->status)->toBe('paid')->and($invoice->payment_ref)->toBe('chr_test_suscripcion');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.culqi.com/v2/charges' && $request['source_id'] === 'crd_test_andes9' && $request['amount'] === (int) round((float) $invoice->total * 100));
});

it('cobro: un rechazo de Culqi deja la factura en cobranza; una tarjeta de otra pasarela no se cobra', function () {
    sgCulqiOn();
    sgCulqiCard();
    $id = sgInvoiceInDunning();
    Http::fake(['api.culqi.com/v2/charges' => Http::response(['object' => 'error', 'decline_code' => 'insufficient_funds'], 402)]);
    actingAsPlatform();

    $declined = $this->postJson("/api/v1/platform/invoices/{$id}/retry", [], critical())->assertOk()->json('data');
    expect($declined['result'])->toBe('declined')->and($declined['message'])->toContain('Fondos insuficientes')
        ->and(sgDb()->table('platform_invoices')->where('id', $id)->value('status'))->toBe('failed');

    sgDb()->table('payment_methods')->where('tenant_id', tenantA()->getKey())->where('is_default', true)->update(['gateway_provider' => 'izipay']);
    $this->postJson("/api/v1/platform/invoices/{$id}/retry", [], critical())->assertOk()->assertJsonPath('data.result', 'declined');
    expect(sgDb()->table('payment_attempts')->where('invoice_id', $id)->orderByDesc('attempt_no')->value('gateway_code'))->toBe('other_gateway');
});

it('en producción con el cobro apagado no se simula: la factura no se cobra y la agencia no puede registrar tarjeta', function () {
    config(['integrations.require_real' => true]);
    $id = sgInvoiceInDunning();
    actingAsPlatform();

    $this->postJson("/api/v1/platform/invoices/{$id}/retry", [], critical())->assertOk()->assertJsonPath('data.result', 'declined');
    expect(sgDb()->table('payment_attempts')->where('invoice_id', $id)->orderByDesc('attempt_no')->value('gateway_code'))->toBe('gateway_off');

    actingAsSeed('U01');
    expect($this->postJson('/api/v1/billing/payment-methods/setup-intent'))->toBeApiError(409, 'BILLING_GATEWAY_OFF');
});

it('conectores: Mercado Pago guarda la tarjeta en el cliente y cobra con un token de servidor; Izipay cobra el token en silencio; Niubiz se niega', function () {
    $mp = new MercadoPagoGateway(new GatewayAccount('plataforma', '', 'mercadopago', 'sandbox', 'PEN', ['public_key' => 'TEST-pub', 'access_token' => 'TEST-token', 'webhook_secret' => 's']));
    Http::fake([
        'api.mercadopago.com/v1/customers/search*' => Http::response(['results' => []]),
        'api.mercadopago.com/v1/customers' => Http::response(['id' => '123-cust'], 201),
        'api.mercadopago.com/v1/customers/123-cust/cards' => Http::response(['id' => '9988', 'last_four_digits' => '0604', 'expiration_month' => 11, 'expiration_year' => 2030, 'payment_method' => ['id' => 'visa', 'name' => 'Visa']], 201),
        'api.mercadopago.com/v1/card_tokens' => Http::response(['id' => 'tok-servidor-1'], 201),
        'api.mercadopago.com/v1/payments' => Http::response(['id' => 555, 'status' => 'approved', 'card' => ['last_four_digits' => '0604']], 201),
        'api.micuentaweb.pe/api-payment/V4/Charge/CreatePayment' => Http::response(['status' => 'SUCCESS', 'answer' => ['orderStatus' => 'PAID', 'transactions' => [['uuid' => 'izi-uuid-1']]]]),
    ]);

    $saved = $mp->saveCard(json_encode(['token' => 'brick-token', 'payment_method_id' => 'visa']), 'admin@andes.pe', ['name' => 'Mariela']);
    expect($saved->ok)->toBeTrue()->and($saved->externalId)->toBe('123-cust:9988:visa')->and($saved->payload)->toMatchArray(['brand' => 'Visa', 'last4' => '0604', 'exp_month' => 11, 'exp_year' => 2030]);

    $charged = $mp->chargeSaved('123-cust:9988:visa', '236.00', 'PEN', 'admin@andes.pe', 'F001-00000099', 'KipuControl');
    expect($charged->ok)->toBeTrue()->and($charged->externalId)->toBe('555');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.mercadopago.com/v1/payments' && $request['token'] === 'tok-servidor-1' && $request['payer'] === ['type' => 'customer', 'id' => '123-cust']);

    $izipay = new IzipayGateway(new GatewayAccount('plataforma', '', 'izipay', 'sandbox', 'PEN', ['shop_id' => '1', 'password' => 'p', 'public_key' => '1:testpublickey_x', 'hmac_key' => 'h']));
    expect($izipay->chargeSaved('a1b2c3d4e5f6a7b8c9d0', '236.00', 'PEN', 'admin@andes.pe', 'F001-00000099', 'KipuControl')->externalId)->toBe('izi-uuid-1');
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/Charge/CreatePayment') && $request['formAction'] === 'SILENT' && $request['paymentMethodToken'] === 'a1b2c3d4e5f6a7b8c9d0' && $request['amount'] === 23600);

    $niubiz = new NiubizGateway(new GatewayAccount('plataforma', '', 'niubiz', 'sandbox', 'PEN', ['merchant_id' => '1', 'user' => 'u', 'password' => 'p']));
    expect($niubiz->chargeSaved('x', '1.00', 'PEN', 'a@b.pe', 'F', 'K')->message)->toBe(NiubizGateway::RECURRING_MISSING);
});
