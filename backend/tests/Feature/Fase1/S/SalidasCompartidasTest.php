<?php

use App\Domain\Booking\Events\BookingServiceCancelled;
use App\Domain\Booking\Events\ReservationConfirmed;
use App\Domain\Operations\Listeners\SyncSharedDepartures;
use App\Domain\Operations\Support\SharedDepartures;
use App\Jobs\SharedDepartureMinimum;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/../../JobsCanales/JobsCanalesHelpers.php';

const S_DATE = '2026-10-08';

const S_SERVICES = ['RES-2026-000344' => 'RS-3441', 'RES-2026-000345' => 'RS-3451', 'RES-2026-000350' => 'RS-35009', 'RES-2026-000361' => 'RS-3611'];

beforeEach(function () {
    lockSeededBookings();
    freezeBusinessToday();
});

function sPrepare(array $services = S_SERVICES, string $time = '04:30:00', string $product = 'CUS-HUM-FD'): void
{
    withinTenant(tenantA(), function () use ($services, $time, $product): void {
        $productId = DB::table('catalog_products')->where('code', $product)->value('id');

        foreach ($services as $reservation => $service) {
            $reservationId = DB::table('booking_reservations')->where('code', $reservation)->value('id');
            DB::table('booking_reservation_services')->where('reservation_id', $reservationId)->update(['requires_assignment' => false]);
            DB::table('booking_reservation_services')->where('code', $service)->update(['product_id' => $productId, 'service_date' => S_DATE, 'service_time' => $time, 'requires_assignment' => true, 'service_kind' => 'tour']);
            DB::table('ops_orders')->where('reservation_id', $reservationId)->update(['deleted_at' => now()]);
            DB::table('crm_clients')->whereIn('id', DB::table('booking_reservations')->where('id', $reservationId)->select('client_id'))->update(['preferred_locale' => null]);
            DB::table('booking_passengers')->where('reservation_id', $reservationId)->update(['nationality' => 'Peruana']);
        }
    });
}

function sOrder(string $reservation): string
{
    actingAsSeed('U01');

    return (string) test()->postJson('/api/v1/ops/orders', ['reservation_code' => $reservation, 'coordinator_id' => (string) seedUser('U01')->getKey()], critical())->assertCreated()->json('data.code');
}

function sAssignment(string $service): object
{
    return withinTenant(tenantA(), fn () => DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->join('booking_reservation_services as s', 's.id', '=', 'a.reservation_service_id')
        ->leftJoin('ops_shared_departures as d', 'd.id', '=', 'a.shared_departure_id')
        ->whereNull('o.deleted_at')->where('s.code', $service)->first(['a.*', 'o.code as order_code', 'd.code as shared_departure_code']));
}

function sAudit(array $where): bool
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where($where)->exists());
}

function sDeparture(string $code): object
{
    return rowOf('ops_shared_departures', $code);
}

function sId(string $table, string $code, string $column = 'code'): string
{
    return (string) withinTenant(tenantA(), fn () => DB::table($table)->where($column, $code)->value('id'));
}

function sResources(string $vehicle = 'X4F-821', bool $ack = true): array
{
    return ['guide_id' => sId('ops_guides', 'G01'), 'driver_id' => sId('ops_drivers', 'C01'), 'vehicle_id' => sId('ops_vehicles', $vehicle, 'plate'), 'ack_warnings' => $ack];
}

function sFour(): string
{
    sPrepare();

    foreach (array_keys(S_SERVICES) as $reservation) {
        sOrder($reservation);
    }

    return (string) sAssignment('RS-3441')->shared_departure_code;
}

