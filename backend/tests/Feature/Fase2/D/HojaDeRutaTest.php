<?php

use App\Domain\Documents\Support\RouteSheet;
use App\Domain\Operations\Support\PickupList;
use Illuminate\Support\Facades\DB;

const D_DATE = '2026-10-08';

const D_SERVICES = ['RES-2026-000344' => 'RS-3441', 'RES-2026-000345' => 'RS-3451', 'RES-2026-000350' => 'RS-35009', 'RES-2026-000361' => 'RS-3611'];

beforeEach(function () {
    lockSeededBookings();
    freezeBusinessToday();
});

function dPrepare(): void
{
    withinTenant(tenantA(), function (): void {
        $productId = DB::table('catalog_products')->where('code', 'CUS-HUM-FD')->value('id');

        foreach (D_SERVICES as $reservation => $service) {
            $reservationId = DB::table('booking_reservations')->where('code', $reservation)->value('id');
            DB::table('booking_reservation_services')->where('reservation_id', $reservationId)->update(['requires_assignment' => false]);
            DB::table('booking_reservation_services')->where('code', $service)->update(['product_id' => $productId, 'service_date' => D_DATE, 'service_time' => '04:30:00', 'requires_assignment' => true, 'service_kind' => 'tour']);
            DB::table('ops_orders')->where('reservation_id', $reservationId)->update(['deleted_at' => now()]);
            DB::table('crm_clients')->whereIn('id', DB::table('booking_reservations')->where('id', $reservationId)->select('client_id'))->update(['preferred_locale' => null]);
            DB::table('booking_passengers')->where('reservation_id', $reservationId)->update(['nationality' => 'Peruana', 'diet_notes' => null]);
            DB::table('booking_reservation_web_snapshots')->where('reservation_id', $reservationId)->update(['pickup_point' => null, 'pickup_address' => null]);
            DB::table('ops_rooming_lists')->where('reservation_id', $reservationId)->update(['deleted_at' => now()]);
        }
    });
}

function dOrders(): string
{
    dPrepare();
    actingAsSeed('U01');

    foreach (array_keys(D_SERVICES) as $reservation) {
        test()->postJson('/api/v1/ops/orders', ['reservation_code' => $reservation, 'coordinator_id' => (string) seedUser('U01')->getKey()], critical())->assertCreated();
    }

    return (string) dAssignment('RS-3441')->shared_code;
}

function dAssignment(string $service): object
{
    return withinTenant(tenantA(), fn () => DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->join('booking_reservation_services as s', 's.id', '=', 'a.reservation_service_id')
        ->leftJoin('ops_shared_departures as d', 'd.id', '=', 'a.shared_departure_id')
        ->whereNull('o.deleted_at')->where('s.code', $service)->first(['a.*', 'd.code as shared_code']));
}

function dPickup(string $service, ?string $point, ?string $time, ?string $address = null): array
{
    return test()->putJson('/api/v1/ops/assignments/'.dAssignment($service)->id.'/pickup', ['pickup_point' => $point, 'pickup_address' => $address, 'pickup_time' => $time], critical())->assertOk()->json('data');
}

function dAudit(array $where): bool
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where($where)->exists());
}

function dSheet(string $code): array
{
    return withinTenant(tenantA(), fn () => app(RouteSheet::class)->forDeparture((string) DB::table('ops_shared_departures')->where('code', $code)->value('id'))->data);
}

it('19 · un hotel con pasajeros de tres reservas aparece una sola vez, con las tres y su total', function () {
    $code = dOrders();
    expect($code)->toStartWith('SAL-');

    dPickup('RS-3441', 'Hotel Sacred Valley', '05:10', 'Av. Ferrocarril 123, Urubamba');
    dPickup('RS-3451', 'hotel  sacred valley', '05:15');
    dPickup('RS-35009', 'Hotel Sacred Valley', '05:10');
    dPickup('RS-3611', 'Casa Andina Plaza', '04:50');

    $sheet = dSheet($code);
    $stops = collect($sheet['stops']);
    $hotel = $stops->first(fn (array $stop): bool => strcasecmp($stop['point'], 'Hotel Sacred Valley') === 0);
    $pax = fn (string ...$services): int => (int) withinTenant(tenantA(), fn () => DB::table('booking_reservation_services')->whereIn('code', $services)->sum('pax'));

    expect($stops)->toHaveCount(2)
        ->and(collect($hotel['reservations'])->pluck('code')->all())->toBe(['RES-2026-000344', 'RES-2026-000345', 'RES-2026-000350'])
        ->and($hotel['time'])->toBe('05:10')
        ->and($hotel['address'])->toBe('Av. Ferrocarril 123, Urubamba')
        ->and($hotel['source'])->toBe('operaciones')
        ->and($hotel['pax'])->toBe($pax('RS-3441', 'RS-3451', 'RS-35009'))
        ->and($stops->first()['point'])->toBe('Casa Andina Plaza')
        ->and($sheet['total'])->toBe($pax(...array_values(D_SERVICES)))
        ->and($sheet['reservations'])->toBe(4);
});

