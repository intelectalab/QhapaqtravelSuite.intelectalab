<?php

use App\Domain\Integrations\Adapters\FileAccountingGateway;
use App\Domain\Shared\Errors\ApiException;

function accountingEntry(array $overrides = []): array
{
    return [...['journal' => '05', 'date' => '2026-11-30', 'document' => 'F001-00000123', 'account' => '121201', 'debit' => '1180.00', 'credit' => '0.00', 'description' => 'Venta Valle Sagrado, 2 pax', 'cost_center' => 'CUS', 'currency' => 'PEN', 'fx_rate' => ''], ...$overrides];
}

it('arma el CSV genérico con encabezado, comillas y sin fórmulas peligrosas', function () {
    $file = app(FileAccountingGateway::class)->render('csv', [accountingEntry(), accountingEntry(['description' => '=HYPERLINK("x")', 'debit' => '0.00', 'credit' => '1180.00', 'account' => '704111'])]);
    $lines = explode("\r\n", trim(ltrim($file['content'], "\u{FEFF}")));

    expect($file['extension'])->toBe('csv')
        ->and($lines[0])->toBe('fecha,comprobante,cuenta,debe,haber,glosa,centro_costo,moneda,tipo_cambio')
        ->and($lines[1])->toBe('2026-11-30,F001-00000123,121201,1180.00,0.00,"Venta Valle Sagrado, 2 pax",CUS,PEN,')
        ->and($lines[2])->toContain('"\'=HYPERLINK(""x"")"');
});

it('usa las columnas de importación de QuickBooks y Xero', function () {
    $gateway = app(FileAccountingGateway::class);

    expect(explode("\r\n", ltrim($gateway->render('quickbooks', [accountingEntry()])['content'], "\u{FEFF}"))[0])->toStartWith('JournalDate,JournalNo,Account,Debits,Credits')
        ->and(explode("\r\n", ltrim($gateway->render('xero', [accountingEntry()])['content'], "\u{FEFF}"))[0])->toStartWith('Date,Reference,AccountCode,Debit,Credit');
});

it('no inventa el formato de Contasis, Concar ni Siigo mientras no lo valide un contador', function (string $target) {
    expect(fn () => app(FileAccountingGateway::class)->render($target, [accountingEntry()]))->toThrow(ApiException::class);
})->with(['contasis', 'concar', 'siigo']);
