<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake((string) config('filesystems.default'));
});

function f4oB2bReservation(): ?object
{
    return withinTenant(tenantA(), function (): ?object {
        $agency = DB::table('iam_users')->where('code', 'U13')->value('agency_id');
        $client = DB::table('channel_b2b_agencies')->where('id', $agency)->value('crm_client_id');

        return DB::table('booking_reservations as r')->leftJoin('ops_vouchers as v', fn ($join) => $join->on('v.reservation_id', '=', 'r.id')->where('v.status', '<>', 'anulado'))
            ->where(fn ($query) => $query->where('r.agency_id', $agency)->orWhere(fn ($own) => $own->whereNull('r.agency_id')->where('r.client_id', $client)))->whereNull('r.deleted_at')->whereNotIn('r.status', ['cancelada', 'borrador'])
            ->orderByRaw('v.code is null')->orderBy('r.code')->first(['r.code', 'v.code as voucher']);
    });
}

it('incidencia 22: la agencia aliada configura su marca con logo, color y teléfono', function () {
    actingAsSeed('U13');

    $png = UploadedFile::fake()->image('logo.png', 120, 40);
    $brand = $this->post('/api/v1/b2b/brand', ['name' => 'Wayra Travel', 'color' => '#0A6E5C', 'phone' => '+51 984 000 111', 'emergency_phone' => '+51 984 000 999', 'logo' => $png], ['Accept' => 'application/json'])->assertOk()->json('data');

    expect($brand['name'])->toBe('Wayra Travel')
        ->and($brand['color'])->toBe('#0a6e5c')
        ->and($brand['logo'])->toStartWith('data:image/png;base64,')
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Agencia aliada', 'action' => 'marca_blanca'])->exists()))->toBeTrue();

    $this->post('/api/v1/b2b/brand', ['color' => 'verde'], ['Accept' => 'application/json'])->assertStatus(422);
    $this->post('/api/v1/b2b/brand', ['logo' => UploadedFile::fake()->create('logo.svg', 4, 'image/svg+xml')], ['Accept' => 'application/json'])->assertStatus(422);

    $cleared = $this->post('/api/v1/b2b/brand', ['name' => 'Wayra Travel', 'remove_logo' => true], ['Accept' => 'application/json'])->assertOk()->json('data');
    expect($cleared['logo'])->toBeNull();
    expect($this->getJson('/api/v1/b2b/brand')->assertOk()->json('data.enabled'))->toBeTrue();
});

it('incidencia 22: el itinerario y el voucher salen en PDF con la marca del mayorista', function () {
    $reservation = f4oB2bReservation();
    actingAsSeed('U13');
    $this->post('/api/v1/b2b/brand', ['name' => 'Wayra Travel', 'color' => '#0a6e5c'], ['Accept' => 'application/json'])->assertOk();

    if ($reservation === null) {
        $this->markTestSkipped('La semilla no tiene reservas de la agencia aliada.');
    }

    $itinerary = $this->get("/api/v1/b2b/white-label/reservations/{$reservation->code}/itinerary.pdf")->assertOk();
    expect($itinerary->headers->get('content-type'))->toBe('application/pdf')
        ->and(substr((string) $itinerary->getContent(), 0, 4))->toBe('%PDF')
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Agencia aliada', 'action' => 'descargar_marca_blanca'])->exists()))->toBeTrue();

    if ($reservation->voucher !== null) {
        $this->get("/api/v1/b2b/white-label/vouchers/{$reservation->voucher}/pdf")->assertOk();
    }

    $this->getJson('/api/v1/b2b/white-label/reservations/RES-NO-EXISTE/itinerary.pdf')->assertNotFound();
});

it('incidencia 22: si la agencia apaga la marca blanca el portal ya no entrega esos documentos', function () {
    $reservation = f4oB2bReservation();
    actingAsSeed('U01');
    $this->patchJson('/api/v1/settings/operations', [...$this->getJson('/api/v1/settings')->json('data.sections.operations.values'), 'b2b_white_label' => false], ['If-Match' => (string) withinTenant(tenantA(), fn () => DB::table('sys_settings')->where('section', 'operations')->value('lock_version'))])->assertOk();
    actingAsSeed('U13');

    expect($this->getJson('/api/v1/b2b/brand')->assertOk()->json('data.enabled'))->toBeFalse();
    if ($reservation !== null) {
        expect($this->getJson("/api/v1/b2b/white-label/reservations/{$reservation->code}/itinerary.pdf"))->toBeApiError(403, 'B2B-BR-40');
    }
});

it('incidencia 22: el personal de la agencia no usa la marca blanca del portal B2B', function () {
    actingAsSeed('U01');

    expect($this->getJson('/api/v1/b2b/brand'))->toBeApiError(403);
});
