<?php

declare(strict_types=1);

namespace App\Domain\Growth\Listeners;

use App\Domain\Admin\Support\NotificationLog;
use App\Domain\Booking\Events\ReservationCancelled;
use App\Domain\Crm\Support\Advisors;
use App\Domain\Growth\Ota\OtaCatalog;
use App\Domain\Growth\Ota\OtaChannel;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class FlagOtaCancellation
{
    public const EVENT = 'ota.cancelacion_pendiente';

    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit, private readonly NotificationLog $notifications, private readonly Advisors $advisors) {}

    public function handle(ReservationCancelled $event): void
    {
        if ($this->context->id() === null) {
            return;
        }

        $bookings = DB::table('channel_ota_bookings as b')->join('channel_ota_connections as c', 'c.id', '=', 'b.connection_id')
            ->join('booking_reservations as r', 'r.id', '=', 'b.reservation_id')
            ->where('b.reservation_id', $event->reservationId)->where('b.status', 'confirmada')->whereNull('b.ota_cancel_status')
            ->get(['b.id', 'b.ota_booking_ref', 'c.code', 'c.ota', 'c.name', 'r.code as reservation', 'r.owner_id']);

        foreach ($bookings as $booking) {
            $label = OtaChannel::OTAS[$booking->ota] ?? $booking->ota;
            $where = OtaCatalog::protocol((string) $booking->ota)['portal'] ?? "el extranet de {$label}";
            $note = "{$label} no permite cancelar por API: cancela la reserva {$booking->ota_booking_ref} en {$where}. El cupo ya se liberó en todos los canales.";

            DB::table('channel_ota_bookings')->where('id', $booking->id)->update(['ota_cancel_status' => 'pendiente', 'ota_cancel_note' => $note, 'updated_at' => now()]);
            $this->audit->log('Reserva OTA', "{$booking->code}/{$booking->ota_booking_ref}", 'cancelacion_pendiente', 'confirmada', "pendiente en {$label} · {$booking->reservation}");

            $recipients = collect($this->advisors->all(['tenant_admin', 'manager'])->pluck('id'))->push($booking->owner_id)->filter()->map(fn (mixed $id): string => (string) $id)->unique();

            foreach ($recipients as $userId) {
                $this->notifications->record([
                    'event_code' => self::EVENT,
                    'channel' => 'portal',
                    'recipient_user_id' => $userId,
                    'subject' => mb_substr("Cancela en {$label} la reserva {$booking->ota_booking_ref}", 0, 200),
                    'body_rendered' => "Cancelaste {$booking->reservation} en el sistema, pero sigue vigente en {$label}. {$note} Cuando lo hagas, márcala como hecha en Canales › OTAs.",
                    'source_type' => 'channel_ota_booking',
                    'source_id' => (string) $booking->id,
                ]);
            }
        }
    }
}
