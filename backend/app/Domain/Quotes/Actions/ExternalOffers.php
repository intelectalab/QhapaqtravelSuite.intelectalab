<?php

declare(strict_types=1);

namespace App\Domain\Quotes\Actions;

use App\Domain\Crm\Support\Portfolio;
use App\Domain\Finance\Support\GrowthFeatureGate;
use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Contracts\TravelInventory;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Quotes\Support\ThirdPartyPricing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ExternalOffers
{
    public const RULE = 'R-GDS-OFFERS';

    public const PERMISSION = 'quotes.external_offers';

    public const KINDS = ['aereo' => 'Aéreo', 'hotel' => 'Hotel', 'auto' => 'Auto', 'seguro' => 'Seguro'];

    public const STATUSES = ['cotizada' => 'Cotizada', 'retenida' => 'Retenida', 'emitida' => 'Emitida', 'vencida' => 'Vencida', 'cancelada' => 'Quitada', 'error' => 'Error', 'anulada' => 'Anulada'];

    public const PROVIDERS = ['amadeus', 'sabre', 'travelport', 'hotelbeds', 'otro'];

    private const EDITABLE = ['borrador', 'enviada', 'vista', 'negociacion'];

    private const HOLDABLE = [...self::EDITABLE, 'aprobada'];

    private const LIVE = ['enviada', 'vista', 'negociacion'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly TravelInventory $inventory,
        private readonly AuditLogger $audit,
        private readonly GrowthFeatureGate $gate,
        private readonly ThirdPartyPricing $pricing,
    ) {}

    public function overview(string $quoteKey, User $actor): array
    {
        return $this->state($this->quote($quoteKey, $actor));
    }

    public function search(string $quoteKey, array $criteria, User $actor): array
    {
        $this->gate->require(self::RULE, [self::PERMISSION]);
        IntegrationReadiness::refuse('travel_inventory');
        $quote = $this->quote($quoteKey, $actor);
        $from = (string) ($criteria['date_from'] ?? $quote->travel_from);
        $to = (string) ($criteria['date_to'] ?? $quote->travel_to);

        if ($to < $from) {
            throw ApiException::unprocessable('DATES_INVALID', 'La fecha de regreso debe ser igual o posterior a la de salida.');
        }

        if (! in_array($criteria['kind'], $this->inventory->kinds(), true)) {
            throw IntegrationReadiness::exception('travel_inventory', ProductName::text('El proveedor conectado a {producto} no ofrece '.mb_strtolower(self::KINDS[$criteria['kind']]).'. Busca otro tipo de servicio.'));
        }

        $offers = $this->inventory->search([
            'kind' => $criteria['kind'],
            'origin' => $criteria['origin'] ?? null,
            'destination' => $criteria['destination'],
            'date_from' => $from,
            'date_to' => $criteria['kind'] === 'aereo' && empty($criteria['date_to']) ? null : $to,
            'pax' => (int) ($criteria['pax'] ?? ((int) $quote->pax_adt + (int) $quote->pax_chd + (int) $quote->pax_inf)),
            'rooms' => (int) ($criteria['rooms'] ?? 1),
            'currency' => $quote->currency,
        ]);
        $markup = $this->pricing->markup();

        return [...$this->state($quote), 'results' => array_map(fn (array $offer) => [
            ...$offer,
            ...$this->pricing->quote($offer, (string) $quote->currency, (string) $quote->fx_rate, $markup),
            'kind_label' => self::KINDS[$offer['kind']],
            'free_until' => ThirdPartyPricing::freeUntil((array) ($offer['cancellation_policies'] ?? [])),
            'cancellation_policies' => ThirdPartyPricing::describe((array) ($offer['cancellation_policies'] ?? []), (string) $offer['currency'], $this->context->timezone()),
        ], $offers)];
    }

    public function add(string $quoteKey, array $data, User $actor): array
    {
        $this->gate->require(self::RULE, [self::PERMISSION]);

        return DB::transaction(function () use ($quoteKey, $data, $actor): array {
            $quote = $this->quote($quoteKey, $actor, self::EDITABLE);
            $offer = $this->inventory->find((string) $data['provider'], (string) $data['offer_ref']);

            if ($offer === null) {
                throw ApiException::unprocessable('OFFER_NOT_FOUND', 'La oferta ya no está disponible en el proveedor. Vuelve a buscar.');
            }

            if (Carbon::parse($offer['offer_expires_at'])->isPast()) {
                throw ApiException::unprocessable('OFFER_EXPIRED', 'La oferta venció. Vuelve a buscar para ver el precio vigente.');
            }

            $price = $this->pricing->quote($offer, (string) $quote->currency, (string) $quote->fx_rate, isset($data['markup_pct']) ? (string) $data['markup_pct'] : null);
            $existing = DB::table('quote_external_offers')->where('provider', $offer['provider'])->where('offer_ref', $offer['offer_ref'])->first(['id', 'quote_id', 'status']);

            if ($existing !== null && ((string) $existing->quote_id !== (string) $quote->id || ! in_array($existing->status, ['cancelada', 'vencida', 'error'], true))) {
                throw ApiException::conflict('OFFER_ALREADY_ADDED', 'Esta oferta ya está en '.((string) $existing->quote_id === (string) $quote->id ? 'la cotización' : 'otra cotización').'.');
            }

            $values = [
                'version_id' => $quote->current_version_id,
                'kind' => $offer['kind'],
                'summary' => mb_substr($offer['summary'], 0, 300),
                'payload' => json_encode([...(array) $offer['payload'], 'refundable' => (bool) ($offer['refundable'] ?? false)], JSON_UNESCAPED_UNICODE),
                'net_amount' => $price['net_amount'],
                'sell_amount' => $price['sell_amount'],
                'currency' => $price['currency'],
                'provider_currency' => $price['provider_currency'],
                'provider_net_amount' => $price['provider_net_amount'],
                'fx_rate' => $price['fx_rate'],
                'markup_pct' => $price['markup_pct'],
                'cancellation_policies' => json_encode(array_values((array) ($offer['cancellation_policies'] ?? [])), JSON_UNESCAPED_UNICODE),
                'offer_expires_at' => $offer['offer_expires_at'],
                'status' => 'cotizada',
                'pnr' => null,
                'reservation_id' => null,
                'reservation_service_id' => null,
                'updated_by' => $actor->getKey(),
            ];

            if ($existing !== null) {
                DB::table('quote_external_offers')->where('id', $existing->id)->update($values);
            } else {
                DB::table('quote_external_offers')->insert([...$values, 'id' => (string) Str::uuid7(), 'tenant_id' => $this->context->idOrFail(), 'quote_id' => $quote->id, 'provider' => $offer['provider'], 'offer_ref' => $offer['offer_ref'], 'created_by' => $actor->getKey()]);
            }

            $this->audit->log('Cotización', (string) $quote->code, 'agregar_oferta', after: mb_substr(self::KINDS[$offer['kind']].' · '.$offer['summary'].' · neto '.Decimal::display($price['provider_net_amount'], $price['provider_currency']).($price['fx_rate'] !== null ? ' · TC '.$price['fx_rate'] : '').' · margen '.$price['markup_pct'].' % · venta '.Decimal::display($price['sell_amount'], $price['currency']), 0, 500), actor: $actor);

            return $this->state($quote);
        });
    }

    public function hold(string $quoteKey, string $offerKey, User $actor): array
    {
        $this->gate->require(self::RULE, [self::PERMISSION]);

        return DB::transaction(function () use ($quoteKey, $offerKey, $actor): array {
            $quote = $this->quote($quoteKey, $actor, self::HOLDABLE);
            $offer = $this->offer($quote, $offerKey);

            if ($offer->status === 'retenida') {
                return $this->state($quote);
            }

            if ($offer->status !== 'cotizada') {
                throw ApiException::conflict('OFFER_NOT_HOLDABLE', 'Solo se retiene una oferta cotizada; esta está '.mb_strtolower(self::STATUSES[$offer->status] ?? $offer->status).'.');
            }

            if ($offer->offer_expires_at !== null && Carbon::parse((string) $offer->offer_expires_at)->isPast()) {
                throw ApiException::unprocessable('OFFER_EXPIRED', 'La oferta venció antes de retenerla. Quítala y vuelve a buscar.');
            }

            $result = $this->inventory->hold((string) $offer->provider, (string) $offer->offer_ref);

            if (! $result->ok) {
                throw ApiException::unprocessable('OFFER_HOLD_FAILED', 'El proveedor no retuvo la oferta: '.rtrim($result->message ?? 'sin respuesta', '. ').'. Vuelve a buscar.');
            }

            $until = isset($result->payload['expires_at']) ? Carbon::parse((string) $result->payload['expires_at']) : null;
            $update = ['status' => 'retenida', 'offer_expires_at' => $until ?? $offer->offer_expires_at, 'updated_by' => $actor->getKey()];
            $repriced = null;

            if (isset($result->payload['net_amount']) && is_numeric($result->payload['net_amount']) && ! Decimal::round2((string) $result->payload['net_amount'])->isEqualTo(Decimal::round2((string) ($offer->provider_net_amount ?? $offer->net_amount)))) {
                $price = $this->pricing->quote(['net_amount' => (string) $result->payload['net_amount'], 'currency' => (string) ($offer->provider_currency ?? $offer->currency)], (string) $quote->currency, $offer->fx_rate !== null ? (string) $offer->fx_rate : (string) $quote->fx_rate, $offer->markup_pct !== null ? (string) $offer->markup_pct : null);
                $update = [...$update, 'net_amount' => $price['net_amount'], 'sell_amount' => $price['sell_amount'], 'provider_net_amount' => $price['provider_net_amount']];
                $repriced = ' · precio del proveedor '.Decimal::display($price['provider_net_amount'], $price['provider_currency']).' · venta '.Decimal::display($price['sell_amount'], $price['currency']);
            }

            if (isset($result->payload['cancellation_policies']) && is_array($result->payload['cancellation_policies'])) {
                $update['cancellation_policies'] = json_encode(array_values($result->payload['cancellation_policies']), JSON_UNESCAPED_UNICODE);
            }

            DB::table('quote_external_offers')->where('id', $offer->id)->update($update);
            $this->audit->log('Cotización', (string) $quote->code, 'retener_oferta', 'cotizada', mb_substr((($result->payload['hold'] ?? null) === 'sin_retencion' ? 'precio revalidado (el proveedor no retiene) · ' : 'retenida · ').$offer->summary.($until !== null ? ' · hasta '.$until->setTimezone($this->context->timezone())->format('d/m/Y H:i') : '').($repriced ?? ''), 0, 500), actor: $actor);

            return $this->state($quote);
        });
    }

    public function remove(string $quoteKey, string $offerKey, User $actor): void
    {
        DB::transaction(function () use ($quoteKey, $offerKey, $actor): void {
            $quote = $this->quote($quoteKey, $actor, self::HOLDABLE, true);
            $offer = $this->offer($quote, $offerKey);

            if (in_array($offer->status, ['emitida', 'anulada'], true)) {
                throw ApiException::conflict('OFFER_ISSUED', 'La oferta ya fue emitida en el proveedor y no se puede quitar. Anúlala desde la reserva.');
            }

            if ($offer->status === 'retenida') {
                $this->inventory->void((string) $offer->provider, (string) $offer->offer_ref);
            }

            DB::table('quote_external_offers')->where('id', $offer->id)->update(['status' => 'cancelada', 'updated_by' => $actor->getKey()]);
            $this->audit->log('Cotización', (string) $quote->code, 'quitar_oferta', $offer->summary, null, actor: $actor);
        });
    }

    private function offer(object $quote, string $offerKey): object
    {
        $offer = DB::table('quote_external_offers')->where('quote_id', $quote->id)->where(Str::isUuid($offerKey) ? 'id' : 'offer_ref', $offerKey)
            ->lock('for no key update')->first(['id', 'provider', 'offer_ref', 'status', 'summary', 'offer_expires_at', 'net_amount', 'currency', 'provider_currency', 'provider_net_amount', 'fx_rate', 'markup_pct']);

        if ($offer === null || $offer->status === 'cancelada') {
            throw ApiException::notFound('La oferta no está en esta cotización.');
        }

        return $offer;
    }

    private function quote(string $key, User $actor, ?array $statuses = null, bool $evenExpired = false): object
    {
        $query = DB::table('quote_quotes')->whereNull('deleted_at')->where(Str::isUuid($key) ? 'id' : 'code', $key);
        $quote = ($statuses !== null ? $query->lock('for no key update') : $query)->first(['id', 'code', 'status', 'owner_id', 'currency', 'travel_from', 'travel_to', 'pax_adt', 'pax_chd', 'pax_inf', 'current_version_id', 'current_version_no', 'title', 'client_id', 'lock_version', 'valid_until', 'fx_rate']);

        if ($quote === null) {
            throw ApiException::notFound('La cotización no existe.');
        }

        if (Portfolio::ownOnly($actor) && (string) $quote->owner_id !== (string) $actor->getKey()) {
            throw ApiException::forbidden('SEC-BR-09', 'Esta cotización pertenece a la cartera de otro asesor. Pide a tu gerente que te la reasigne.', ['crm.records.reassign']);
        }

        if ($statuses !== null && ! $evenExpired && $this->expired($quote)) {
            throw ApiException::unprocessable('QUOTE_NOT_EDITABLE', 'La cotización venció el '.Carbon::parse((string) $quote->valid_until)->format('d/m/Y').'. Crea una nueva versión para volver a cambiar sus ofertas de aéreo y hotel.');
        }

        if ($statuses !== null && ! in_array($quote->status, $statuses, true)) {
            throw ApiException::unprocessable('QUOTE_NOT_EDITABLE', 'La cotización está '.$quote->status.'; las ofertas de aéreo y hotel solo se cambian antes de aprobarla.');
        }

        return $quote;
    }

    private function expired(object $quote): bool
    {
        return in_array($quote->status, self::LIVE, true) && $quote->valid_until !== null && substr((string) $quote->valid_until, 0, 10) < Carbon::now($this->context->timezone())->toDateString();
    }

    private function state(object $quote): array
    {
        DB::table('quote_external_offers')->where('quote_id', $quote->id)->whereIn('status', ['cotizada', 'retenida'])->where('offer_expires_at', '<', now())->update(['status' => 'vencida']);
        $offers = DB::table('quote_external_offers')->where('quote_id', $quote->id)->where('status', '<>', 'cancelada')->orderBy('created_at')
            ->get(['id', 'provider', 'kind', 'offer_ref', 'summary', 'net_amount', 'sell_amount', 'currency', 'offer_expires_at', 'pnr', 'status', 'provider_currency', 'provider_net_amount', 'fx_rate', 'markup_pct', 'cancellation_policies', 'penalty_amount', 'cancelled_at', 'reconciliation_status', 'payload']);
        $active = $offers->whereIn('status', ['cotizada', 'retenida', 'emitida']);
        $expired = $this->expired($quote);
        $editable = ! $expired && in_array($quote->status, self::EDITABLE, true);
        $holdable = ! $expired && in_array($quote->status, self::HOLDABLE, true);
        $kinds = IntegrationReadiness::usable('travel_inventory') ? $this->inventory->kinds() : [];
        $available = $kinds !== [];
        $timezone = $this->context->timezone();

        return [
            'id' => $quote->id,
            'code' => $quote->code,
            'client_id' => $quote->client_id,
            'owner_id' => $quote->owner_id,
            'title' => $quote->title,
            'status' => $quote->status,
            'current_version_no' => (int) $quote->current_version_no,
            'current_version_id' => $quote->current_version_id,
            'travel_from' => $quote->travel_from,
            'travel_to' => $quote->travel_to,
            'valid_until' => $quote->valid_until,
            'currency' => $quote->currency,
            'fx_rate' => (string) $quote->fx_rate,
            'pax_adt' => (int) $quote->pax_adt,
            'pax_chd' => (int) $quote->pax_chd,
            'pax_inf' => (int) $quote->pax_inf,
            'lock_version' => (int) $quote->lock_version,
            'editable' => $editable,
            'rule_enabled' => $this->gate->enabled(self::RULE),
            'available' => $available,
            'kinds' => array_values(array_intersect(array_keys(self::KINDS), $kinds)),
            'markup_pct' => $this->pricing->markup(),
            'unavailable_message' => $available ? null : ProductName::text('Las ofertas de aéreo y hotel estarán disponibles cuando {producto} active un GDS o banco de camas.'),
            'external_offers' => $offers->map(function (object $row) use ($holdable, $quote, $timezone): array {
                $policies = (array) json_decode((string) $row->cancellation_policies, true);
                $providerCurrency = (string) ($row->provider_currency ?? $row->currency);
                $payload = (array) json_decode((string) $row->payload, true);

                return [
                    'id' => $row->id,
                    'provider' => $row->provider,
                    'kind' => $row->kind,
                    'kind_label' => self::KINDS[$row->kind] ?? $row->kind,
                    'offer_ref' => $row->offer_ref,
                    'summary' => $row->summary,
                    'net_amount' => (string) $row->net_amount,
                    'sell_amount' => (string) $row->sell_amount,
                    'margin_amount' => (string) Decimal::round2((string) $row->sell_amount)->minus(Decimal::round2((string) $row->net_amount)),
                    'currency' => $row->currency,
                    'provider_currency' => $providerCurrency,
                    'provider_net_amount' => (string) ($row->provider_net_amount ?? $row->net_amount),
                    'fx_rate' => $row->fx_rate !== null ? (string) $row->fx_rate : null,
                    'markup_pct' => $row->markup_pct !== null ? (string) $row->markup_pct : null,
                    'refundable' => (bool) ($payload['refundable'] ?? false),
                    'free_until' => ThirdPartyPricing::freeUntil($policies),
                    'cancellation_policies' => ThirdPartyPricing::describe($policies, $providerCurrency, $timezone),
                    'penalty_amount' => $row->penalty_amount !== null ? (string) $row->penalty_amount : null,
                    'cancelled_at' => $row->cancelled_at ? Carbon::parse((string) $row->cancelled_at)->toIso8601String() : null,
                    'reconciliation_status' => $row->reconciliation_status,
                    'offer_expires_at' => $row->offer_expires_at ? Carbon::parse((string) $row->offer_expires_at)->toIso8601String() : null,
                    'pnr' => $row->pnr,
                    'status' => $row->status,
                    'status_label' => self::STATUSES[$row->status] ?? $row->status,
                    'can_hold' => $holdable && $row->status === 'cotizada',
                    'can_remove' => in_array($quote->status, self::HOLDABLE, true) && ! in_array($row->status, ['emitida', 'anulada'], true),
                ];
            })->values()->all(),
            'external_total' => (string) $active->reduce(fn (BigDecimal $carry, object $row) => $carry->plus((string) $row->sell_amount), Decimal::round2('0')),
            'external_margin' => (string) $active->reduce(fn (BigDecimal $carry, object $row) => $carry->plus(Decimal::round2((string) $row->sell_amount)->minus(Decimal::round2((string) $row->net_amount))), Decimal::round2('0')),
        ];
    }
}
