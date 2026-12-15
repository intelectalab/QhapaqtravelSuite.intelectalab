<?php

use App\Domain\Documents\Actions\ClientDocuments;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    lockSeededBookings();
    freezeBusinessToday();
});

function lVoucher(): object
{
    return withinTenant(tenantA(), fn () => DB::table('ops_vouchers as v')->join('booking_reservations as r', 'r.id', '=', 'v.reservation_id')
        ->where('v.status', '<>', 'anulado')->whereNotIn('r.status', ['borrador', 'cancelada'])->orderBy('v.code')
        ->first(['v.id', 'v.code', 'v.service_label', 'v.reservation_id', 'v.reservation_service_id', 'r.code as reservation_code', 'r.client_id']));
}

function lClientLocale(object $voucher, ?string $locale): void
{
    withinTenant(tenantA(), fn () => DB::table('crm_clients')->where('id', $voucher->client_id)->update(['preferred_locale' => $locale]));
}

function lDraft(string $kind, string $id): array
{
    return withinTenant(tenantA(), function () use ($kind, $id): array {
        $draft = app(ClientDocuments::class)->draft($kind, $id);

        return ['data' => $draft->data, 'html' => $draft->html(), 'file' => $draft->fileName, 'title' => $draft->title];
    });
}

it('20 · un pasajero con idioma inglés recibe el voucher y el itinerario en inglés', function () {
    $voucher = lVoucher();
    lClientLocale($voucher, 'en');

    $sheet = lDraft(ClientDocuments::VOUCHER, (string) $voucher->id);
    expect($sheet['data']['locale'])->toBe('en')
        ->and($sheet['data']['document']['kind'])->toBe('Service voucher')
        ->and($sheet['file'])->toEndWith('-en.pdf')
        ->and($sheet['html'])->toContain('<html lang="en">')
        ->and($sheet['html'])->toContain('Service date')
        ->and($sheet['html'])->toContain('Show this voucher')
        ->and($sheet['html'])->not->toContain('Fecha del servicio');

    $itinerary = lDraft(ClientDocuments::ITINERARY, (string) $voucher->reservation_id);
    expect($itinerary['data']['document']['kind'])->toBe('Travel itinerary')
        ->and($itinerary['file'])->toEndWith('-itinerary.pdf')
        ->and($itinerary['html'])->toContain('Day by day')
        ->and($itinerary['html'])->toContain('Travel dates')
        ->and($itinerary['html'])->not->toContain('Día a día');

    actingAsSeed('U01');
    $meta = $this->getJson("/api/v1/ops/vouchers/{$voucher->code}/pdf")->assertOk()->json('data');
    expect($meta['file_name'])->toBe(str_replace('.pdf', '', $sheet['file']).'.pdf');
    $pdf = $this->get("/api/v1/ops/vouchers/{$voucher->code}/pdf", ['Accept' => 'application/pdf'])->assertOk();
    expect(substr((string) $pdf->getContent(), 0, 5))->toBe('%PDF-');
});

