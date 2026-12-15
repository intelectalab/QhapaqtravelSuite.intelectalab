<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use App\Domain\Crm\Support\CommercialWebhooks;
use App\Domain\Shared\Outbox\OutboxWriter;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Throwable;

final class OperationalWebhooks
{
    public function __construct(private readonly OutboxWriter $outbox, private readonly TenantContext $context) {}

    public function reservationCancelled(string $reservationId): void
    {
        $this->safely('reservation.cancelled', function () use ($reservationId): void {
            $row = DB::table('booking_reservations as r')->leftJoin('crm_clients as c', 'c.id', '=', 'r.client_id')->where('r.id', $reservationId)
                ->first(['r.code', 'r.title', 'r.status', 'r.channel', 'r.travel_from', 'r.travel_to', 'r.currency', 'r.total_amount', 'r.cancelled_at', 'r.cancel_reason', 'r.penalty_amount', 'r.refund_amount', 'c.code as client_code', 'c.name as client_name', 'c.email as client_email']);

            if ($row === null) {
                return;
            }

            $this->outbox->add('booking_reservation', $reservationId, 'reservation.cancelled', [
                'reservation_id' => $reservationId,
                'reservation_code' => $row->code,
                'title' => $row->title,
                'status' => $row->status,
                'channel' => $row->channel,
                'travel_from' => $row->travel_from,
                'travel_to' => $row->travel_to,
                'total' => self::money($row->total_amount),
                'currency' => $row->currency,
                'penalty' => self::money($row->penalty_amount),
                'refund' => self::money($row->refund_amount),
                'reason' => $row->cancel_reason,
                'cancelled_at' => $row->cancelled_at,
                'client' => $row->client_code ? ['code' => $row->client_code, 'name' => $row->client_name, 'email' => $row->client_email] : null,
            ]);
        });
    }

    public function paymentApplied(string $paymentId): void
    {
        $this->safely('payment.applied', function () use ($paymentId): void {
            if (DB::table('sys_outbox')->where('aggregate_type', 'fin_payment')->where('aggregate_id', $paymentId)->where('event', 'payment.applied')->exists()) {
                return;
            }

            $row = DB::table('fin_payments as p')->leftJoin('booking_reservations as r', 'r.id', '=', 'p.reservation_id')->leftJoin('fin_receivables as k', 'k.id', '=', 'p.receivable_id')
                ->where('p.id', $paymentId)->first(['p.code', 'p.kind', 'p.source', 'p.method', 'p.amount', 'p.currency', 'p.paid_on', 'p.status', 'r.code as reservation_code', 'k.code as receivable_code', 'k.concept', 'k.amount as receivable_amount', 'k.paid_amount', 'k.status as receivable_status']);

            if ($row === null) {
                return;
            }

            $this->outbox->add('fin_payment', $paymentId, 'payment.applied', [
                'payment_id' => $paymentId,
                'code' => $row->code,
                'reservation_code' => $row->reservation_code,
                'kind' => $row->kind,
                'source' => $row->source,
                'method' => $row->method,
                'amount' => self::money($row->amount),
                'currency' => $row->currency,
                'paid_on' => $row->paid_on,
                'status' => $row->status,
                'receivable' => $row->receivable_code ? ['code' => $row->receivable_code, 'concept' => $row->concept, 'amount' => self::money($row->receivable_amount), 'paid' => self::money($row->paid_amount), 'status' => $row->receivable_status] : null,
            ]);
        });
    }

    public function voucherIssued(string $voucherId): void
    {
        $this->safely('voucher.issued', function () use ($voucherId): void {
            $row = DB::table('ops_vouchers as v')->leftJoin('booking_reservations as r', 'r.id', '=', 'v.reservation_id')->leftJoin('catalog_providers as p', 'p.id', '=', 'v.provider_id')
                ->where('v.id', $voucherId)->first(['v.code', 'v.service_label', 'v.service_date', 'v.pax', 'v.status', 'v.version', 'v.issued_at', 'r.code as reservation_code', 'p.name as provider_name']);

            if ($row === null) {
                return;
            }

            $this->outbox->add('ops_voucher', $voucherId, 'voucher.issued', [
                'voucher_id' => $voucherId,
                'code' => $row->code,
                'reservation_code' => $row->reservation_code,
                'service' => $row->service_label,
                'service_date' => $row->service_date,
                'pax' => (int) $row->pax,
                'provider' => $row->provider_name,
                'status' => $row->status,
                'version' => (int) $row->version,
                'issued_at' => $row->issued_at,
            ]);
        });
    }

    private function safely(string $type, callable $write): void
    {
        if ($this->context->id() === null || ! CommercialWebhooks::subscribed($type)) {
            return;
        }

        try {
            $write();
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private static function money(mixed $value): ?string
    {
        return $value === null ? null : number_format((float) $value, 2, '.', '');
    }
}
