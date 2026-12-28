<?php

use App\Domain\Admin\Support\TenantDataExport;
use App\Domain\Booking\Support\PassengerDocument;
use App\Domain\Crm\Actions\AnonymizeClient;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

function sealedDocItem(): object
{
    return withinTenant(tenantA(), fn () => DB::table('ops_travel_doc_items as i')->join('booking_reservations as r', 'r.id', '=', 'i.reservation_id')
        ->where('r.code', 'RES-2026-000345')->where('i.doc_type', 'id_doc')->orderBy('i.id')->first(['i.id', 'i.passenger_id', 'i.doc_type', 'i.lock_version']));
}

function corporateAccountRow(): object
{
    return withinTenant(tenantA(), fn () => DB::table('crm_corporate_accounts as a')->join('crm_clients as c', 'c.id', '=', 'a.client_id')
        ->whereExists(fn ($query) => $query->from('crm_corporate_travelers as t')->whereColumn('t.account_id', 'a.id'))->first(['a.id', 'c.code']));
}

it('las dos tablas guardan el documento cifrado y la base rechaza texto plano', function (string $table) {
    $rows = withinTenant(tenantA(), fn () => DB::table($table)->whereNotNull('doc_number')->pluck('doc_number', 'id'));

    expect($rows)->not->toBeEmpty()
        ->and($rows->every(fn (string $value): bool => PassengerDocument::sealed($value) && filled(PassengerDocument::open($value))))->toBeTrue();

    expect(fn () => withinTenant(tenantA(), fn () => DB::table($table)->where('id', $rows->keys()->first())->update(['doc_number' => '45781236'])))->toThrow(QueryException::class);
})->with(['ops_travel_doc_items', 'crm_corporate_travelers']);

it('el número escrito al cargar un documento de viaje se guarda cifrado y se lee completo en la ficha', function () {
    actingAsSeed('U01');
    $item = sealedDocItem();
    $file = UploadedFile::fake()->createWithContent('dni.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    $this->post("/api/v1/reservations/RES-2026-000345/travel-docs/{$item->passenger_id}/id_doc/files", ['file' => $file, 'doc_number' => 'ab-778899', 'expiry_date' => '2032-01-01'], [...critical((int) $item->lock_version), 'Accept' => 'application/json'])->assertSuccessful();

    $stored = (string) withinTenant(tenantA(), fn () => DB::table('ops_travel_doc_items')->where('id', $item->id)->value('doc_number'));
    $person = collect($this->getJson('/api/v1/reservations/RES-2026-000345/travel-docs')->assertOk()->json('data.passengers'))->firstWhere('id', $item->passenger_id);

    expect($stored)->toStartWith(PassengerDocument::PREFIX)->and($stored)->not->toContain('778899')
        ->and(collect($person['documents'])->firstWhere('type', 'id_doc')['number'])->toBe('ab-778899');
});

it('un viajero corporativo se guarda cifrado, no se repite y la auditoría no muestra el número completo', function () {
    actingAsSeed('U01');
    $account = corporateAccountRow();
    $url = "/api/v1/crm/corporate-accounts/{$account->id}/travelers";
    $body = ['full_name' => 'Rosa Prueba Cifrada', 'doc_type' => 'PAS', 'doc_number' => 'xq 998877'];
    $this->postJson($url, $body, critical())->assertSuccessful();

    $row = withinTenant(tenantA(), fn () => DB::table('crm_corporate_travelers')->where('full_name', 'Rosa Prueba Cifrada')->first());
    expect($row->doc_number)->toStartWith(PassengerDocument::PREFIX)
        ->and(PassengerDocument::open($row->doc_number))->toBe('XQ998877')
        ->and($row->doc_hash)->toHaveLength(64)
        ->and($row->doc_hash)->not->toBe(PassengerDocument::fingerprint((string) tenantB()->getKey(), 'PAS', 'XQ998877'));

    expect($this->postJson($url, [...$body, 'full_name' => 'Otra Persona', 'doc_number' => 'XQ998877'], critical()))->toBeApiError(422, 'CORP_TRAVELER_DUPLICATE');

    $audit = withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Viajero corporativo')->where('entity_id', 'like', '%Rosa Prueba Cifrada')->value('after_value'));
    expect($audit)->toContain('···877')->and($audit)->not->toContain('998877');
});

it('el respaldo de la agencia entrega los documentos legibles', function () {
    $sealed = (new ReflectionClass(TenantDataExport::class))->getConstant('SEALED');

    expect(array_keys($sealed))->toContain('booking_passengers', 'ops_travel_doc_items', 'crm_corporate_travelers');
});

it('al anonimizar un cliente también se borran los documentos de sus viajes y de sus viajeros corporativos', function () {
    $actor = actingAsSeed('U01');
    $account = corporateAccountRow();

    withinTenant(tenantA(), function () use ($account, $actor) {
        $client = DB::table('crm_clients')->where('code', $account->code)->first();
        $reservations = DB::table('booking_reservations')->where('client_id', $client->id);
        $apply = new ReflectionMethod(AnonymizeClient::class, 'apply');
        $apply->invoke(app(AnonymizeClient::class), $client, $reservations, 'Pedido del titular', null, $actor);

        expect(DB::table('crm_corporate_travelers')->where('account_id', $account->id)->where(fn ($query) => $query->whereNotNull('doc_number')->orWhereNotNull('doc_hash'))->exists())->toBeFalse()
            ->and(DB::table('ops_travel_doc_items')->whereIn('reservation_id', DB::table('booking_reservations')->where('client_id', $client->id)->select('id'))->whereNotNull('doc_number')->exists())->toBeFalse();
    });
});
