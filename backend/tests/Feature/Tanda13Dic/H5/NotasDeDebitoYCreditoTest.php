<?php

use App\Domain\Finance\Actions\QueryFiscalStatus;
use App\Domain\Integrations\Data\FiscalDocument;
use App\Domain\Integrations\Fake\FakeFiscalGateway;
use App\Jobs\SendInvoiceToFiscalProvider;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
    freezeBusinessToday();
    lockSeededBookings();
});

function h5Patch(string $section, array $changes): TestResponse
{
    $values = test()->getJson('/api/v1/settings')->json("data.sections.{$section}.values") ?? [];
    unset($values['debit_note_series_automatic']);
    $version = (int) withinTenant(tenantA(), fn () => DB::table('sys_settings')->where('section', $section)->value('lock_version'));

    return test()->patchJson("/api/v1/settings/{$section}", [...$values, ...$changes], ['If-Match' => (string) $version]);
}

function h5Note(string $number): ?object
{
    return rowOf('fin_invoices', $number, column: 'number');
}

function h5Debit(array $changes = []): TestResponse
{
    return test()->postJson('/api/v1/finance/invoices', ['doc_type' => '08', 'ref_invoice_id' => 'F001-00001482', 'credit_note_reason_code' => '01', 'amount' => '118.00', 'credit_note_reason' => 'Intereses por atraso', ...$changes], critical());
}

function h5Cancel(string $code): TestResponse
{
    withinTenant(tenantA(), fn () => DB::table('booking_reservation_services')->where('reservation_id', idOf('booking_reservations', $code))->update(['service_date' => DB::raw("service_date + interval '90 days'")]));

    return test()->postJson("/api/v1/reservations/{$code}/cancel", ['reason' => 'Cambio de planes', 'detail' => 'El cliente pospone el viaje.'], critical(reservationLock($code)));
}

it('los ajustes de la nota de débito vuelven con el comportamiento de hoy: serie automática, motivos 01 a 03 y sin cuenta por cobrar', function () {
    actingAsSeed('U01');
    $currency = $this->getJson('/api/v1/settings')->assertOk()->json('data.sections.currency.values');

    expect($currency['debit_note_series_invoice'])->toBeNull()
        ->and($currency['debit_note_series_receipt'])->toBeNull()
        ->and($currency['debit_note_series_automatic'])->toBe(['F' => 'FD01', 'B' => 'BD01'])
        ->and($currency['debit_note_reasons'])->toBe(['01', '02', '03'])
        ->and($currency['debit_note_receivable'])->toBeFalse()
        ->and($currency['cancel_note_unaccepted'] ?? 'pendiente')->toBe('pendiente');

    actingAsSeed('U07');
    h5Debit()->assertStatus(202);

    expect(h5Note('FD01-00000001')->receivable_id)->toBeNull();
});

it('la agencia elige la serie y los motivos de la nota de débito; queda auditado y se valida contra el catálogo 10', function () {
    actingAsSeed('U01');
    h5Patch('currency', ['debit_note_series_invoice' => 'fd05', 'debit_note_reasons' => ['02', '10']])->assertOk();

    $stored = withinTenant(tenantA(), fn () => json_decode((string) DB::table('sys_settings')->where('section', 'currency')->value('values'), true));
    expect($stored['debit_note_series_invoice'])->toBe('FD05')
        ->and($stored['debit_note_reasons'])->toBe(['02', '10'])
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Configuración')->where('entity_id', 'currency.debit_note_series_invoice')->exists()))->toBeTrue();

    expect(h5Patch('currency', ['debit_note_series_invoice' => 'BD09'])->status())->toBe(422)
        ->and(h5Patch('currency', ['debit_note_series_invoice' => 'FC01'])->status())->toBe(422)
        ->and(h5Patch('currency', ['debit_note_reasons' => ['04']])->status())->toBe(422)
        ->and(h5Patch('currency', ['debit_note_reasons' => []])->status())->toBe(422);

    actingAsSeed('U07');
    $reasons = collect($this->getJson('/api/v1/finance/invoices/F001-00001482')->assertOk()->json('data.debit_reasons'))->pluck('value')->all();
    expect($reasons)->toBe(['02', '10']);

    h5Debit()->assertStatus(422)->assertJsonValidationErrors('credit_note_reason_code');
    $number = h5Debit(['credit_note_reason_code' => '10'])->assertStatus(202)->json('data.number');

    expect($number)->toBe('FD05-00000001')
        ->and(h5Note('FD05-00000001')->credit_note_reason_code)->toBe('10')
        ->and(withinTenant(tenantA(), fn () => DB::table('fin_document_series')->where('series', 'FD05')->value('doc_type')))->toBe('08');
});

