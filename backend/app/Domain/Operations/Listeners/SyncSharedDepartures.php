<?php

declare(strict_types=1);

namespace App\Domain\Operations\Listeners;

use App\Domain\Booking\Events\BookingServiceCancelled;
use App\Domain\Booking\Events\ReservationCancelled;
use App\Domain\Booking\Events\ReservationConfirmed;
use App\Domain\Booking\Events\ReservationRescheduled;
use App\Domain\Iam\Models\User;
use App\Domain\Operations\Support\SharedDepartures;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;

final class SyncSharedDepartures
{
    public const EVENTS = [ReservationConfirmed::class, ReservationCancelled::class, BookingServiceCancelled::class, ReservationRescheduled::class];

    public function __construct(private readonly SharedDepartures $departures) {}

    public function handle(ReservationConfirmed|ReservationCancelled|BookingServiceCancelled|ReservationRescheduled $event): void
    {
        if (! $event instanceof ReservationConfirmed) {
            $this->departures->syncReservation($event->reservationId);

            return;
        }

        $context = app(TenantContext::class);
        $previous = $context->id();

        try {
            app(TenantDatabase::class)->run($event->tenantId, function () use ($event): void {
                $actor = $event->actorId === null ? null : User::query()->find($event->actorId);
                $this->departures->syncReservation($event->reservationId, $actor instanceof User ? $actor : null);
            });
        } finally {
            $previous === null ? $context->clear() : $context->set($previous);
        }
    }
}
