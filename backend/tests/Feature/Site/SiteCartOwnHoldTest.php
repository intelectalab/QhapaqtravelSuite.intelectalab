<?php

use App\Domain\Booking\Inventory\DatabaseInventoryReader;
use App\Domain\Site\Support\SiteAvailability;
use App\Domain\Site\Support\SiteCatalog;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->withoutMiddleware(ThrottleRequests::class));

function ownHoldDate(string $slug, int $travelers): string
{
    foreach (['2026-10', '2026-11', '2026-12', '2027-01'] as $month) {
        foreach (test()->getJson("/api/v1/public/products/{$slug}/calendar?mes={$month}&viajeros={$travelers}", siteOf())->assertOk()->json('data.days') as $day) {
            if ($day['sellable'] && $day['spots'] !== null) {
                return $day['date'];
            }
        }
    }

    throw new RuntimeException('Sin fechas con cupo controlado.');
}

function freshSite(): void
{
    app()->forgetInstance(SiteAvailability::class);
    app()->forgetInstance(SiteCatalog::class);
    app()->forgetScopedInstances();
}

function leaveSeats(string $code, string $date, int $seats): void
{
    withinTenant(tenantA(), function () use ($code, $date, $seats): void {
        $id = DB::table('catalog_products')->where('code', $code)->value('id');
        $departure = DB::table('catalog_product_departures')->where('product_id', $id)->where('departure_date', $date)->first();
        $holds = DB::table('catalog_availability_holds')->where('status', 'hold');

        if ($departure !== null) {
            $holds->where('departure_id', $departure->id)->update(['status' => 'liberada']);
            DB::table('catalog_product_departures')->where('id', $departure->id)->update(['capacity' => $departure->sold + $seats]);

            return;
        }

        $holds->where('product_id', $id)->where('service_date', $date)->update(['status' => 'liberada']);
        $sold = app(DatabaseInventoryReader::class)->soldBetween([$id], $date, $date)["{$id}|{$date}"] ?? 0;
        DB::table('catalog_availability_ranges')->where('product_id', $id)->where('date_from', '<=', $date)->where('date_to', '>=', $date)->update(['capacity_per_day' => $sold + $seats]);
    });
}

it('el bloqueo del propio carrito no le quita cupo al cliente', function (string $code) {
    $slug = (string) withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('code', $code)->value('slug'));
    $date = ownHoldDate($slug, 2);
    leaveSeats($code, $date, 3);
    freshSite();

    $token = (string) $this->postJson('/api/v1/public/carts/current/items', ['product' => $slug, 'date' => $date, 'adults' => 2], siteOf(extra: critical()))->assertCreated()->json('data.token');
    freshSite();
    $line = $this->withCredentials()->withUnencryptedCookie('ah_cart', $token)->getJson('/api/v1/public/carts/current', siteOf())->assertOk()->json('data.items.0');

    expect($line['error'])->toBeNull()
        ->and($line['quote'])->not->toBeNull()
        ->and($line['hold']['status'])->toBe('hold');

    freshSite();
    $this->unencryptedCookies = [];
    $this->postJson('/api/v1/public/carts/current/items', ['product' => $slug, 'date' => $date, 'adults' => 2], siteOf(extra: critical()))
        ->assertStatus(422);
})->with(['con salidas' => 'CUS-PKG-5D4N', 'con rangos' => 'PER-CIR-10D']);
