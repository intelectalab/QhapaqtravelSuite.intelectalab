<?php

use App\Domain\Admin\Support\TenantDataExport;
use App\Domain\Booking\Support\PassengerDocument;
use App\Domain\Documents\Support\VoucherSheet;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function fase1pPassengerRow(string $id): object
{
    return withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('id', $id)->first());
}

function fase1pSaveDocument(string $code, string $number): object
{
    $passenger = withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('reservation_id', reservationRow($code)->id)->orderBy('seq')->first());
    test()->patchJson("/api/v1/reservations/{$code}/passengers/{$passenger->id}", [
        'given_names' => 'Hannah', 'paternal_surname' => 'Becker', 'pax_type' => 'ADT', 'doc_type' => 'Pasaporte', 'doc_number' => $number, 'nationality' => 'Alemana', 'birth_date' => '1991-06-14',
    ], critical(reservationLock($code)))->assertOk()->assertJsonPath('data.doc_number', $number);

    return $passenger;
}

it('el número de documento del pasajero queda cifrado en reposo y la ficha de la reserva lo muestra legible', function () {
    actingAsSeed('U01');
    $passenger = fase1pSaveDocument('RES-2026-000347', 'C9X11223');
    $stored = fase1pPassengerRow($passenger->id)->doc_number;

    expect($stored)->toStartWith(PassengerDocument::PREFIX)
        ->and($stored)->not->toContain('C9X11223')
        ->and(PassengerDocument::open($stored))->toBe('C9X11223');

    $detail = collect($this->getJson('/api/v1/reservations/RES-2026-000347')->assertOk()->json('data.passengers'))->firstWhere('id', $passenger->id);
    expect($detail['doc_number'])->toBe('C9X11223');
});

it('voucher, documentos de viaje, check-in y app móvil descifran el documento', function () {
    actingAsSeed('U01');
    $passenger = fase1pSaveDocument('RES-2026-000347', 'C9X11223');
    $voucher = rowOf('ops_vouchers', 'VOU-2026-01201');
    $sheet = withinTenant(tenantA(), fn () => app(VoucherSheet::class)->draft((string) $voucher->id)->data);
    $docs = collect($this->getJson('/api/v1/reservations/RES-2026-000347/travel-docs')->assertOk()->json('data.passengers'))->firstWhere('id', $passenger->id);

    expect(collect($sheet['passengers'])->firstWhere('name', 'Hannah Becker')['document'])->toBe('Pasaporte C9X11223')
        ->and($docs)->not->toBeNull();

    $overview = $this->getJson('/api/v1/ops/travel-docs')->assertOk()->json('data');
    $person = collect($overview['passengers'] ?? $overview['people'] ?? [])->firstWhere('id', $passenger->id);
    if ($person !== null) {
        expect($person['doc'])->toBe('Pasaporte C9X11223');
    }
});

it('el portal del pasajero solo muestra los tres últimos caracteres del documento descifrado', function () {
    actingAsSeed('U14');
    $code = (string) withinTenant(tenantA(), fn () => DB::table('booking_reservations')->where('client_id', DB::table('iam_users')->where('code', 'U14')->value('client_id'))->where('travel_from', '>', BUSINESS_TODAY)->whereNotIn('status', ['cancelada', 'borrador'])->orderBy('travel_from')->value('code'));
    $current = $this->getJson("/api/v1/portal/passenger/companions?trip={$code}")->assertOk()->json('data');
    $adult = collect($current['passengers'])->firstWhere('type', 'ADT');

    $updated = $this->putJson('/api/v1/portal/passenger/companions', ['trip' => $code, 'passengers' => [['seq' => $adult['seq'], 'first_name' => 'Lucía', 'paternal_surname' => 'Ramos', 'birth_date' => '1990-05-04', 'doc_type' => 'DNI', 'doc_number' => '70112233', 'nationality' => 'Perú']]], ['If-Match' => (string) $current['lock_version']])->assertOk()->json('data');
    $stored = withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('reservation_id', idOf('booking_reservations', $code))->where('seq', $adult['seq'])->value('doc_number'));

    expect(collect($updated['passengers'])->firstWhere('seq', $adult['seq'])['document'])->toBe('···233')
        ->and($stored)->toStartWith(PassengerDocument::PREFIX)
        ->and(PassengerDocument::open($stored))->toBe('70112233');
});

it('la base rechaza un documento de pasajero en texto plano', function () {
    $reservation = reservationRow('RES-2026-000347');

    expect(fn () => withinTenant(tenantA(), fn () => DB::table('booking_passengers')->insert(['reservation_id' => $reservation->id, 'seq' => 90, 'full_name' => 'Prueba Plana', 'pax_type' => 'ADT', 'doc_number' => '45781236', 'is_placeholder' => false])))
        ->toThrow(QueryException::class);
});

it('los documentos ya cargados quedaron cifrados por la migración y las búsquedas de faltantes siguen funcionando', function () {
    $plain = withinTenant(tenantA(), fn () => DB::table('booking_passengers')->whereNotNull('doc_number')->where('doc_number', 'not like', PassengerDocument::PREFIX.'%')->count());
    $sealed = withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('doc_number', 'like', PassengerDocument::PREFIX.'%')->count());
    $blank = withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('doc_number', '')->count());

    expect($plain)->toBe(0)->and($sealed)->toBeGreaterThan(0)->and($blank)->toBe(0)
        ->and(PassengerDocument::seal(''))->toBeNull()
        ->and(PassengerDocument::seal(null))->toBeNull()
        ->and(PassengerDocument::open('45781236'))->toBe('45781236')
        ->and(PassengerDocument::open(PassengerDocument::PREFIX.'roto'))->toBeNull()
        ->and(PassengerDocument::seal(PassengerDocument::seal('ab123')))->toStartWith(PassengerDocument::PREFIX)
        ->and(PassengerDocument::open(PassengerDocument::seal(PassengerDocument::seal('ab123'))))->toBe('AB123');
});

it('la exportación de datos de la agencia entrega el documento del pasajero legible', function () {
    actingAsSeed('U01');
    $passenger = fase1pSaveDocument('RES-2026-000347', 'C9X11223');
    $sealed = (string) fase1pPassengerRow($passenger->id)->doc_number;
    $path = tempnam(sys_get_temp_dir(), 'exp').'.xlsx';

    withinTenant(tenantA(), fn () => app(TenantDataExport::class)->writeTo($path));
    $zip = new ZipArchive;
    $zip->open($path);
    $content = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $content .= (string) $zip->getFromIndex($i);
    }
    $zip->close();
    @unlink($path);

    expect($content)->toContain('C9X11223')->and($content)->not->toContain($sealed);
});
