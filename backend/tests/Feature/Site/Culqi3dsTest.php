<?php

use App\Domain\Integrations\Payments\Adapters\CulqiGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
    Http::preventStrayRequests();
});

const C3DS_AUTH = ['eci' => '05', 'xid' => 'Y2FyZGluYWxjb21tZXJjZWF1dGg=', 'cavv' => 'AAABAWFlmQAAAABjRWWZEEFgFz+=', 'protocolVersion' => '2.1.0', 'directoryServerTransactionId' => 'f9e8b3c4-1a2b-4c5d-9e8f-0a1b2c3d4e5f'];

function c3dsLink(): array
{
    Http::fake(['api.culqi.com/v2/charges?limit=1' => Http::response(['data' => []])]);
    actingAsSeed('U01');
    test()->postJson('/api/v1/finance/gateways', ['provider' => 'culqi', 'account_ref' => 'Comercio Culqi '.Str::random(6), 'currency' => 'USD', 'status' => 'activa', 'mode' => 'sandbox', 'credentials' => ['public_key' => 'pk_test_kipu123', 'secret_key' => 'sk_test_kipu456']], critical())->assertOk();

    actingAsSeed('U07');
    $link = test()->postJson('/api/v1/finance/payment-links', ['receivable_id' => 'CXC-00714', 'amount' => '100.00', 'methods' => ['card']], critical())->assertCreated()->json('data');
    $token = (string) substr((string) $link['url'], strrpos((string) $link['url'], '/') + 1);
    $session = test()->postJson("/api/v1/public/pay/{$token}/payment-session", ['email' => 'cliente.3ds@viajes.pe'], siteOf(extra: critical()))->assertCreated()->json('data');

    return [$link, $token, $session];
}

function c3dsPay(string $token, string $card, string $session): TestResponse
{
    return test()->postJson("/api/v1/public/pay/{$token}/checkout", ['method' => 'card', 'card_token' => $card, 'session_id' => $session, 'email' => 'cliente.3ds@viajes.pe'], siteOf(extra: critical()));
}

it('Culqi 3-D Secure: la sesión trae el script 3DS y el correo, el cargo en revisión pide verificar y el reenvío con authentication_3DS aprueba', function () {
    [$link, $token, $session] = c3dsLink();

    expect($session['embed']['three_ds_script'])->toBe('https://3ds.culqi.com')
        ->and($session['embed']['email'])->toBe('cliente.3ds@viajes.pe');

    Http::fake(['api.culqi.com/v2/charges' => Http::sequence()
        ->push(['action_code' => 'REVIEW', 'user_message' => 'Se requiere autenticación'], 200)
        ->push(['object' => 'charge', 'id' => 'chr_test_3ds1', 'source' => ['card_number' => '411111******1111']], 201)]);

    $required = c3dsPay($token, 'tkn_test_abc123', $session['session_id']);
    expect($required)->toBeApiError(409, 'PAYMENT_3DS_REQUIRED')
        ->and($required->json('details.three_ds'))->toBe('requerido')
        ->and(rowOf('fin_payment_links', $link['code'])->status)->toBe('activo');

    $card = json_encode(['source' => 'tkn_test_abc123', 'authentication_3DS' => C3DS_AUTH, 'device' => 'dev-fingerprint-123']);
    $paid = c3dsPay($token, $card, $session['session_id'])->assertOk()->json('data');

    expect($paid['result'])->toBe('aprobado')
        ->and(withinTenant(tenantA(), fn () => DB::table('fin_payments')->where('code', $paid['payment'])->value('reference')))->toBe('chr_test_3ds1');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.culqi.com/v2/charges' && $request['source_id'] === 'tkn_test_abc123' && ($request->data()['authentication_3DS'] ?? null) === C3DS_AUTH && ($request->data()['antifraud_details'] ?? null) === ['device_finger_print_id' => 'dev-fingerprint-123']);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.culqi.com/v2/charges' && ! isset($request['authentication_3DS']));

    expect(c3dsPay($token, $card, $session['session_id']))->toBeApiError(409);
});

it('Culqi 3-D Secure: si el banco vuelve a pedir verificación después de autenticar, el cobro se rechaza con un mensaje claro', function () {
    [, $token, $session] = c3dsLink();
    Http::fake(['api.culqi.com/v2/charges' => Http::response(['action_code' => 'REVIEW'], 200)]);

    $card = json_encode(['source' => 'tkn_test_abc123', 'authentication_3DS' => C3DS_AUTH]);
    $declined = c3dsPay($token, $card, $session['session_id']);

    expect($declined)->toBeApiError(422, 'PAYMENT_DECLINED')
        ->and($declined->json('message'))->toContain('no pudo verificar');
});

it('Culqi 3-D Secure: el token compuesto solo acepta los campos de la autenticación y un token de Culqi válido', function () {
    [$token, $auth, $device] = CulqiGateway::source(json_encode(['source' => 'tkn_live_XYZ9', 'authentication_3DS' => [...C3DS_AUTH, 'extra' => 'x', 'cavv' => ''], 'device' => 'mal formado!']));
    expect($token)->toBe('tkn_live_XYZ9')
        ->and(array_keys($auth))->toBe(['eci', 'xid', 'protocolVersion', 'directoryServerTransactionId'])
        ->and($device)->toBeNull();

    expect(CulqiGateway::source(json_encode(['source' => 'otro_token']))[0])->toBeNull()
        ->and(CulqiGateway::source('tkn_test_simple'))->toBe(['tkn_test_simple', null, null])
        ->and(CulqiGateway::source('{no es json')[0])->toBeNull();
});
