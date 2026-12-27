<?php

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->withoutMiddleware(ThrottleRequests::class));

function modesTrip(): array
{
    $slug = (string) withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('code', 'CUS-PKG-5D4N')->value('slug'));

    foreach (['2026-10', '2026-11', '2026-12'] as $month) {
        foreach (test()->getJson("/api/v1/public/products/{$slug}/calendar?mes={$month}&viajeros=2", siteOf())->assertOk()->json('data.days') as $day) {
            if ($day['sellable'] && $day['date'] >= '2026-10-25') {
                return [$slug, $day['date']];
            }
        }
    }

    throw new RuntimeException('Sin fecha vendible.');
}

function modesPolicy(string $slug, array $modes, int $days): void
{
    withinTenant(tenantA(), function () use ($slug, $modes, $days): void {
        $id = DB::table('catalog_products')->where('slug', $slug)->value('id');
        DB::table('catalog_payment_policies')->where('product_id', $id)->delete();
        DB::table('catalog_payment_policies')->insert(['product_id' => $id, 'modes' => '{'.implode(',', $modes).'}', 'deposit_pct' => 30, 'balance_due_days' => $days]);
    });
}

function modesDaysLeft(string $date): int
{
    return (int) Carbon::today('America/Lima')->diffInDays(Carbon::parse($date, 'America/Lima'));
}

function modesQuote(string $slug, string $date, ?string $mode): array
{
    return test()->postJson('/api/v1/public/price-quote', ['product' => $slug, 'date' => $date, 'adults' => 2, 'payment_mode' => $mode], siteOf())->assertOk()->json('data');
}

function modesCheckout(string $slug, string $date): array
{
    $token = (string) test()->postJson('/api/v1/public/carts/current/items', ['product' => $slug, 'date' => $date, 'adults' => 2], siteOf(extra: critical()))->assertCreated()->json('data.token');
    $terms = test()->withCredentials()->withUnencryptedCookie('ah_cart', $token)->postJson('/api/v1/public/checkout/validate', [], siteOf(extra: critical()))->assertOk()->json('data.terms');

    return array_column($terms['modes'], 'value');
}

it('la caja de reserva ofrece el adelanto solo cuando el checkout lo acepta', function (int $margin, array $expected) {
    [$slug, $date] = modesTrip();
    modesPolicy($slug, ['total', 'adelanto'], modesDaysLeft($date) - $margin);

    $quote = modesQuote($slug, $date, 'adelanto');

    expect($quote['modes'])->toBe($expected)
        ->and($quote['modes'])->toBe(modesCheckout($slug, $date))
        ->and($quote['payment_mode'])->toBe(in_array('adelanto', $expected, true) ? 'adelanto' : 'total')
        ->and($quote['warnings'])->not->toContain('La salida es cercana: el saldo se cobra de inmediato.');

    if (! in_array('adelanto', $expected, true)) {
        expect($quote['deposit'])->toBe($quote['total'])->and($quote['balance'])->toBe('0.00');
    }
})->with([
    'saldo vence mañana' => [1, ['total', 'adelanto']],
    'saldo vence hoy' => [0, ['total']],
    'saldo ya vencido' => [-5, ['total']],
]);

it('un producto que solo admite adelanto se ofrece con pago total cuando el saldo ya venció', function () {
    [$slug, $date] = modesTrip();
    modesPolicy($slug, ['adelanto'], modesDaysLeft($date) + 5);

    expect(modesQuote($slug, $date, null))->modes->toBe(['total'])->payment_mode->toBe('total');
});