it('20 · los nombres de hoteles, servicios y puntos de recojo no se traducen', function () {
    $voucher = lVoucher();
    lClientLocale($voucher, 'en');
    $product = withinTenant(tenantA(), function () use ($voucher): ?object {
        $service = DB::table('booking_reservation_services')->where('id', $voucher->reservation_service_id)->first(['product_id', 'departure_id']);
        if ($service->departure_id) {
            DB::table('catalog_product_departures')->where('id', $service->departure_id)->update(['meeting_point' => 'Lobby del Hotel Monasterio']);
        }

        return $service->product_id ? DB::table('catalog_products')->where('id', $service->product_id)->first(['id', 'name', 'slug']) : null;
    });

    expect($product)->not->toBeNull();

    if ($product !== null) {
        withinTenant(tenantA(), function () use ($product): void {
            DB::table('catalog_product_translations')->where('product_id', $product->id)->where('locale', 'en')->delete();
            DB::table('catalog_product_translations')->insert(['product_id' => $product->id, 'locale' => 'en', 'name' => 'Translated product name', 'slug' => 'translated-'.$product->slug, 'inclusions' => json_encode(['Bilingual guide']), 'exclusions' => json_encode(['Tips'])]);
            DB::table('catalog_product_inclusions')->where('product_id', $product->id)->delete();
            DB::table('catalog_product_inclusions')->insert(['product_id' => $product->id, 'kind' => 'include', 'text' => 'Guía bilingüe', 'sort_order' => 1]);
        });
    }

    $sheet = lDraft(ClientDocuments::VOUCHER, (string) $voucher->id);
    $itinerary = lDraft(ClientDocuments::ITINERARY, (string) $voucher->reservation_id);

    expect($sheet['data']['service']['name'])->toBe($voucher->service_label)
        ->and($sheet['html'])->toContain(e($voucher->service_label))
        ->and($sheet['html'])->not->toContain('Translated product name')
        ->and($itinerary['html'])->not->toContain('Translated product name');

    if ($sheet['data']['service']['meeting'] !== null) {
        expect($sheet['data']['service']['meeting'])->toBe('Lobby del Hotel Monasterio')->and($sheet['html'])->toContain('Lobby del Hotel Monasterio');
    }

    if ($product !== null) {
        expect($sheet['data']['inclusions']['include'])->toBe(['Bilingual guide'])
            ->and($sheet['data']['inclusions']['product'])->toBe($product->name);
    }
});

it('20 · una agencia sin idioma configurado sigue emitiendo en español', function () {
    $voucher = lVoucher();
    lClientLocale($voucher, null);
    withinTenant(tenantA(), fn () => DB::table('crm_clients')->where('id', $voucher->client_id)->update(['country' => 'US']));

    $sheet = lDraft(ClientDocuments::VOUCHER, (string) $voucher->id);
    $itinerary = lDraft(ClientDocuments::ITINERARY, (string) $voucher->reservation_id);

    expect($sheet['data']['locale'])->toBe('es')
        ->and($sheet['data']['document']['kind'])->toBe('Voucher de servicio')
        ->and($sheet['file'])->not->toContain('-en')
        ->and($sheet['html'])->toContain('Fecha del servicio')
        ->and($itinerary['data']['document']['kind'])->toBe('Itinerario de viaje')
        ->and($itinerary['file'])->toEndWith('-itinerario.pdf')
        ->and($itinerary['html'])->toContain('Día a día');
});

it('20 · el idioma con clientes de la agencia decide cuando el cliente no eligió, y el ajuste lo puede apagar', function () {
    $voucher = lVoucher();
    lClientLocale($voucher, null);
    withinTenant(tenantA(), fn () => DB::table('crm_clients')->where('id', $voucher->client_id)->update(['country' => 'US']));
    mergeTenantSetting('general', ['client_locale' => 'pais']);

    expect(lDraft(ClientDocuments::VOUCHER, (string) $voucher->id)['data']['locale'])->toBe('en');

    lClientLocale($voucher, 'en');
    actingAsSeed('U01');
    $version = (int) withinTenant(tenantA(), fn () => DB::table('sys_settings')->where('section', 'operations')->value('lock_version'));
    $values = $this->getJson('/api/v1/settings')->assertOk()->json('data.sections.operations.values');
    expect($values['docs_client_locale'])->toBeTrue();
    $this->patchJson('/api/v1/settings/operations', [...$values, 'docs_client_locale' => false], ['If-Match' => (string) $version])->assertOk();

    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Configuración', 'entity_id' => 'operations.docs_client_locale', 'action' => 'actualizar'])->exists()))->toBeTrue()
        ->and(lDraft(ClientDocuments::VOUCHER, (string) $voucher->id)['data']['locale'])->toBe('es')
        ->and(lDraft(ClientDocuments::ITINERARY, (string) $voucher->reservation_id)['data']['locale'])->toBe('es');
});

it('20 · la factura y la confirmación siguen en español aunque el cliente prefiera inglés', function () {
    $voucher = lVoucher();
    lClientLocale($voucher, 'en');

    $confirmation = lDraft(ClientDocuments::CONFIRMATION, (string) $voucher->reservation_id);
    expect($confirmation['data']['locale'])->toBe('es')->and($confirmation['data']['document']['kind'])->toBe('Confirmación de reserva');
});
