<?php

declare(strict_types=1);

namespace App\Domain\Growth\Listeners;

use App\Domain\Booking\Events\BookingServiceCancelled;
use App\Domain\Booking\Events\ReservationCancelled;
use App\Domain\Booking\Events\ReservationConfirmed;
use App\Domain\Booking\Events\ReservationCreated;
use App\Domain\Booking\Events\ReservationRescheduled;
use App\Domain\Growth\Jobs\PushOtaAvailability;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Illuminate\Support\Facades\DB;

final class QueueOtaAvailabilityPush
{
    public const EVENTS = [ReservationCreated::class, ReservationConfirmed::class, ReservationCancelled::class, ReservationRescheduled::class, BookingServiceCancelled::class];

    public function __construct(private readonly TenantContext $context, private readonly TenantDatabase $tenantDb) {}

    public function handle(ReservationCreated|ReservationConfirmed|ReservationCancelled|ReservationRescheduled|BookingServiceCancelled $event): void
    {
        $current = $this->context->id();
        $tenantId = $event instanceof ReservationCreated || $event instanceof ReservationConfirmed ? $event->tenantId : $current;

        if ($tenantId === null || ($current !== null && $current !== $tenantId)) {
            return;
        }

        try {
            $published = $current === null
                ? $this->tenantDb->run($tenantId, fn (): array => $this->published($event->reservationId))
                : $this->published($event->reservationId);
        } finally {
            if ($current === null) {
                $this->context->clear();
            }
        }

        if ($published !== []) {
            PushOtaAvailability::dispatch($tenantId, $published)->afterCommit();
        }
    }

    private function published(string $reservationId): array
    {
        $products = DB::table('booking_reservation_services')->where('reservation_id', $reservationId)->whereNotNull('product_id')->distinct()->pluck('product_id')
            ->map(fn (mixed $id): string => (string) $id)->all();

        if ($products === []) {
            return [];
        }

        return DB::table('channel_ota_product_mappings as m')->join('channel_ota_connections as c', 'c.id', '=', 'm.connection_id')
            ->whereIn('m.product_id', $products)->whereIn('m.status', ['activo', 'pendiente', 'error'])
            ->whereIn('c.status', ['conectado', 'error'])->where('c.sync_availability', true)
            ->distinct()->pluck('m.product_id')->map(fn (mixed $id): string => (string) $id)->all();
    }
}