it('con «Crear cuenta por cobrar» la nota de débito abre un cargo por su total en la reserva', function () {
    actingAsSeed('U01');
    h5Patch('currency', ['debit_note_receivable' => true])->assertOk();

    actingAsSeed('U07');
    h5Debit(['credit_note_reason_code' => '03', 'amount' => '236.00'])->assertStatus(202);

    $note = h5Note('FD01-00000001');
    $receivable = withinTenant(tenantA(), fn () => DB::table('fin_receivables')->where('id', $note->receivable_id)->first());

    expect($receivable)->not->toBeNull()
        ->and($receivable->kind)->toBe('cargo')
        ->and((string) $receivable->amount)->toBe('236.00')
        ->and($receivable->status)->toBe('abierta')
        ->and((string) $receivable->reservation_id)->toBe((string) $note->reservation_id)
        ->and($receivable->concept)->toContain('FD01-00000001');
});

it('el OSE simulado arma la nota de débito como DebitNote con su motivo y el comprobante que modifica', function () {
    $document = new FiscalDocument(
        invoiceId: 'x', docType: '08', operationType: '0101', series: 'FD01', number: '00000001', issueDate: '2026-09-29',
        customerDocType: '6', customerDocNumber: '20123456789', customerName: 'Cliente SAC', currency: 'PEN',
        taxableAmount: '100.00', taxAmount: '18.00', totalAmount: '118.00',
        lines: [['description' => 'Intereses por mora', 'qty' => '1', 'unit_price' => '100.00', 'tax' => '18.00', 'total' => '118.00']],
        referenceDocument: 'F001-00001482', referenceDocType: '01', reasonCode: '01', reasonText: 'Intereses por mora',
    );

    $xml = (string) withinTenant(tenantA(), fn () => (new FakeFiscalGateway)->issue($document)->payload['xml']);

    expect($xml)->toContain('<DebitNote xmlns="urn:oasis:names:specification:ubl:schema:xsd:DebitNote-2"')
        ->and($xml)->toContain('<cac:DebitNoteLine>')
        ->and($xml)->toContain('DebitedQuantity')
        ->and($xml)->toContain('<cac:RequestedMonetaryTotal>')
        ->and($xml)->toContain('<cbc:ResponseCode>01</cbc:ResponseCode>')
        ->and($xml)->toContain('<cbc:DocumentTypeCode>01</cbc:DocumentTypeCode>')
        ->and($xml)->not->toContain('InvoiceTypeCode');
});

it('con «Emitir la nota cuando el OSE acepte» la nota de crédito sale sola al aceptarse el comprobante por webhook', function () {
    actingAsSeed('U01');
    $code = 'RES-2026-000348';
    withinTenant(tenantA(), fn () => DB::table('fin_invoices')->where('number', 'F001-00001482')->update(['status' => 'emitido', 'ose_ticket' => 'TCK-H5-1']));
    mergeTenantSetting('currency', ['cancel_note_unaccepted' => 'al_aceptar']);

    h5Cancel($code)->assertOk();

    $request = withinTenant(tenantA(), fn () => DB::table('fin_credit_note_requests')->where('reservation_id', idOf('booking_reservations', $code))->first());
    expect(reservationRow($code)->status)->toBe('cancelada')
        ->and(h5Note('FC01-00000001'))->toBeNull()
        ->and($request->status)->toBe('pendiente')
        ->and((string) $request->pending_amount)->toBe('23444.00');

    withinTenant(tenantA(), fn () => app(QueryFiscalStatus::class)->fromWebhook('TCK-H5-1', 'aceptado', '0', null));

    $note = h5Note('FC01-00000001');
    $request = withinTenant(tenantA(), fn () => DB::table('fin_credit_note_requests')->where('id', $request->id)->first());
    expect($note)->not->toBeNull()
        ->and((string) $note->total_amount)->toBe('23444.00')
        ->and($note->credit_note_reason_code)->toBe('01')
        ->and($request->status)->toBe('emitida')
        ->and((string) $request->pending_amount)->toBe('0.00')
        ->and($request->issued_numbers)->toBe('FC01-00000001')
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('action', 'nota_credito_al_aceptar')->exists()))->toBeTrue();
});

it('la nota pendiente también sale cuando el envío al OSE devuelve aceptado, y por defecto no se guarda ninguna solicitud', function () {
    actingAsSeed('U01');
    withinTenant(tenantA(), fn () => DB::table('fin_invoices')->where('number', 'F001-00001482')->update(['status' => 'pendiente_envio']));

    h5Cancel('RES-2026-000348')->assertOk();
    expect(withinTenant(tenantA(), fn () => DB::table('fin_credit_note_requests')->count()))->toBe(0);
});

it('al aceptarse el comprobante por el envío, se emite la nota pendiente', function () {
    actingAsSeed('U01');
    withinTenant(tenantA(), fn () => DB::table('fin_invoices')->where('number', 'F001-00001482')->update(['status' => 'pendiente_envio']));
    mergeTenantSetting('currency', ['cancel_note_unaccepted' => 'al_aceptar']);

    h5Cancel('RES-2026-000348')->assertOk();
    $id = (string) h5Note('F001-00001482')->id;
    withinTenant(tenantA(), fn () => app()->call([new SendInvoiceToFiscalProvider($id), 'handle']));

    expect(h5Note('F001-00001482')->status)->toBe('aceptado')
        ->and((string) h5Note('FC01-00000001')->total_amount)->toBe('23444.00');
});
