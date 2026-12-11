<?php

use App\Domain\B2bPortal\Support\B2bRuleDisclosure;
use App\Domain\Booking\Support\LineRates;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Queue::fake();
    freezeBusinessToday();
    lockSeededBookings();
    Storage::fake((string) config('filesystems.default'));
});

function g1Refundable(string $code): void
{
    withinTenant(tenantA(), fn () => DB::table('booking_reservation_services')->where('reservation_id', idOf('booking_reservations', $code))->update(['service_date' => DB::raw("service_date + interval '90 days'")]));
}

function g1Cancel(string $code)
{
    return test()->postJson("/api/v1/reservations/{$code}/cancel", ['reason' => 'Cambio de planes', 'detail' => 'El cliente pospone el viaje.'], critical(reservationLock($code)));
}

function g1Jpeg(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00documento".str_repeat('z', 256)."\xFF\xD9");
}

function g1PortalDoc(string $status): array
{
    return withinTenant(tenantA(), function () use ($status): array {
        $item = DB::table('ops_travel_doc_items as i')->join('booking_reservations as r', 'r.id', '=', 'i.reservation_id')->where('r.code', 'RES-2026-000344')->whereIn('i.doc_type', ['id_doc', 'insurance'])->orderBy('i.doc_type')->first(['i.id', 'i.passenger_id', 'i.doc_type']);
        DB::table('ops_travel_doc_items')->where('id', $item->id)->update(['status' => $status]);

        return [(string) $item->passenger_id, (string) $item->doc_type, (string) $item->id];
    });
}

it('la nota de crédito por cancelación usa el motivo que eligió la agencia (01 por defecto)', function () {
    actingAsSeed('U01');
    $code = 'RES-2026-000348';
    g1Refundable($code);
    mergeTenantSetting('currency', ['cancel_note_total_reason' => '06']);

    g1Cancel($code)->assertOk();

    expect(rowOf('fin_invoices', 'FC01-00000001', column: 'number')->credit_note_reason_code)->toBe('06');
});

it('con «Esperar a que el OSE lo acepte», la reserva no se cancela mientras el comprobante no esté aceptado; por defecto sí se cancela', function () {
    actingAsSeed('U01');
    $code = 'RES-2026-000348';
    g1Refundable($code);
    withinTenant(tenantA(), fn () => DB::table('fin_invoices')->where('number', 'F001-00001482')->update(['status' => 'emitido']));
    mergeTenantSetting('currency', ['cancel_note_unaccepted' => 'bloquear']);

    expect(g1Cancel($code))->toBeApiError(409, 'FIN-BR-41')
        ->and(reservationRow($code)->status)->not->toBe('cancelada')
        ->and(withinTenant(tenantA(), fn () => DB::table('booking_cancellations')->where('reservation_id', idOf('booking_reservations', $code))->exists()))->toBeFalse();

    mergeTenantSetting('currency', ['cancel_note_unaccepted' => 'pendiente']);
    g1Cancel($code)->assertOk();

    expect(reservationRow($code)->status)->toBe('cancelada');
});

it('portal: un documento aprobado no se reemplaza salvo que la agencia lo permita', function () {
    [$passenger, $type] = g1PortalDoc('completo');
    $url = "/api/v1/reservations/RES-2026-000344/travel-docs/{$passenger}/{$type}/files";
    actingAsSeed('U14');

    $document = fn () => collect(collect($this->getJson('/api/v1/portal/client/reservations/RES-2026-000344')->json('data.travel_docs'))->firstWhere('id', $passenger)['documents'])->firstWhere('type', $type);
    expect($document()['can_upload'])->toBeFalse()
        ->and($this->post($url, ['file' => g1Jpeg('pasaporte.jpg')], ['Accept' => 'application/json']))->toBeApiError(409, 'DOC-PORTAL-APPROVED');

    mergeTenantSetting('operations', ['portal_doc_replace' => true]);

    expect($document()['can_upload'])->toBeTrue();
    $this->post($url, ['file' => g1Jpeg('pasaporte-nuevo.jpg')], ['Accept' => 'application/json'])->assertCreated();
    expect(withinTenant(tenantA(), fn () => DB::table('ops_travel_doc_items')->where('passenger_id', $passenger)->where('doc_type', $type)->value('status')))->toBe('recibido');
});

