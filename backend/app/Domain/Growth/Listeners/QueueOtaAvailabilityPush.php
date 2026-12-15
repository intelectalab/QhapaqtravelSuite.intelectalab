<?php

declare(strict_types=1);

namespace App\Domain\Growth\Listeners;

use App\Domain\Booking\Events\BookingServiceCancelled;
use App\Domain\Booking\Events\ReservationCancelled;
use App\Domain\Booking\Events\ReservationConfirmed;
use App\Domain\Booking\Events\ReservationRescheduled;
use App\Domain\Growth\Jobs\PushOtaAvailability;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class QueueOtaAvailabilityPush
{
    public const EVENTS = [ReservationConfirmed::class, ReservationCancelled::class, ReservationRescheduled::class, BookingServiceCancelled::class];

    public function __construct(private readonly TenantContext $context) {}

    public function handle(ReservationConfirmed|ReservationCancelled|ReservationRescheduled|BookingServiceCancelled $event): void
    {
        $tenantId = $event instanceof ReservationConfirmed ? $event->tenantId : $this->context->id();

        if ($tenantId === null || $this->context->id() !== $tenantId) {
            return;
        }

        $products = DB::table('booking_reservation_services')->where('reservation_id', $event->reservationId)->whereNotNull('product_id')->distinct()->pluck('product_id')
            ->map(fn (mixed $id): string => (string) $id)->all();

        if ($products === []) {
            return;
        }

        $published = DB::table('channel_ota_product_mappings as m')->join('channel_ota_connections as c', 'c.id', '=', 'm.connection_id')
            ->whereIn('m.product_id', $products)->whereIn('m.status', ['activo', 'pendiente', 'error'])
            ->whereIn('c.status', ['conectado', 'error'])->where('c.sync_availability', true)
            ->distinct()->pluck('m.product_id')->map(fn (mixed $id): string => (string) $id)->all();

        if ($published !== []) {
            PushOtaAvailability::dispatch($tenantId, $published)->afterCommit();
        }
    }
}