it('18 · cuatro reservas del mismo tour compartido forman una salida con un vehículo, un guía y una lista de pasajeros', function () {
    sPrepare();

    foreach (array_keys(S_SERVICES) as $reservation) {
        sOrder($reservation);
    }

    $assignments = collect(S_SERVICES)->map(fn (string $service): object => sAssignment($service));
    $departureIds = $assignments->pluck('shared_departure_id')->unique();
    expect($departureIds)->toHaveCount(1)->and($departureIds->first())->not->toBeNull();

    $departure = rowOf('ops_shared_departures', (string) $departureIds->first(), column: 'id');
    expect($departure->seats_taken)->toBe(18)->and($departure->status)->toBe('abierta')->and($departure->code)->toStartWith('SAL-2026-');

    $list = $this->getJson('/api/v1/ops/shared-departures')->assertOk()->json();
    $row = collect($list['data'])->firstWhere('code', $departure->code);
    expect($row['reservations'])->toBe(4)->and($row['seats_taken'])->toBe(18)->and($row['resource_status'])->toBe('pendiente');

    $assigned = $this->putJson("/api/v1/ops/shared-departures/{$departure->code}/resources", sResources())->assertOk()->json('data');
    expect($assigned['assignments'])->toBe(4);

    $rows = withinTenant(tenantA(), fn () => DB::table('ops_assignments')->where('shared_departure_id', $departure->id)->get(['guide_id', 'driver_id', 'vehicle_id', 'status']));
    expect($rows->pluck('vehicle_id')->unique()->all())->toBe([sId('ops_vehicles', 'X4F-821', 'plate')])
        ->and($rows->pluck('guide_id')->unique()->all())->toBe([sId('ops_guides', 'G01')])
        ->and($rows->pluck('status')->unique()->all())->toBe(['asignada'])
        ->and(sDeparture($departure->code)->capacity)->toBe(19);

    $detail = $this->getJson("/api/v1/ops/shared-departures/{$departure->code}")->assertOk()->json('data');
    $expected = withinTenant(tenantA(), fn () => DB::table('booking_passengers as p')->join('booking_reservations as r', 'r.id', '=', 'p.reservation_id')->whereIn('r.code', array_keys(S_SERVICES))->count());
    expect($detail['roster'])->toHaveCount($expected)
        ->and(collect($detail['roster'])->pluck('reservation')->unique()->sort()->values()->all())->toBe(array_keys(S_SERVICES))
        ->and($detail['members'])->toHaveCount(4)
        ->and($detail['vehicle']['name'])->toContain('X4F-821')
        ->and($detail['guide']['name'])->toBe('Wilber Condori Sutta')
        ->and(sAudit(['entity' => 'Salida compartida', 'entity_id' => $departure->code, 'action' => 'asignar']))->toBeTrue();
});

it('18 · el guía ve en la app una sola salida con los pasajeros de las cuatro reservas', function () {
    $code = sFour();
    $this->putJson("/api/v1/ops/shared-departures/{$code}/resources", sResources())->assertOk();

    actingAsSeed('U09');
    $boot = $this->getJson('/api/v1/mobile/operator/bootstrap')->assertOk()->json('data');
    $shared = collect($boot['assignments'])->filter(fn (array $assignment): bool => ($assignment['departure']['code'] ?? null) === $code)->values();

    expect($shared)->toHaveCount(4)
        ->and($shared->pluck('departure.code')->unique()->all())->toBe([$code])
        ->and($shared->first()['departure']['passengers'])->toBe(18)
        ->and($shared->first()['departure']['reservations'])->toHaveCount(4)
        ->and(collect($shared->first()['departure']['reservations'])->every(fn (array $item): bool => $item['mine']))->toBeTrue()
        ->and($shared->flatMap(fn (array $assignment): array => $assignment['passengers'])->count())->toBe(withinTenant(tenantA(), fn () => DB::table('booking_passengers as p')->join('booking_reservations as r', 'r.id', '=', 'p.reservation_id')->whereIn('r.code', array_keys(S_SERVICES))->count()));
});

