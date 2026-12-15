<?php

declare(strict_types=1);

namespace App\Domain\Booking\Support;

use App\Domain\Finance\Support\Consolidation;
use App\Domain\Finance\Support\SupplierPaymentTerms;
use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Contracts\TravelInventory;
use App\Domain\Quotes\Support\ThirdPartyPricing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Sequences\SequenceService;
use App\Domain\Shared\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ExternalBookingCancellation
{
    public const FAILED = 'EXTERNAL_CANCEL_FAILED';

    public function __construct(
        private readonly TravelInventory $inventory,
        private readonly AuditLogger $audit,
        private readonly ThirdPartyPricing $pricing,
        private readonly SequenceService $sequences,
        private readonly Consolidation $money,
        private readonly TenantContext $context,
    ) {}

    public function preview(array $serviceIds): array
    {
        $now = now();
        $lines = [];

        foreach ($this->issued($serviceIds) as $offer) {
            $policies = (array) json_decode((string) $offer->cancellation_policies, true);
            $currency = (string) ($offer->provider_currency ?? $offer->currency);
            $lines[] = [
                'service_id' => $offer->reservation_service_id,
                'summary' => $offer->summary,
                'provider' => $offer->provider,
                'pnr' => $offer->pnr,
                'penalty' => (string) ThirdPartyPricing::penaltyAt($policies, $now),
                'currency' => $currency,
                'free_until' => ThirdPartyPricing::freeUntil($policies),
                'policies' => ThirdPartyPricing::describe($policies, $currency, $this->context->timezone()),
            ];
        }

        return $lines;
    }

    public function cancel(object $reservation, array $serviceIds, User $actor): array
    {
        $done = [];

        foreach ($this->issued($serviceIds, true) as $offer) {
            $result = $this->inventory->cancel((string) $offer->provider, (string) $offer->pnr);

            if (! $result->ok) {
                $check = $this->inventory->booking((string) $offer->provider, (string) $offer->pnr);

                if (! $check->ok || $check->status !== 'cancelada') {
                    $message = 'El proveedor no anuló «'.$offer->summary.'» ('.$offer->pnr.'): '.rtrim($result->message ?? 'sin respuesta', '. ').'. No se canceló nada en la reserva: vuelve a intentarlo o anúlala en el sistema del proveedor.';
                    $this->audit->logOutsideTransaction('Reserva', (string) $reservation->code, 'anular_oferta_fallida', (string) $offer->pnr, mb_substr($message, 0, 500));

                    throw ApiException::unprocessable(self::FAILED, $message, ['offer_id' => $offer->id, 'pnr' => $offer->pnr]);
                }
            }

            $done[] = $this->record($reservation, $offer, $result->ok ? $result->payload : [], $result->ok ? $result->externalId : null, $actor);
        }

        return $done;
    }

    private function record(object $reservation, object $offer, array $payload, ?string $reference, User $actor): array
    {
        $currency = (string) ($offer->provider_currency ?? $offer->currency);
        $policies = (array) json_decode((string) $offer->cancellation_policies, true);
        $penalty = isset($payload['penalty']) && is_numeric($payload['penalty']) && ($payload['currency'] ?? $currency) === $currency
            ? Decimal::round2((string) $payload['penalty'])
            : ThirdPartyPricing::penaltyAt($policies, now());
        $payableId = $penalty->isPositive() ? $this->penaltyPayable($reservation, $offer, $penalty, $currency, $actor) : null;

        DB::table('quote_external_offers')->where('id', $offer->id)->update([
            'status' => 'anulada',
            'cancelled_at' => now(),
            'cancellation_ref' => $reference !== null ? mb_substr($reference, 0, 60) : null,
            'penalty_amount' => (string) $penalty,
            'penalty_payable_id' => $payableId,
            'updated_by' => $actor->getKey(),
            'updated_at' => now(),
        ]);
        $this->audit->log('Reserva', (string) $reservation->code, 'anular_oferta', 'emitida', mb_substr('anulada en el proveedor · '.$offer->summary.' · '.$offer->pnr.' · penalidad '.Decimal::display((string) $penalty, $currency), 0, 500), actor: $actor);

        return ['offer_id' => $offer->id, 'pnr' => $offer->pnr, 'penalty' => (string) $penalty, 'currency' => $currency, 'payable_id' => $payableId];
    }

    private function penaltyPayable(object $reservation, object $offer, BigDecimal $penalty, string $currency, User $actor): ?string
    {
        $providerId = $offer->provider_id ?? $this->pricing->providerId();

        if ($providerId === null) {
            return null;
        }

        $today = CarbonImmutable::parse($this->money->today())->startOfDay();
        $terms = DB::table('catalog_providers')->where('id', $providerId)->value('payment_terms');
        $code = $this->sequences->next('payable');
        $id = (string) DB::table('fin_payables')->insertGetId([
            'code' => $code,
            'provider_id' => $providerId,
            'reservation_id' => $reservation->id,
            'reservation_service_id' => $offer->reservation_service_id,
            'kind' => 'costo_adicional',
            'cost_type' => 'penalidad_proveedor',
            'concept' => mb_substr('Penalidad por anular '.$offer->summary.' · '.$offer->pnr, 0, 255),
            'amount' => (string) $penalty,
            'currency' => $currency,
            'fx_rate' => $this->money->fxFor($currency, $offer->fx_rate ?? $reservation->fx_rate),
            'due_date' => SupplierPaymentTerms::dueDate(is_string($terms) ? $terms : null, $today, $today)->toDateString(),
            'status' => 'abierta',
            'created_by' => $actor->getKey(),
            'updated_by' => $actor->getKey(),
        ]);
        $this->audit->log('Cuenta por pagar', $code, 'generar', null, mb_substr("{$reservation->code} · penalidad del proveedor · {$currency} {$penalty}", 0, 250), actor: $actor);

        return $id;
    }

    private function issued(array $serviceIds, bool $lock = false): Collection
    {
        if ($serviceIds === []) {
            return collect();
        }

        $query = DB::table('quote_external_offers as o')->leftJoin('booking_reservation_services as s', 's.id', '=', 'o.reservation_service_id')
            ->whereIn('o.reservation_service_id', $serviceIds)->where('o.status', 'emitida')->whereNotNull('o.pnr')->orderBy('o.created_at');

        return ($lock ? $query->lock('for no key update of o') : $query)
            ->get(['o.id', 'o.provider', 'o.summary', 'o.pnr', 'o.currency', 'o.provider_currency', 'o.fx_rate', 'o.cancellation_policies', 'o.reservation_service_id', 's.provider_id', 's.service_date']);
    }

    public static function note(array $lines): ?string
    {
        $charged = collect($lines)->filter(fn (array $line): bool => BigDecimal::of($line['penalty'])->isPositive());

        if ($lines === []) {
            return null;
        }

        return $charged->isEmpty()
            ? 'El proveedor anula sin penalidad.'
            : 'El proveedor cobra '.$charged->map(fn (array $line): string => Decimal::display($line['penalty'], $line['currency']))->implode(' + ').' por anular: queda como cuenta por pagar.';
    }
}
