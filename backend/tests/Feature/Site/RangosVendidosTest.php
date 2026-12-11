<?php

use App\Domain\Booking\Inventory\DatabaseInventoryReader;
use App\Domain\Booking\Rules\RuleResolver;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
    withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('ref', 'PRD-011')->update(['booking_advance_min_days' => 0]));
});

function rangosDias(string $query = 'seats=2'): array
{
    $data = test()->getJson("/api/v1/public/products/PRD-011/availability?month=2026-10&{$query}", siteOf())->assertOk()->json('data');

    return collect($data['days'])->keyBy('date')->all();
}

function rangosVender(string $reservation, string $date, int $pax, int $lines): void
{
    withinTenant(tenantA(), function () use ($reservation, $date, $pax, $lines) {
        $reservationId = DB::table('booking_reservations')->where('code', $reservation)->value('id');
        $productId = DB::table('catalog_products')->where('ref', 'PRD-011')->value('id');
        for ($i = 1; $i <= $lines; $i++) {
            DB::table('booking_reservation_services')->insert([
                'reservation_id' => $reservationId, 'product_id' => $productId, 'code' => 'RS-T'.substr($date, 5, 2).substr($date, 8, 2).substr($reservation, -3).$i, 'name' => "Servicio {$i}",
                'service_date' => $date, 'status' => 'pendiente', 'currency' => 'USD', 'pax' => $pax,
            ]);
        }
    });
}

function rangosRegla(bool $on): void
{
    withinTenant(tenantA(), function () use ($on) {
        DB::table('sys_booking_rules')->where('code', 'R-AVAIL-RANGES')->update(['enabled' => $on]);
        RuleResolver::invalidate((string) tenantA()->getKey());
    });
}

it('esp. 16: el cupo de un producto por rangos es capacidad menos vendidos menos bloqueos, una vez por reserva y día', function () {
    $days = rangosDias();

    expect($days['2026-10-02'])->toMatchArray(['status' => 'disponible', 'left' => 12])
        ->and($days['2026-10-10'])->toMatchArray(['status' => 'disponible', 'left' => 8])
        ->and($days['2026-10-14'])->toMatchArray(['status' => 'disponible', 'left' => 8])
        ->and($days['2026-10-08'])->toMatchArray(['status' => 'cerrado', 'left' => 0])
        ->and($days['2026-10-01'])->toMatchArray(['status' => 'no_opera', 'left' => 0]);

    $productId = (string) withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('ref', 'PRD-011')->value('id'));
    expect(withinTenant(tenantA(), fn () => app(DatabaseInventoryReader::class)->soldOn($productId, '2026-10-10')))->toBe(4);
});

it('esp. 16: varias líneas de la misma reserva cuentan una vez y otra reserva suma sus pasajeros', function () {
    rangosVender('RES-2026-000361', '2026-10-12', 2, 3);

    expect(rangosDias()['2026-10-12'])->toMatchArray(['status' => 'disponible', 'left' => 6]);
});

it('esp. 16: sin cupos el día queda agotado y con menos cupos que asientos queda sin cupo', function () {
    rangosVender('RES-2026-000361', '2026-10-13', 8, 2);

    expect(rangosDias()['2026-10-13'])->toMatchArray(['status' => 'agotado', 'left' => 0])
        ->and(rangosDias('seats=9')['2026-10-10'])->toMatchArray(['status' => 'sin_cupo', 'left' => 8])
        ->and(rangosDias('pax=9')['2026-10-05'])->toMatchArray(['status' => 'disponible', 'left' => 12]);
});

it('esp. 16: los servicios cancelados no ocupan cupo', function () {
    withinTenant(tenantA(), fn () => DB::table('booking_reservation_services')->where('service_date', '2026-10-10')
        ->whereIn('reservation_id', DB::table('booking_reservations')->where('code', 'RES-2026-000350')->select('id'))->update(['status' => 'cancelado']));

    expect(rangosDias()['2026-10-10'])->toMatchArray(['status' => 'disponible', 'left' => 12]);
});

it('esp. 15 R-AVAIL-RANGES: la disponibilidad pública y la ficha traen el resumen de rangos con su código, y sin la regla no lo traen', function () {
    $data = $this->getJson('/api/v1/public/products/PRD-011/availability?month=2026-10', siteOf())->assertOk()->json('data');
    $slug = (string) withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('ref', 'PRD-011')->value('slug'));

    expect(collect($data['ranges_summary'])->pluck('code')->take(3)->all())->toBe(['RG-1101', 'RG-1102', 'RG-1103'])
        ->and($data['ranges_summary'][1])->toMatchArray(['from' => '2026-10-07', 'to' => '2026-10-09', 'status' => 'cerrado'])
        ->and(collect($this->getJson("/api/v1/public/products/{$slug}", siteOf())->assertOk()->json('data.ranges'))->pluck('code'))->toContain('RG-1101');

    rangosRegla(false);

    expect($this->getJson('/api/v1/public/products/PRD-011/availability?month=2026-10', siteOf())->assertOk()->json('data.ranges_summary'))->toBe([])
        ->and($this->getJson("/api/v1/public/products/{$slug}", siteOf())->assertOk()->json('data.ranges'))->toBe([]);
});