it('18 · la rentabilidad de cada reserva refleja su parte del costo compartido según sus pasajeros', function () {
    $code = sFour();
    $before = collect($this->getJson('/api/v1/finance/profitability/reservations?page[size]=100')->assertOk()->json('data'))->keyBy('code');

    $this->patchJson("/api/v1/ops/shared-departures/{$code}", ['shared_cost' => '1800.00', 'cost_currency' => 'PEN'])->assertOk();
    $after = collect($this->getJson('/api/v1/finance/profitability/reservations?page[size]=100')->assertOk()->json('data'))->keyBy('code');

    expect($after['RES-2026-000345']['shared_cost_pen'])->toEqual(800)
        ->and($after['RES-2026-000344']['shared_cost_pen'])->toEqual(400)
        ->and($after['RES-2026-000361']['shared_cost_pen'])->toEqual(200)
        ->and(round($after['RES-2026-000345']['cost_pen'] - $before['RES-2026-000345']['cost_pen'], 2))->toEqual(800)
        ->and(round($after['RES-2026-000361']['margin_pen'] - $before['RES-2026-000361']['margin_pen'], 2))->toEqual(-200);

    $detail = $this->getJson("/api/v1/ops/shared-departures/{$code}")->assertOk()->json('data');
    expect(collect($detail['members'])->firstWhere('reservation.code', 'RES-2026-000345')['cost_share'])->toEqual(800);
});

it('18 · un servicio privado se comporta igual que hoy: sin salida y con el bloqueo de plazas de siempre', function () {
    sPrepare(['RES-2026-000345' => 'RS-3451'], product: 'CUS-TRF-APT');
    sOrder('RES-2026-000345');
    $assignment = sAssignment('RS-3451');

    expect($assignment->shared_departure_id)->toBeNull()
        ->and(withinTenant(tenantA(), fn () => DB::table('ops_shared_departures')->where('service_date', S_DATE)->count()))->toBe(0);

    expect($this->putJson("/api/v1/ops/assignments/{$assignment->id}/resources", ['vehicle_id' => sId('ops_vehicles', 'X2B-448', 'plate'), 'ack_warnings' => true, 'lock_version' => $assignment->lock_version]))->toBeApiError(409, 'OPS-BR-21');
    $this->putJson("/api/v1/ops/assignments/{$assignment->id}/resources", ['guide_id' => sId('ops_guides', 'G01'), 'vehicle_id' => sId('ops_vehicles', 'X4G-310', 'plate'), 'ack_warnings' => true, 'lock_version' => $assignment->lock_version])->assertOk();
    expect(rowOf('ops_assignments', $assignment->id, column: 'id')->status)->toBe('asignada');
});

it('18 · el aforo avisa sin bloquear y ofrece dividir o un vehículo mayor', function () {
    $code = sFour();

    $warned = $this->putJson("/api/v1/ops/shared-departures/{$code}/resources", sResources('X4G-310', ack: false));
    expect($warned)->toBeApiError(422, 'OPS-BR-28');
    expect(json_encode($warned->json(), JSON_UNESCAPED_UNICODE))->toContain('Aforo')->toContain('X3Z-775');

    $preview = $this->postJson("/api/v1/ops/shared-departures/{$code}/validate", sResources('X4G-310'))->assertOk()->json('data');
    expect($preview['offers']['split'])->toBeTrue()
        ->and(collect($preview['offers']['vehicles'])->pluck('capacity')->every(fn (int $capacity): bool => $capacity >= 18))->toBeTrue();

    $this->putJson("/api/v1/ops/shared-departures/{$code}/resources", sResources('X4G-310'))->assertOk();
    $row = collect($this->getJson('/api/v1/ops/shared-departures')->json('data'))->firstWhere('code', $code);
    expect($row['over_capacity'])->toBeTrue()->and($row['capacity'])->toBe(15);
});

