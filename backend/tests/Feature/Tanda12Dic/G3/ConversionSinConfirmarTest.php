<?php

use App\Domain\Booking\Events\ReservationConfirmed;
use App\Domain\Booking\Support\ConversionStatus;
use App\Domain\Booking\Support\ReservationConfirmation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

function g3Confirmations(string $reservationId): int
{
    return withinTenant(tenantA(), fn () => DB::table('sys_outbox')->where('aggregate_type', 'booking_reservation')->where('aggregate_id', $reservationId)->where('event', 'ReservationConfirmed')->count());
}

function g3ConvertPendingSupplier(): object
{
    Queue::fake();
    Event::fake([ReservationConfirmed::class]);
    app()->instance(ConversionStatus::class, new class
    {
        public function forReservation(string $reservationId): string
        {
            return ConversionStatus::SUPPLIER;
        }
    });
    $quote = approvedQuote('COT-2026-00188');
    actingAsSeed('U03');

    $code = test()->postJson("/api/v1/quotes/{$quote->code}/convert", [], critical((int) $quote->lock_version, idem('g3conv')))->assertCreated()->json('data.code');

    return rowOf('booking_reservations', $code);
}

it('con «Pendiente de proveedor» la conversión no anuncia reservation.confirmed', function () {
    $reservation = g3ConvertPendingSupplier();
    $events = withinTenant(tenantA(), fn () => DB::table('sys_outbox')->where('aggregate_id', $reservation->id)->orderBy('event')->pluck('event')->all());

    expect($reservation->status)->toBe('pendiente_proveedor')
        ->and($events)->toBe(['QuoteConverted', 'ReservationCreated']);
    Event::assertNotDispatched(ReservationConfirmed::class);
});

it('la reserva pendiente de proveedor anuncia la confirmación una sola vez cuando pasa a confirmada', function () {
    $reservation = g3ConvertPendingSupplier();
    withinTenant(tenantA(), fn () => DB::table('booking_reservation_services')->where('reservation_id', $reservation->id)->whereIn('status', ['pendiente', 'solicitado'])->update(['status' => 'confirmado', 'confirmation_code' => 'PROV-G3-01']));
    actingAsSeed('U01');

    $this->postJson("/api/v1/reservations/{$reservation->code}/confirm", [], critical(reservationLock($reservation->code)))->assertOk();

    expect(rowOf('booking_reservations', $reservation->code)->status)->toBe('confirmada')
        ->and(g3Confirmations($reservation->id))->toBe(1)
        ->and(withinTenant(tenantA(), fn () => app(ReservationConfirmation::class)->announce($reservation->id, $reservation->code)))->toBeFalse()
        ->and(g3Confirmations($reservation->id))->toBe(1);
    Event::assertDispatchedTimes(ReservationConfirmed::class, 1);
});

it('por defecto la reserva convertida nace confirmada y anuncia la confirmación una vez', function () {
    Queue::fake();
    Event::fake([ReservationConfirmed::class]);
    $quote = approvedQuote('COT-2026-00188');
    actingAsSeed('U03');

    $code = $this->postJson("/api/v1/quotes/{$quote->code}/convert", [], critical((int) $quote->lock_version, idem('g3conv')))->assertCreated()->json('data.code');
    $reservation = rowOf('booking_reservations', $code);

    expect($reservation->status)->toBe('confirmada')
        ->and(g3Confirmations($reservation->id))->toBe(1);
    Event::assertDispatchedTimes(ReservationConfirmed::class, 1);
});