it('19 · la lista de recojo va ordenada por hora de recojo', function () {
    $code = dOrders();
    dPickup('RS-3441', 'Hotel Sacred Valley', '05:10');
    dPickup('RS-3451', 'Tierra Viva Plaza', '04:40');
    dPickup('RS-35009', 'Casa Andina Plaza', '04:55');
    dPickup('RS-3611', 'Plaza de Armas', null);

    $stops = collect(dSheet($code)['stops']);

    expect($stops->pluck('point')->all())->toBe(['Plaza de Armas', 'Tierra Viva Plaza', 'Casa Andina Plaza', 'Hotel Sacred Valley'])
        ->and($stops->pluck('time')->all())->toBe(['04:30', '04:40', '04:55', '05:10']);
});

it('19 · operaciones genera e imprime la hoja de ruta de la salida, con cabecera operativa y auditada', function () {
    $code = dOrders();
    $this->putJson("/api/v1/ops/shared-departures/{$code}/resources", [
        'guide_id' => idOf('ops_guides', 'G01'),
        'driver_id' => idOf('ops_drivers', 'C01'),
        'vehicle_id' => (string) withinTenant(tenantA(), fn () => DB::table('ops_vehicles')->where('plate', 'X4F-821')->value('id')),
        'ack_warnings' => true,
    ])->assertOk();
    mergeTenantSetting('general', ['emergency_phone' => '+51 984 000 111']);

    $sheet = dSheet($code);
    expect($sheet['crew']['vehicle']['name'])->toContain('X4F-821')
        ->and($sheet['crew']['vehicle']['capacity'])->toBe(19)
        ->and($sheet['crew']['guide']['name'])->toBe('Wilber Condori Sutta')
        ->and($sheet['crew']['driver']['name'])->not->toBeEmpty()
        ->and($sheet['emergency'])->toBe('+51 984 000 111')
        ->and($sheet['run']['time'])->toBe('04:30')
        ->and($sheet['run']['date'])->toBe('8 de octubre de 2026');

    $pdf = $this->get("/api/v1/ops/shared-departures/{$code}/route-sheet", ['Accept' => 'application/pdf'])->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(substr((string) $pdf->getContent(), 0, 5))->toBe('%PDF-')
        ->and(dAudit(['entity' => 'Hoja de ruta', 'entity_id' => $code, 'action' => 'generar']))->toBeTrue();

    $meta = $this->getJson("/api/v1/ops/shared-departures/{$code}/route-sheet")->assertOk()->json('data');
    expect($meta['file_name'])->toBe("hoja-de-ruta-{$code}-".D_DATE.'.pdf');

    $fromAssignment = $this->getJson('/api/v1/ops/assignments/'.dAssignment('RS-3451')->id.'/route-sheet')->assertOk()->json('data');
    expect($fromAssignment['document_id'])->toBe($meta['document_id']);
});

it('19 · un servicio privado tiene su propia hoja de ruta y toma el hotel de esa noche', function () {
    dPrepare();
    actingAsSeed('U01');
    withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('code', 'CUS-HUM-FD')->update(['modality' => 'Privado']));
    test()->postJson('/api/v1/ops/orders', ['reservation_code' => 'RES-2026-000344', 'coordinator_id' => (string) seedUser('U01')->getKey()], critical())->assertCreated();
    $assignment = dAssignment('RS-3441');
    expect($assignment->shared_departure_id)->toBeNull();

    withinTenant(tenantA(), function (): void {
        $reservationId = DB::table('booking_reservations')->where('code', 'RES-2026-000344')->value('id');
        $lodging = DB::table('booking_reservation_services')->where('reservation_id', $reservationId)->where('code', '<>', 'RS-3441')->value('id');
        DB::table('booking_reservation_services')->where('id', $lodging)->update(['service_kind' => 'alojamiento', 'name' => 'Hotel Aranwa Sacred Valley', 'service_date' => '2026-10-06', 'nights' => 3, 'replaced_by_id' => null]);
    });

    $stops = withinTenant(tenantA(), fn () => app(PickupList::class)->forAssignment((string) $assignment->id));
    expect($stops)->toHaveCount(1)
        ->and($stops[0]['point'])->toBe('Hotel Aranwa Sacred Valley')
        ->and($stops[0]['source'])->toBe('hotel')
        ->and($stops[0]['time'])->toBe('04:30');

    $meta = $this->getJson("/api/v1/ops/assignments/{$assignment->id}/route-sheet")->assertOk()->json('data');
    $order = withinTenant(tenantA(), fn () => DB::table('ops_orders')->where('id', $assignment->order_id)->value('code'));
    expect($meta['file_name'])->toBe("hoja-de-ruta-{$order}-".D_DATE.'.pdf');
});