it('18 · al confirmar una reserva el sistema busca la salida abierta y, si no tiene aforo, crea otra', function () {
    sPrepare();
    sOrder('RES-2026-000345');
    $first = sAssignment('RS-3451');
    withinTenant(tenantA(), fn () => DB::table('ops_shared_departures')->where('id', $first->shared_departure_id)->update(['capacity' => 10]));

    mergeTenantSetting('operations', ['shared_auto_join' => false]);
    sOrder('RES-2026-000344');
    sOrder('RES-2026-000361');
    expect(sAssignment('RS-3441')->shared_departure_id)->toBeNull();

    mergeTenantSetting('operations', ['shared_auto_join' => true]);
    expect(Event::getRawListeners()[ReservationConfirmed::class] ?? [])->toContain(SyncSharedDepartures::class);

    foreach (['RES-2026-000344', 'RES-2026-000361'] as $code) {
        $reservation = reservationRow($code);
        app(SyncSharedDepartures::class)->handle(new ReservationConfirmed((string) tenantA()->getKey(), (string) $reservation->id, (string) $reservation->code));
    }

    $joined = sAssignment('RS-3611');
    $overflow = sAssignment('RS-3441');
    expect($joined->shared_departure_id)->toBe($first->shared_departure_id)
        ->and($overflow->shared_departure_id)->not->toBeNull()->not->toBe($first->shared_departure_id)
        ->and(rowOf('ops_shared_departures', (string) $first->shared_departure_id, column: 'id')->seats_taken)->toBe(10)
        ->and(rowOf('ops_shared_departures', (string) $overflow->shared_departure_id, column: 'id')->seats_taken)->toBe(4);
});

it('18 · operaciones divide la salida, desengancha una reserva como privada y la mueve a otra salida', function () {
    $code = sFour();
    $this->putJson("/api/v1/ops/shared-departures/{$code}/resources", sResources())->assertOk();
    $moved = sAssignment('RS-3451');

    $new = $this->postJson("/api/v1/ops/shared-departures/{$code}/split", ['assignment_ids' => [$moved->id]])->assertCreated()->json('data.code');
    expect(sDeparture($code)->seats_taken)->toBe(10)
        ->and(sDeparture($new)->seats_taken)->toBe(8)
        ->and(sAssignment('RS-3451')->guide_id)->toBeNull()
        ->and(sAssignment('RS-3451')->status)->toBe('pendiente');

    $private = sAssignment('RS-3611');
    $this->putJson("/api/v1/ops/assignments/{$private->id}/shared-departure", ['departure' => null])->assertOk()->assertJsonPath('data.departure', null);
    $after = sAssignment('RS-3611');
    expect($after->shared_departure_id)->toBeNull()->and($after->shared_detached_at)->not->toBeNull()->and($after->status)->toBe('pendiente')
        ->and(sDeparture($code)->seats_taken)->toBe(8);

    withinTenant(tenantA(), fn () => app(SharedDepartures::class)->syncReservation((string) reservationRow('RES-2026-000361')->id));
    expect(sAssignment('RS-3611')->shared_departure_id)->toBeNull();

    $this->putJson("/api/v1/ops/assignments/{$private->id}/shared-departure", ['departure' => $new])->assertOk()->assertJsonPath('data.departure', $new);
    expect(sAssignment('RS-3611')->shared_departure_id)->toBe(sDeparture($new)->id)
        ->and(sDeparture($new)->seats_taken)->toBe(10)
        ->and(sAudit(['entity' => 'Salida compartida', 'entity_id' => $code, 'action' => 'desenganchar']))->toBeTrue()
        ->and(sAudit(['entity' => 'Salida compartida', 'entity_id' => $code, 'action' => 'dividir']))->toBeTrue();

    withinTenant(tenantA(), fn () => DB::table('ops_shared_departures')->where('code', $code)->update(['capacity' => 9]));
    expect($this->putJson("/api/v1/ops/assignments/{$private->id}/shared-departure", ['departure' => $code]))->toBeApiError(422, 'OPS-BR-28');
    $this->putJson("/api/v1/ops/assignments/{$private->id}/shared-departure", ['departure' => $code, 'ack_warnings' => true])->assertOk();
    expect(sDeparture($code)->seats_taken)->toBe(10)->and(sDeparture($new)->seats_taken)->toBe(8);
});

