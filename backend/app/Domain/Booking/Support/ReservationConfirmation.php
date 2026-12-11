<?php

declare(strict_types=1);

namespace App\Domain\Booking\Support;

use App\Domain\Booking\Events\ReservationConfirmed;
use App\Domain\Shared\Outbox\OutboxWriter;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class ReservationConfirmation
{
    public const EVENT = 'ReservationConfirmed';

    public function __construct(private readonly OutboxWriter $outbox, private readonly TenantContext $context) {}

    public function announce(string $reservationId, string $code, ?string $quoteId = null, ?string $actorId = null, array $payload = [], bool $once = true): bool
    {
        if ($once && self::announced($reservationId)) {
            return false;
        }

        $this->outbox->add('booking_reservation', $reservationId, self::EVENT, ['reservation_id' => $reservationId, 'reservation_code' => $code, ...$payload]);
        ReservationConfirmed::dispatch($this->context->idOrFail(), $reservationId, $code, $quoteId, $actorId);

        return true;
    }

    public static function announced(string $reservationId): bool
    {
        return DB::table('sys_outbox')->where('aggregate_type', 'booking_reservation')->where('aggregate_id', $reservationId)->where('event', self::EVENT)->exists();
    }
}
