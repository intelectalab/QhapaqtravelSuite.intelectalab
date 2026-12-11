<?php

use App\Domain\Integrations\Fake\FakePaymentGateway;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
});

function pfWebhook(array $data): TestResponse
{
    $raw = json_encode(['id' => 'evt_'.uniqid(), 'type' => 'payment.approved', 'data' => ['tenant_id' => (string) tenantA()->getKey(), ...$data]]);

    return test()->call('POST', '/api/v1/webhooks/payments/sandbox', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_GATEWAY_SIGNATURE' => FakePaymentGateway::sign($raw)], $raw);
}

function pfStatement(object $test, string $account, string $amount): string
{
    $file = UploadedFile::fake()->createWithContent('extracto.csv', "30/09/2026;ABONO CLIENTE;{$amount}\n");

    return (string) $test->withHeaders([...critical(), 'Accept' => 'application/json'])->post('/api/v1/finance/bank-statements', ['bank_account' => $account, 'file' => $file])->assertStatus(202)->json('data.codes.0');
}

it('conciliación: los candidatos de una línea son solo de la moneda y la cuenta del extracto', function () {
    lockTreasury();
    actingAsSeed('U07');
    $usd = withinTenant(tenantA(), fn () => DB::table('fin_payments')->where('kind', 'cobro')->where('currency', 'USD')->whereNotIn('status', ['revertido', 'rechazado'])->first(['id', 'code', 'amount']));

    $penLine = pfStatement($this, 'CTA-01', (string) $usd->amount);
    $penCandidates = collect($this->getJson("/api/v1/finance/bank-lines/{$penLine}/candidates")->assertOk()->json('data'));
    expect($penCandidates->pluck('currency')->unique()->values()->all())->toBeIn([['PEN'], []])
        ->and($penCandidates->pluck('code'))->not->toContain($usd->code);

    $moved = withinTenant(tenantA(), fn () => DB::table('fin_treasury_movements as m')->join('fin_treasury_accounts as a', 'a.id', '=', 'm.account_id')->join('fin_payments as p', 'p.id', '=', 'm.source_id')
        ->where('m.source_type', 'payment')->where('a.currency', 'USD')->where('a.kind', 'bank')->where('p.kind', 'cobro')->whereNotIn('p.status', ['revertido', 'rechazado'])->first(['p.code', 'p.amount', 'a.code as account']));
    $usdLine = pfStatement($this, $moved?->account ?? 'CTA-02', (string) ($moved->amount ?? $usd->amount));
    $usdCandidates = collect($this->getJson("/api/v1/finance/bank-lines/{$usdLine}/candidates")->assertOk()->json('data'));
    expect($usdCandidates)->not->toBeEmpty()
        ->and($usdCandidates->pluck('currency')->unique()->values()->all())->toBe(['USD']);

    if ($moved !== null) {
        $other = $moved->account === 'CTA-02' ? 'CTA-04' : 'CTA-02';
        $elsewhere = pfStatement($this, $other, (string) $moved->amount);
        expect(collect($this->getJson("/api/v1/finance/bank-lines/{$elsewhere}/candidates")->assertOk()->json('data'))->pluck('code'))->not->toContain($moved->code);
    }
});

it('cobrado por facturar: una nota de crédito no deja el pendiente por encima de lo cobrado', function () {
    actingAsSeed('U07');
    [$receivable, $credit] = withinTenant(tenantA(), function () {
        $receivable = DB::table('fin_receivables')->whereNull('deleted_at')->where('status', '<>', 'cancelada')->where('paid_amount', '>', 0)->whereNotIn('id', DB::table('fin_invoices')->whereNotNull('receivable_id')->select('receivable_id'))->orderBy('code')->first();
        $template = (array) DB::table('fin_invoices')->where('doc_type', '07')->first();
        $correlative = random_int(90000000, 99999999);
        $number = $template['series'].'-'.$correlative;
        DB::table('fin_invoices')->insert([...$template, 'id' => (string) Str::uuid7(), 'number' => $number, 'correlative' => $correlative, 'receivable_id' => $receivable->id, 'reservation_id' => $receivable->reservation_id, 'status' => 'aceptado', 'currency' => $receivable->currency, 'fx_rate' => $receivable->currency === 'USD' ? '3.750000' : null, 'total_amount' => bcadd((string) $receivable->paid_amount, '100', 2)]);

        return [$receivable, $number];
    });

    $pending = collect($this->getJson('/api/v1/finance/invoices/summary')->assertOk()->json('data.pending'))->firstWhere('code', $receivable->code);

    expect($credit)->not->toBeEmpty()
        ->and($pending)->not->toBeNull()
        ->and($pending['pending'])->toBe(number_format((float) $receivable->paid_amount, 2, '.', ''));
});

it('cuota pagada con la ventana cerrada: el webhook la aplica una sola vez por transacción', function () {
    actingAsSeed('U14');
    $code = (string) withinTenant(tenantA(), fn () => DB::table('booking_reservations')->where('client_id', DB::table('iam_users')->where('code', 'U14')->value('client_id'))->where('travel_from', '>', BUSINESS_TODAY)->whereNotIn('status', ['cancelada', 'borrador'])->orderBy('travel_from')->value('code'));
    $open = collect($this->getJson("/api/v1/portal/client/reservations/{$code}/web-summary")->assertOk()->json('data.receivables'))->firstWhere('can_pay', true);
    $session = $this->postJson("/api/v1/portal/client/receivables/{$open['code']}/payment-session", [], critical())->assertCreated()->json('data');
    $txn = 'SBX-CERRADA-'.Str::upper(Str::random(6));

    pfWebhook(['reference' => $open['code'], 'scope' => 'receivable', 'txn_id' => $txn])->assertOk()->assertJsonPath('data.result', 'aprobado');
    pfWebhook(['reference' => $open['code'], 'scope' => 'receivable', 'txn_id' => $txn])->assertOk()->assertJsonPath('data.duplicate', true);

    $payments = withinTenant(tenantA(), fn () => DB::table('fin_payments')->where('reference', $txn)->get(['id', 'status', 'amount']));
    expect($payments)->toHaveCount(1)
        ->and($payments[0]->status)->toBe('aplicado')
        ->and((string) $payments[0]->amount)->toBe((string) $session['amount'])
        ->and(withinTenant(tenantA(), fn () => DB::table('fin_payment_applications')->where('payment_id', $payments[0]->id)->exists()))->toBeTrue()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Cuenta por cobrar', 'entity_id' => $open['code'], 'action' => 'pago_en_linea'])->exists()))->toBeTrue();

    pfWebhook(['reference' => 'CXC-99999', 'scope' => 'receivable', 'txn_id' => 'SBX-SIN-CUOTA'])->assertOk()->assertJsonPath('data.result', 'sin_efecto');
});

it('vale pagado con la ventana cerrada: el webhook emite el vale con los datos de la sesión y no lo duplica', function () {
    $session = $this->postJson('/api/v1/public/gift-cards/payment-session', ['amount' => '120.00', 'currency' => 'PEN', 'buyer_email' => 'lucia@example.com', 'buyer_name' => 'Lucía Paz', 'recipient_name' => 'Rosa Quispe', 'recipient_email' => 'rosa@example.com', 'message' => 'Feliz viaje'], siteOf(extra: critical()))->assertCreated()->json('data');
    $subject = (string) json_decode((string) base64_decode(strtr(explode('.', (string) $session['session_id'])[0], '-_', '+/')), true)['subject'];
    $txn = 'SBX-VALE-'.Str::upper(Str::random(6));

    $first = pfWebhook(['reference' => $subject, 'scope' => 'gift_card', 'txn_id' => $txn, 'masked' => '•••• 1111'])->assertOk()->json('data');
    pfWebhook(['reference' => $subject, 'scope' => 'gift_card', 'txn_id' => $txn])->assertOk()->assertJsonPath('data.duplicate', true)->assertJsonPath('data.code', $first['code']);

    $card = rowOf('fin_gift_cards', $first['code']);
    expect($first['result'])->toBe('aprobado')
        ->and($card->recipient_name)->toBe('Rosa Quispe')
        ->and($card->recipient_email)->toBe('rosa@example.com')
        ->and((string) $card->initial_amount)->toBe('120.00')
        ->and($card->status)->toBe('activa')
        ->and(withinTenant(tenantA(), fn () => DB::table('fin_gift_card_movements')->where('note', 'like', '%'.$txn)->count()))->toBe(1);
});

it('pasarelas: solo una cuenta conectada activa por moneda, con el motivo en el 422', function () {
    Http::fake([
        'api.culqi.com/v2/charges?limit=1' => Http::response(['data' => [], 'paging' => []]),
        'api.mercadopago.com/users/me' => Http::response(['id' => 1, 'nickname' => 'AGENCIA_TEST']),
    ]);
    actingAsSeed('U01');
    $connect = fn (string $provider, string $currency, string $status, array $credentials) => $this->postJson('/api/v1/finance/gateways', ['provider' => $provider, 'account_ref' => 'Comercio '.Str::random(6), 'currency' => $currency, 'status' => $status, 'mode' => 'sandbox', 'credentials' => $credentials], critical());
    $culqi = ['public_key' => 'pk_test_kipu123', 'secret_key' => 'sk_test_kipu456'];
    $mp = ['public_key' => 'TEST-pub-kipu', 'access_token' => 'TEST-token-kipu', 'webhook_secret' => 'mp-secreto-kipu'];

    $connect('culqi', 'PEN', 'activa', $culqi)->assertOk();
    expect($connect('mercadopago', 'PEN', 'activa', $mp))->toBeApiError(422, 'VT-GATEWAY-ACTIVE');

    $paused = (string) $connect('mercadopago', 'PEN', 'pendiente', $mp)->assertOk()->json('data.id');
    expect($this->patchJson("/api/v1/finance/gateways/{$paused}", ['status' => 'activa'], critical()))->toBeApiError(422, 'VT-GATEWAY-ACTIVE');
    $connect('mercadopago', 'USD', 'activa', $mp)->assertOk();
});
