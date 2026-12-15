<?php

use App\Domain\Catalog\Support\DepartureSeats;
use Illuminate\Support\Facades\DB;

function f4tDeparture(): object
{
    return DB::table('catalog_product_departures')->where('status', 'abierta')->whereColumn('sold', '<', 'capacity')->orderBy('id')->first(['id', 'capacity', 'sold', 'status', 'lock_version']);
}

it('toma y libera cupos con valores enlazados y cambia el estado al llenarse o liberarse', function () {
    withinTenant(tenantA(), function () {
        $departure = f4tDeparture();
        $actor = (string) seedUser('U05')->id;
        $free = (int) $departure->capacity - (int) $departure->sold;

        expect(DepartureSeats::take((string) $departure->id, $free, $actor))->toBe(1);
        $full = DB::table('catalog_product_departures')->where('id', $departure->id)->first(['sold', 'status', 'updated_by', 'lock_version']);
        expect((int) $full->sold)->toBe((int) $departure->capacity)
            ->and($full->status)->toBe('completa')
            ->and((string) $full->updated_by)->toBe($actor)
            ->and((int) $full->lock_version)->toBeGreaterThan((int) $departure->lock_version);

        DepartureSeats::release((string) $departure->id, $free + 500);
        $released = DB::table('catalog_product_departures')->where('id', $departure->id)->first(['sold', 'status', 'updated_by']);
        expect((int) $released->sold)->toBe(0)
            ->and($released->status)->toBe('abierta')
            ->and((string) $released->updated_by)->toBe($actor);
    });
});

it('ninguna actualización de cupo, total o contador interpola una variable en la cadena SQL', function (string $file) {
    $source = file_get_contents(base_path($file));

    expect(preg_match_all('/(?:DB::raw|->raw|Raw)\(\s*"[^"]*\{?\$[a-zA-Z_]/', $source))->toBe(0)
        ->and(preg_match_all('/(?:DB::raw|->raw|Raw)\(\s*\'[^\']*\'\s*\.\s*\$/', $source))->toBe(0);
})->with([
    'app/Domain/Booking/Support/ReservationAssembler.php',
    'app/Domain/Booking/Actions/ReservationChanges.php',
    'app/Domain/Booking/Actions/ReservationLifecycle.php',
    'app/Domain/Booking/Actions/ReservationReschedule.php',
    'app/Domain/Booking/Actions/ReservationPartialCancel.php',
    'app/Domain/Booking/Actions/ReservationWorkflow.php',
    'app/Domain/B2bPortal/Actions/B2bBooking.php',
    'app/Domain/Channels/Support/EcommerceOrderRelease.php',
    'app/Domain/Admin/Actions/ManageSubscription.php',
    'app/Domain/Marketing/Actions/AutomationWorkflow.php',
    'app/Domain/Catalog/Support/DepartureSeats.php',
]);