it('18 · la asignación de una salida hereda los recursos y liberarla desde el servicio libera toda la salida', function () {
    $code = sFour();
    $one = sAssignment('RS-3441');

    $this->putJson("/api/v1/ops/assignments/{$one->id}/resources", [...sResources(), 'lock_version' => $one->lock_version])->assertOk()->assertJsonPath('data.departure', $code);
    expect(sAssignment('RS-3611')->guide_id)->toBe(sId('ops_guides', 'G01'))->and(sDeparture($code)->guide_id)->toBe(sId('ops_guides', 'G01'));

    $this->postJson("/api/v1/ops/shared-departures/{$code}/confirm")->assertOk()->assertJsonPath('data.confirmed', 4);
    expect(sAssignment('RS-3451')->status)->toBe('confirmada');

    $this->postJson("/api/v1/ops/assignments/{$one->id}/release", ['lock_version' => sAssignment('RS-3441')->lock_version])->assertOk();
    expect(sAssignment('RS-3611')->guide_id)->toBeNull()->and(sAssignment('RS-3611')->status)->toBe('pendiente')->and(sDeparture($code)->vehicle_id)->toBeNull();
});

it('18 · el idioma separa el grupo en inglés del grupo en español, y se puede apagar', function () {
    sPrepare(['RES-2026-000344' => 'RS-3441', 'RES-2026-000345' => 'RS-3451']);
    withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('reservation_id', reservationRow('RES-2026-000344')->id)->update(['nationality' => 'Estadounidense']));

    sOrder('RES-2026-000344');
    sOrder('RES-2026-000345');
    $english = sAssignment('RS-3441');
    $spanish = sAssignment('RS-3451');

    expect($english->shared_departure_id)->not->toBe($spanish->shared_departure_id)
        ->and(rowOf('ops_shared_departures', (string) $english->shared_departure_id, column: 'id')->language)->toBe('EN')
        ->and(rowOf('ops_shared_departures', (string) $spanish->shared_departure_id, column: 'id')->language)->toBe('ES');

    sPrepare(['RES-2026-000350' => 'RS-35009', 'RES-2026-000361' => 'RS-3611'], '09:00:00');
    withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('reservation_id', reservationRow('RES-2026-000350')->id)->update(['nationality' => 'Alemana']));
    mergeTenantSetting('operations', ['shared_split_language' => false]);
    sOrder('RES-2026-000350');
    sOrder('RES-2026-000361');
    expect(sAssignment('RS-35009')->shared_departure_id)->toBe(sAssignment('RS-3611')->shared_departure_id);
});

it('18 · la conformación toma un candado por producto, fecha, hora e idioma para que dos confirmaciones no creen dos salidas', function () {
    sPrepare(['RES-2026-000344' => 'RS-3441']);
    mergeTenantSetting('operations', ['shared_auto_join' => false]);
    sOrder('RES-2026-000344');
    mergeTenantSetting('operations', ['shared_auto_join' => true]);
    $assignment = (string) sAssignment('RS-3441')->id;
    $key = withinTenant(tenantA(), fn () => app(SharedDepartures::class)->lockKey((string) DB::table('catalog_products')->where('code', 'CUS-HUM-FD')->value('id'), 'tour', S_DATE, '04:30:00', 'ES'));
    config(['database.connections.pgsql_probe' => config('database.connections.pgsql_owner')]);
    $probe = DB::connection('pgsql_probe');
    $probe->select('select pg_advisory_lock(hashtext(?))', [$key]);

    try {
        $blocked = fn () => withinTenant(tenantA(), function () use ($assignment): ?string {
            DB::statement("set local lock_timeout = '300ms'");

            return app(SharedDepartures::class)->attach($assignment);
        });
        expect($blocked)->toThrow(QueryException::class);
    } finally {
        $probe->select('select pg_advisory_unlock_all()');
        DB::purge('pgsql_probe');
    }

    expect(withinTenant(tenantA(), fn () => app(SharedDepartures::class)->attach($assignment)))->toStartWith('SAL-2026-')
        ->and(withinTenant(tenantA(), fn () => DB::table('ops_shared_departures')->where('service_date', S_DATE)->count()))->toBe(1);
});

