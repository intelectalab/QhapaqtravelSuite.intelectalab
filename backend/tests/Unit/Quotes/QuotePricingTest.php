<?php

use App\Domain\Finance\Support\NetSales;
use App\Domain\Quotes\Actions\QuoteLifecycle;
use App\Domain\Quotes\Support\QuotePricing;

it('calcula los totales de la versión con decimales exactos', function () {
    $totals = QuotePricing::totals([['unit_cost' => '10.10', 'unit_price' => '33.33', 'qty' => 3, 'pax' => 1]], '5', '18');

    expect($totals)->toBe([
        'cost_total' => '30.30',
        'sale_total' => '99.99',
        'discount_total' => '5.00',
        'net_total' => '94.99',
        'tax_total' => '17.10',
        'grand_total' => '112.09',
        'profit_total' => '64.69',
        'margin_pct' => '68.10',
    ]);
});

it('no pierde céntimos al sumar muchas líneas de 0.10', function () {
    $items = array_fill(0, 30, ['unit_cost' => '0.00', 'unit_price' => '0.10', 'qty' => 1, 'pax' => 1]);

    expect(QuotePricing::totals($items, '0', '0')['sale_total'])->toBe('3.00');
});

it('QTE-BR-11: descuento sobre 5 % o margen bajo 15 % piden aprobación interna', function (string $discount, string $margin, bool $expected) {
    expect(QuoteLifecycle::needsInternalApproval($discount, $margin))->toBe($expected);
})->with([
    'sin excepción' => ['5', '15', false],
    'descuento alto' => ['5.01', '30', true],
    'margen bajo' => ['0', '14.99', true],
]);

it('CAT-BR-41: el margen de la línea se mide sobre el precio sin IGV, igual que el total', function () {
    expect(QuotePricing::lineMargin('118.00', '50.00'))->toBe('57.6')
        ->and(QuotePricing::lineMargin('118.00', '50.00', '18', true))->toBe('50.0')
        ->and(QuotePricing::lineMargin('100.00', '50.00', '18', false))->toBe('50.0');

    $totals = QuotePricing::totals([['unit_cost' => '50.00', 'unit_price' => '118.00', 'qty' => 1, 'pax' => 1]], '0', '18', true);
    expect($totals['margin_pct'])->toBe('50.00');
});

it('CAT-BR-41: la venta sin IGV en SQL coincide con NetSales', function () {
    expect(NetSales::sql('r.total_amount', 'r.currency', 'r.fx_rate'))
        ->toBe("case when r.currency = 'PEN' then round(r.total_amount / 1.18, 2) else r.total_amount end * coalesce(r.fx_rate, 1)");
});
