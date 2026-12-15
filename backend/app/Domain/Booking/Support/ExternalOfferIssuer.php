<?php

declare(strict_types=1);

namespace App\Domain\Booking\Support;

use App\Domain\Booking\Models\Reservation;
use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Contracts\TravelInventory;
use App\Domain\Quotes\Actions\ExternalOffers;
use App\Domain\Quotes\Support\ThirdPartyPricing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Sequences\SequenceService;
use App\Domain\Shared\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ExternalOfferIssuer
{
    public const FAILED = 'OFFER_ISSUE_FAILED';

    private const ISSUABLE = ['cotizada', 'retenida'];

    private const BLOCKING = ['cotizada', 'retenida', 'vencida', 'error'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly TravelInventory $inventory,
        private readonly AuditLogger $audit,
        private readonly ThirdPartyPricing $pricing,
    ) {}

    public function pending(string $quoteId, bool $lock = false): Collection
    {
        $query = DB::table('quote_external_offers')->where('quote_id', $quoteId)->whereIn('status', self::BLOCKING)->orderBy('created_at');

        return ($lock ? $query->lock('for no key update') : $query)
            ->get(['id', 'provider', 'kind', 'offer_ref', 'summary', 'payload', 'net_amount', 'sell_amount', 'currency', 'offer_expires_at', 'status', 'provider_currency', 'provider_net_amount', 'fx_rate']);
    }

    public function assertIssuable(Collection $offers, string $currency): BigDecimal
    {
        foreach ($offers as $offer) {
            if ($problem = $this->problem($offer, $currency)) {
                throw ApiException::unprocessable($problem['code'], $problem['message'], ['offer_id' => $offer->id]);
            }
        }

        return $this->total($offers);
    }

    public function check(string $quoteId, string $currency): ?array
    {
        $offers = $this->pending($quoteId);

        if ($offers->isEmpty()) {
            return null;
        }

        $problem = $offers->map(fn (object $offer): ?array => $this->problem($offer, $currency))->filter()->first();
        $count = $offers->count();

        return [
            'total' => $this->total($offers),
            'check' => ['key' => 'external_offers', 'title' => 'Aéreo y hotel', 'ok' => $problem === null, 'detail' => $problem['message']
                ?? $count.' '.($count === 1 ? 'oferta se emite' : 'ofertas se emiten').' en el proveedor por '.Decimal::display($this->total($offers), $currency).' y '.($count === 1 ? 'entra' : 'entran').' como servicio de la reserva.'.($this->pricing->providerId() === null ? ' Vincula el proveedor en Configuración › Políticas comerciales para que su costo genere la cuenta por pagar.' : '')],
        ];
    }

    public function issue(Reservation $reservation, string $quoteCode, Collection $offers, string $fxRate, int $seq, string $idempotencyKey, User $actor): int
    {
        $issued = [];
        $holder = $this->holder((string) $reservation->client_id);

        foreach ($offers->whereIn('status', self::ISSUABLE) as $offer) {
            $result = $this->inventory->issue((string) $offer->provider, (string) $offer->offer_ref, $idempotencyKey.':'.$offer->id, ['holder' => $holder, 'reference' => mb_substr($quoteCode, 0, 20), 'remark' => mb_substr((string) $reservation->code, 0, 60)]);

            if (! $result->ok || $result->externalId === null) {
                foreach ($issued as [$done, $pnr]) {
                    $this->inventory->void((string) $done->provider, $pnr);
                }

                throw ApiException::unprocessable(self::FAILED, 'El proveedor no emitió «'.$offer->summary.'»: '.rtrim($result->message ?? 'sin respuesta', '. ').'. No se creó la reserva. Quita la oferta o búscala de nuevo y vuelve a convertir.', ['offer_id' => $offer->id, 'quote_code' => $quoteCode, 'summary' => $offer->summary]);
            }

            $issued[] = [$offer, mb_substr($result->externalId, 0, 20), $result->payload];
        }

        $number = SequenceService::numberOf($reservation->code);
        $tenantId = $this->context->idOrFail();
        $providerId = $this->pricing->providerId();

        foreach ($issued as [$offer, $pnr, $payload]) {
            $seq++;
            $criteria = (array) (json_decode((string) $offer->payload, true)['criteria'] ?? []);
            $currency = (string) ($offer->provider_currency ?? $offer->currency);
            $offerFx = $offer->fx_rate !== null ? (string) $offer->fx_rate : null;
            $cost = isset($payload['net_amount']) && is_numeric($payload['net_amount']) && ($payload['currency'] ?? $currency) === $currency ? Decimal::round2((string) $payload['net_amount']) : Decimal::round2((string) ($offer->provider_net_amount ?? $offer->net_amount));
            $price = ThirdPartyPricing::convert((string) $offer->sell_amount, (string) $offer->currency, $currency, $offerFx);
            $serviceFx = $currency === 'USD' && $offerFx !== null ? $offerFx : $fxRate;
            $serviceId = (string) Str::uuid7();
            DB::table('booking_reservation_services')->insert([
                'id' => $serviceId,
                'tenant_id' => $tenantId,
                'reservation_id' => $reservation->id,
                'code' => sprintf('RS-%d%02d', $number, $seq),
                'name' => mb_substr((ExternalOffers::KINDS[$offer->kind] ?? $offer->kind).' · '.$offer->summary, 0, 200),
                'provider_id' => $providerId,
                'service_date' => $this->date($criteria['f'] ?? null) ?? $reservation->travel_from,
                'pax' => isset($criteria['p']) ? (int) $criteria['p'] : null,
                'status' => 'confirmado',
                'currency' => $currency,
                'fx_rate' => $serviceFx,
                'cost_amount' => (string) $cost,
                'price_amount' => (string) $price,
                'is_required' => true,
                'requires_assignment' => false,
                'service_kind' => $offer->kind === 'hotel' ? 'alojamiento' : 'libre',
                'confirmation_code' => $pnr,
                'confirmed_by_name' => ucfirst((string) $offer->provider),
                'confirmed_by' => $actor->getKey(),
                'confirmed_at' => now(),
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);
            DB::table('quote_external_offers')->where('id', $offer->id)->update(['status' => 'emitida', 'pnr' => $pnr, 'reservation_id' => $reservation->id, 'reservation_service_id' => $serviceId, 'provider_net_amount' => (string) $cost, 'provider_currency' => $currency, 'reconciliation_status' => $providerId !== null ? 'pendiente' : 'sin_proveedor', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->log('Reserva', (string) $reservation->code, 'emitir_oferta', $offer->status, mb_substr('emitida · '.$offer->summary.' · '.$pnr.' · costo '.Decimal::display((string) $cost, $currency), 0, 500), evidence: ['offer_ref' => mb_substr((string) $offer->offer_ref, 0, 200), 'provider' => $offer->provider, 'idempotency_key' => $idempotencyKey], actor: $actor);
        }

        return $seq;
    }

    private function holder(string $clientId): array
    {
        $client = DB::table('crm_clients')->where('id', $clientId)->first();
        $given = trim((string) ($client->given_names ?? ''));
        $surname = trim((string) ($client->paternal_surname ?? ''));

        if ($given === '' || $surname === '') {
            $parts = preg_split('/\s+/u', trim((string) ($client->name ?? 'Cliente'))) ?: ['Cliente'];
            $given = (string) array_shift($parts);
            $surname = $parts === [] ? $given : implode(' ', $parts);
        }

        return ['name' => mb_substr($given, 0, 50), 'surname' => mb_substr($surname, 0, 50)];
    }

    public function reportFailure(ApiException $exception): void
    {
        if ($exception->ruleCode !== self::FAILED || ! isset($exception->details['quote_code'])) {
            return;
        }

        $this->audit->logOutsideTransaction('Cotización', (string) $exception->details['quote_code'], 'emitir_oferta_fallida', (string) ($exception->details['summary'] ?? ''), mb_substr($exception->getMessage(), 0, 500));
    }

    private function problem(object $offer, string $currency): ?array
    {
        $expires = $offer->offer_expires_at !== null ? Carbon::parse((string) $offer->offer_expires_at) : null;

        if ($offer->status === 'vencida' || ($expires !== null && $expires->isPast())) {
            return ['code' => 'OFFER_EXPIRED', 'message' => 'La oferta «'.$offer->summary.'» venció'.($expires !== null ? ' el '.$expires->setTimezone($this->context->timezone())->format('d/m/Y H:i') : '').'. Quítala en «Aéreo y hotel» o crea una nueva versión y vuelve a buscarla.'];
        }

        if ($offer->status === 'error') {
            return ['code' => self::FAILED, 'message' => 'La oferta «'.$offer->summary.'» quedó con error del proveedor. Quítala en «Aéreo y hotel» antes de convertir.'];
        }

        if ($offer->currency !== $currency) {
            return ['code' => 'CURRENCY_MISMATCH', 'message' => 'La oferta «'.$offer->summary.'» está en '.$offer->currency.' y la versión aprobada en '.$currency.'. Quítala y búscala de nuevo.'];
        }

        return null;
    }

    private function total(Collection $offers): BigDecimal
    {
        return $offers->whereIn('status', self::ISSUABLE)->reduce(fn (BigDecimal $carry, object $offer): BigDecimal => $carry->plus((string) $offer->sell_amount), Decimal::round2('0'));
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }
}
