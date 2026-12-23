<?php

declare(strict_types=1);

namespace App\Domain\Tracking\Support;

use App\Domain\Shared\Tenancy\TenantContext;
use App\Jobs\RecordSiteConversion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class SiteConversions
{
    public function __construct(private readonly TenantContext $context) {}

    public function order(string $event, string $orderId): void
    {
        if ($this->mapped($event)) {
            $this->queue($this->context->idOrFail(), $event, $orderId, ['order_id' => $orderId]);
        }
    }

    public function payment(string $paymentId): void
    {
        $orderId = DB::table('fin_payments as p')->join('booking_reservations as r', 'r.id', '=', 'p.reservation_id')->where('p.id', $paymentId)->value('r.ecom_order_id');

        if ($orderId !== null) {
            $this->order('compra', (string) $orderId);
        }
    }

    public function contact(string $event, string $key, ?string $email, bool $consent = false): void
    {
        if ($this->mapped($event)) {
            $this->queue($this->context->idOrFail(), $event, $key, ['consent' => $consent || $this->consented($email)]);
        }
    }

    public function showcase(string $tenantId, string $key, ?string $value, string $currency, bool $consent): void
    {
        $this->queue($tenantId, 'reserva_vitrina', $key, ['value' => $value, 'currency' => $currency, 'consent' => $consent]);
    }

    public static function eventId(string $scope, string $event, string $key): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "{$scope}/{$event}/{$key}")->toString();
    }

    private function queue(string $tenantId, string $event, string $key, array $data): void
    {
        dispatch((new RecordSiteConversion($event, self::eventId($tenantId, $event, $key), $data))->forTenant($tenantId))->afterCommit();
    }

    private function mapped(string $event): bool
    {
        return DB::table('mkt_conversion_mappings as m')->join('mkt_tracking_tags as t', 't.id', '=', 'm.tag_id')
            ->where('m.internal_event', $event)->where('m.active', true)->where('m.server_side', true)
            ->where('t.status', 'activo')->whereNull('t.deleted_at')->exists();
    }

    private function consented(?string $email): bool
    {
        if ($email === null) {
            return false;
        }

        $email = Str::lower(trim($email));

        return DB::table('mkt_consents as c')->where('c.status', 'otorgado')->where('c.channel', 'email')
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('c.subject_type', 'client')->whereIn('c.subject_id', DB::table('crm_clients')->whereNull('deleted_at')->where('email_norm', $email)->select('id')))
                ->orWhere(fn ($q) => $q->where('c.subject_type', 'subscriber')->whereIn('c.subject_id', DB::table('mkt_contacts_subscribers')->whereNull('deleted_at')->where('email', $email)->select('id'))))
            ->exists();
    }
}