it('19 · marca la atención especial sin imprimir cuál es', function () {
    $code = dOrders();
    withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('id', DB::table('booking_passengers')->where('reservation_id', DB::table('booking_reservations')->where('code', 'RES-2026-000345')->value('id'))->orderBy('seq')->value('id'))->update(['diet_notes' => 'Celiaquía severa']));

    $sheet = dSheet($code);
    $flagged = collect($sheet['stops'])->flatMap(fn (array $stop): array => $stop['reservations'])->flatMap(fn (array $item): array => $item['passengers'])->where('attention', true);
    $html = withinTenant(tenantA(), fn () => app(RouteSheet::class)->forDeparture((string) DB::table('ops_shared_departures')->where('code', $code)->value('id'))->html());

    expect($flagged)->toHaveCount(1)
        ->and($sheet['attention'])->toBeTrue()
        ->and(json_encode($sheet, JSON_UNESCAPED_UNICODE))->not->toContain('Celiaquía')
        ->and($html)->not->toContain('Celiaquía')
        ->and($html)->toContain('Atención');
});

it('19 · el recojo se edita, se audita y vuelve a la regla automática al vaciarlo', function () {
    dOrders();
    $data = dPickup('RS-3441', 'Hotel Sacred Valley', '05:10');
    expect($data['resolved']['source'])->toBe('operaciones')
        ->and($data['pickup_time'])->toBe('05:10')
        ->and(dAudit(['entity' => 'Asignación', 'action' => 'editar_recojo', 'after_value' => 'Hotel Sacred Valley · 05:10']))->toBeTrue();

    $cleared = dPickup('RS-3441', null, null);
    expect($cleared['pickup_point'])->toBeNull()->and($cleared['resolved']['source'])->not->toBe('operaciones');

    $this->putJson('/api/v1/ops/assignments/'.dAssignment('RS-3441')->id.'/pickup', ['pickup_time' => '25:99'], critical())->assertUnprocessable();
    $this->putJson('/api/v1/ops/assignments/00000000-0000-0000-0000-000000000000/pickup', ['pickup_time' => '05:00'], critical())->assertNotFound();
});

it('19 · sin permiso de operaciones no se ve la hoja de ruta y otra agencia no la encuentra', function () {
    $code = dOrders();
    $assignment = dAssignment('RS-3441')->id;

    actingAsSeed('U03');
    $this->getJson("/api/v1/ops/shared-departures/{$code}/route-sheet")->assertForbidden()->assertJsonPath('required_permissions', ['operations.view']);
    $this->putJson("/api/v1/ops/assignments/{$assignment}/pickup", ['pickup_point' => 'X'], critical())->assertForbidden();

    actingAsTenantBAdmin();
    $this->getJson("/api/v1/ops/shared-departures/{$code}/route-sheet")->assertNotFound();
    $this->getJson("/api/v1/ops/assignments/{$assignment}/route-sheet")->assertNotFound();
});

it('19 · el guía ve en la app las reservas de la salida en el orden de recojo, y la orden muestra el recojo', function () {
    $code = dOrders();
    $this->putJson("/api/v1/ops/shared-departures/{$code}/resources", [
        'guide_id' => idOf('ops_guides', 'G01'),
        'driver_id' => idOf('ops_drivers', 'C01'),
        'vehicle_id' => (string) withinTenant(tenantA(), fn () => DB::table('ops_vehicles')->where('plate', 'X4F-821')->value('id')),
        'ack_warnings' => true,
    ])->assertOk();
    dPickup('RS-3451', 'Tierra Viva Plaza', '04:40');
    dPickup('RS-3441', 'Hotel Sacred Valley', '05:10');

    $order = withinTenant(tenantA(), fn () => DB::table('ops_orders')->where('id', dAssignment('RS-3451')->order_id)->value('code'));
    $detail = $this->getJson("/api/v1/ops/orders/{$order}")->assertOk()->json('data');
    expect($detail['assignments'][0]['pickup'])->toBe(['point' => 'Tierra Viva Plaza', 'address' => null, 'time' => '04:40']);

    $shared = $this->getJson("/api/v1/ops/shared-departures/{$code}")->assertOk()->json('data');
    $member = collect($shared['members'])->firstWhere('reservation.code', 'RES-2026-000344');
    expect($member['pickup']['point'])->toBe('Hotel Sacred Valley')->and($member['pickup']['resolved']['source'])->toBe('operaciones');

    actingAsSeed('U09');
    $boot = $this->getJson('/api/v1/mobile/operator/bootstrap')->assertOk()->json('data');
    $reservations = collect($boot['assignments'])->first(fn (array $assignment): bool => ($assignment['departure']['code'] ?? null) === $code)['departure']['reservations'];

    expect(array_column($reservations, 'reservation'))->toBe(['RES-2026-000350', 'RES-2026-000361', 'RES-2026-000345', 'RES-2026-000344'])
        ->and($reservations[2]['pickup'])->toBe(['point' => 'Tierra Viva Plaza', 'address' => null, 'time' => '04:40'])
        ->and($reservations[0]['pickup']['time'])->toBe('04:30');
});
