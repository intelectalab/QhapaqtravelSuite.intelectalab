<?php

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
    lockPlatformBilling();
});

function a1Cart(): string
{
    $slug = (string) withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('code', 'CUS-PKG-5D4N')->value('slug'));

    foreach (['2026-10', '2026-11', '2026-12'] as $month) {
        foreach (test()->getJson("/api/v1/public/products/{$slug}/calendar?mes={$month}&viajeros=2", siteOf())->assertOk()->json('data.days') as $day) {
            if ($day['sellable'] && $day['date'] >= '2026-10-25') {
                return (string) test()->postJson('/api/v1/public/carts/current/items', ['product' => $slug, 'date' => $day['date'], 'adults' => 2, 'children' => 0], siteOf(extra: critical()))->assertCreated()->json('data.token');
            }
        }
    }

    throw new RuntimeException('Sin fecha vendible');
}

function a1Validate(string $token, array $body, string $locale = 'es'): TestResponse
{
    return test()->withCredentials()->withUnencryptedCookie('ah_cart', $token)->postJson('/api/v1/public/checkout/validate', $body, siteOf(extra: [...critical(), 'X-Site-Locale' => $locale]));
}

function a1TurnOffPlin(): void
{
    withinTenant(tenantA(), function () {
        DB::table('fin_payment_methods')->where('code', 'like', 'plin%')->update(['active' => false]);
        DB::table('fin_gateway_accounts')->where('provider', 'plin')->update(['status' => 'pendiente']);
    });
}

function a1PayLink(array $methods): string
{
    actingAsSeed('U07');
    $link = test()->postJson('/api/v1/finance/payment-links', ['receivable_id' => 'CXC-00714', 'amount' => '100.00', 'methods' => $methods, 'installments_max' => 3], critical())->assertCreated()->json('data');

    return (string) substr((string) $link['url'], strrpos((string) $link['url'], '/') + 1);
}

it('el checkout solo ofrece y acepta los medios que la agencia tiene activos', function () {
    $token = a1Cart();

    expect(array_column(a1Validate($token, [])->assertOk()->json('data.terms.methods'), 'value'))->toBe(['tarjeta', 'transferencia', 'yape', 'plin']);

    a1TurnOffPlin();

    expect(array_column(a1Validate($token, [])->assertOk()->json('data.terms.methods'), 'value'))->toBe(['tarjeta', 'transferencia', 'yape']);
    a1Validate($token, ['step' => 'pago', 'pay_mode' => 'total', 'method' => 'plin', 'operation_ref' => '00451234', 'terms' => true, 'privacy' => true])
        ->assertStatus(422)->assertJsonValidationErrors(['method']);
});

it('ocultar un medio en el pie no lo quita del checkout: el pie es solo vitrina', function () {
    actingAsSeed('U01');
    $data = $this->getJson('/api/v1/admin/site-design')->assertOk()->json('data');
    $design = $data['draft'];
    $design['footer']['payments'] = ['mode' => 'manual', 'methods' => ['tarjeta']];
    $this->putJson('/api/v1/admin/site-design/draft', ['design' => $design, 'lock_version' => $data['lock_version']])->assertOk();
    $this->postJson('/api/v1/admin/site-design/publish')->assertOk();

    expect($this->getJson('/api/v1/public/site', siteOf())->json('data.agency.payment_methods'))->toBe(['tarjeta'])
        ->and(array_column(a1Validate(a1Cart(), [])->assertOk()->json('data.terms.methods'), 'value'))->toBe(['tarjeta', 'transferencia', 'yape', 'plin']);
});

it('el link de pago esconde y rechaza un medio que la agencia ya no acepta', function () {
    $token = a1PayLink(['card', 'yape', 'plin']);

    expect(array_column($this->getJson("/api/v1/public/pay/{$token}", siteOf())->assertOk()->json('data.methods'), 'key'))->toBe(['card', 'yape', 'plin']);

    a1TurnOffPlin();

    expect(array_column($this->getJson("/api/v1/public/pay/{$token}", siteOf())->assertOk()->json('data.methods'), 'key'))->toBe(['card', 'yape'])
        ->and($this->postJson("/api/v1/public/pay/{$token}/checkout", ['method' => 'plin'], siteOf(extra: critical())))->toBeApiError(422, 'PAYMENT_METHOD_NOT_ALLOWED');
});

it('los mensajes del backend que ve el cliente salen en el idioma del sitio', function () {
    $token = a1Cart();
    $buyer = ['step' => 'comprador', 'name' => 'Lucía Benavides', 'email' => 'lucia@checkout.pe', 'phone' => '+51 944 222 333', 'country' => 'Perú', 'doc_type' => 'DNI', 'doc_number' => '12', 'billing_type' => 'Boleta'];

    $spanish = a1Validate($token, $buyer)->assertStatus(422)->json();
    $english = a1Validate($token, $buyer, 'en')->assertStatus(422)->json();
    $login = $this->postJson('/api/v1/public/auth/login', ['email' => 'nadie@ejemplo.pe', 'password' => 'clave-equivocada'], siteOf(extra: ['X-Site-Locale' => 'en']))->json();
    $link = $this->getJson('/api/v1/public/pay/'.a1PayLink(['card']), siteOf(extra: ['X-Site-Locale' => 'en']))->assertOk()->json('data');

    expect($spanish['message'])->toBe('Los datos enviados no son válidos.')
        ->and($spanish['errors']['doc_number'][0])->toBe('El número de documento no es válido para el tipo elegido.')
        ->and($english['message'])->toBe('Some details are not valid.')
        ->and($english['errors']['doc_number'][0])->toBe('The document number is not valid for the chosen type.')
        ->and($login['message'])->toBe('The email or password is not correct.')
        ->and($link['status_label'])->toBe('Active')
        ->and($link['concept'])->toBeString();
});