it('portal: el aviso al subir un documento sale solo si la agencia lo pide, al asesor o también a Operaciones', function () {
    [$passenger, $type, $itemId] = g1PortalDoc('pendiente');
    $url = "/api/v1/reservations/RES-2026-000344/travel-docs/{$passenger}/{$type}/files";
    $notices = fn () => withinTenant(tenantA(), fn () => DB::table('notif_messages')->where('event_code', 'documentos.recibido')->where('source_id', $itemId)->pluck('recipient_user_id')->map(fn ($id) => (string) $id));
    $owner = (string) rowOf('booking_reservations', 'RES-2026-000344')->owner_id;
    actingAsSeed('U14');

    $this->post($url, ['file' => g1Jpeg('pasaporte.jpg')], ['Accept' => 'application/json'])->assertCreated();
    expect($notices())->toBeEmpty();

    mergeTenantSetting('operations', ['portal_doc_notify' => 'asesor']);
    $this->post($url, ['file' => g1Jpeg('pasaporte-2.jpg')], ['Accept' => 'application/json'])->assertCreated();
    expect($notices()->all())->toBe([$owner]);

    mergeTenantSetting('operations', ['portal_doc_notify' => 'asesor_operaciones']);
    $this->post($url, ['file' => g1Jpeg('pasaporte-3.jpg')], ['Accept' => 'application/json'])->assertCreated();
    $operations = (string) seedUser('U05')->getKey();
    expect($notices()->count())->toBeGreaterThan(2)
        ->and($notices()->all())->toContain($operations);
});

it('una cotización enviada y vencida ya no deja agregar ni retener ofertas de aéreo y hotel, pero sí quitarlas', function () {
    actingAsSeed('U02');
    withinTenant(tenantA(), fn () => DB::table('quote_quotes')->where('code', 'COT-2026-00191')->update(['status' => 'enviada', 'valid_until' => now()->subDays(3)->toDateString()]));
    $offer = $this->postJson('/api/v1/quotes/COT-2026-00191/external-offers/search', ['kind' => 'hotel', 'destination' => 'Cusco', 'pax' => 2])->assertOk()->json('data');

    expect($offer['editable'])->toBeFalse();
    $response = $this->postJson('/api/v1/quotes/COT-2026-00191/external-offers', ['provider' => $offer['results'][0]['provider'], 'offer_ref' => $offer['results'][0]['offer_ref']], critical());
    expect($response)->toBeApiError(422, 'QUOTE_NOT_EDITABLE')
        ->and((string) $response->json('message'))->toContain('venció');

    withinTenant(tenantA(), fn () => DB::table('quote_quotes')->where('code', 'COT-2026-00191')->update(['valid_until' => now()->addDays(5)->toDateString()]));
    $added = $this->postJson('/api/v1/quotes/COT-2026-00191/external-offers', ['provider' => $offer['results'][0]['provider'], 'offer_ref' => $offer['results'][0]['offer_ref']], critical())->assertOk()->json('data.external_offers.0.id');
    withinTenant(tenantA(), fn () => DB::table('quote_quotes')->where('code', 'COT-2026-00191')->update(['valid_until' => now()->subDays(3)->toDateString()]));

    $this->deleteJson("/api/v1/quotes/COT-2026-00191/external-offers/{$added}")->assertNoContent();
});

it('portal B2B: por defecto se ve el nombre de la regla de precio; la agencia puede mostrar solo el porcentaje', function () {
    $dynamic = ['pct' => '15.00', 'clamped' => false, 'price' => '115.00', 'rules' => [['code' => 'DPR-001', 'name' => 'Última hora', 'basis' => 'anticipacion', 'adjust_pct' => '15.00']]];

    $shown = withinTenant(tenantA(), fn () => LineRates::applied(null, app(B2bRuleDisclosure::class)->present($dynamic)));
    expect($shown['dynamic']['label'])->toBe('Última hora (+15 %)');

    mergeTenantSetting('catalog', ['dynamic_rule_names_b2b' => false]);
    $hidden = withinTenant(tenantA(), fn () => LineRates::applied(null, app(B2bRuleDisclosure::class)->present($dynamic)));

    expect($hidden['dynamic']['label'])->toBe('Ajuste de precio (+15 %)')
        ->and(json_encode($hidden))->not->toContain('Última hora');
});