it('18 · cancelar el servicio de una reserva la saca de la salida y recalcula el aforo', function () {
    $code = sFour();
    $service = serviceRow('RS-3451');
    withinTenant(tenantA(), function () use ($service): void {
        DB::table('booking_reservation_services')->where('id', $service->id)->update(['status' => 'cancelado']);
        event(new BookingServiceCancelled((string) $service->reservation_id, (string) $service->id));
    });

    expect(sAssignment('RS-3451')->shared_departure_id)->toBeNull()->and(sDeparture($code)->seats_taken)->toBe(10);
});

it('18 · la salida que no llega al mínimo avisa a operaciones una vez en la fecha de corte', function () {
    $code = sFour();
    $this->patchJson("/api/v1/ops/shared-departures/{$code}", ['min_pax' => 20])->assertOk();
    withinTenant(tenantA(), fn () => DB::table('ops_shared_departures')->where('code', $code)->update(['service_date' => '2026-09-30', 'service_time' => '08:00:00']));

    $run = canalesJobRun(new SharedDepartureMinimum);
    $id = sDeparture($code)->id;
    $sent = canalesNotices(SharedDepartureMinimum::EVENT, (string) $id);
    canalesJobRun(new SharedDepartureMinimum);

    expect($run->result)->toContain('1 salida compartida sin mínimo')
        ->and($sent)->toBeGreaterThan(0)
        ->and(canalesNotices(SharedDepartureMinimum::EVENT, (string) $id))->toBe($sent);
});

it('18 · editar la salida audita cada campo y cerrarla impide nuevos enganches automáticos', function () {
    sPrepare(['RES-2026-000344' => 'RS-3441', 'RES-2026-000345' => 'RS-3451']);
    sOrder('RES-2026-000344');
    $code = (string) sAssignment('RS-3441')->shared_departure_code;

    $this->patchJson("/api/v1/ops/shared-departures/{$code}", ['meeting_point' => 'Plaza de Armas, pileta', 'status' => 'cerrada'])->assertOk();
    expect(sDeparture($code)->meeting_point)->toBe('Plaza de Armas, pileta')
        ->and(sAudit(['entity' => 'Salida compartida', 'entity_id' => $code, 'action' => 'cerrar']))->toBeTrue();

    sOrder('RES-2026-000345');
    expect(sAssignment('RS-3451')->shared_departure_id)->not->toBe(sDeparture($code)->id);

    $this->patchJson("/api/v1/ops/shared-departures/{$code}", ['min_pax' => 0])->assertStatus(422)->assertJsonValidationErrors('min_pax');
});

it('18 · otra agencia no ve ni toca las salidas compartidas', function () {
    $code = sFour();
    actingAsTenantBAdmin();

    $this->getJson("/api/v1/ops/shared-departures/{$code}")->assertNotFound();
    expect(json_encode($this->getJson('/api/v1/ops/shared-departures')->assertOk()->json()))->not->toContain($code);
    $this->putJson("/api/v1/ops/shared-departures/{$code}/resources", sResources())->assertNotFound();
});

it('18 · con permiso de solo lectura no se asignan recursos a la salida', function () {
    $code = sFour();
    actingAsSeed('U09');

    expect($this->putJson("/api/v1/ops/shared-departures/{$code}/resources", sResources()))->toBeApiError(403);
});
