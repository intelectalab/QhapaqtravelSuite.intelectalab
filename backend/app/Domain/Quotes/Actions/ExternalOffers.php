<?php

declare(strict_types=1);

namespace App\Domain\Quotes\Actions;

use App\Domain\Crm\Support\Portfolio;
use App\Domain\Finance\Support\GrowthFeatureGate;
use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Contracts\TravelInventory;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ExternalOffers
{
    public const RULE = 'R-GDS-OFFERS';

    public const PERMISSION = 'quotes.external_offers';

    public const KINDS = ['aereo' => 'Aéreo', 'hotel' => 'Hotel', 'auto' => 'Auto', 'seguro' => 'Seguro'];

    public const STATUSES = ['cotizada' => 'Cotizada', 'retenida' => 'Retenida', 'emitida' => 'Emitida', 'vencida' => 'Vencida', 'cancelada' => 'Quitada', 'error' => 'Error'];

    private const EDITABLE = ['borrador', 'enviada', 'vista', 'negociacion'];

    private const HOLDABLE = [...self::EDITABLE, 'aprobada'];

    private const LIVE = ['enviada', 'vista', 'negociacion'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly TravelInventory $inventory,
        private readonly AuditLogger $audit,
        private readonly GrowthFeatureGate $gate,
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

        $offers = $this->inventory->search([
            'kind' => $criteria['kind'],
            'origin' => $criteria['origin'] ?? null,
            'destination' => $criteria['destination'],
            'date_from' => $from,
            'date_to' => $criteria['kind'] === 'aereo' && empty($criteria['date_to']) ? null : $to,
            'pax' => (int) ($criteria['pax'] ?? ((int) $quote->pax_adt + (int) $quote->pax_chd + (int) $quote->pax_inf)),
            'currency' => $quote->currency,
        ]);

        return [...$this->state($quote), 'results' => array_map(fn (array $offer) => [...$offer, 'kind_label' => self::KINDS[$offer['kind']]], $offers)];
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

            if ($offer['currency'] !== $quote->currency) {
                throw ApiException::unprocessable('CURRENCY_MISMATCH', 'La oferta está en otra moneda que la cotización.');
            }

            $existing = DB::table('quote_external_offers')->where('provider', $offer['provider'])->where('offer_ref', $offer['offer_ref'])->first(['id', 'quote_id', 'status']);

            if ($existing !== null && ((string) $existing->quote_id !== (string) $quote->id || ! in_array($existing->status, ['cancelada', 'vencida', 'error'], true))) {
                throw ApiException::conflict('OFFER_ALREADY_ADDED', 'Esta oferta ya está en '.((string) $existing->quote_id === (string) $quote->id ? 'la cotización' : 'otra cotización').'.');
            }

            $values = [
                'version_id' => $quote->current_version_id,
                'kind' => $offer['kind'],
                'summary' => mb_substr($offer['summary'], 0, 300),
                'payload' => json_encode($offer['payload'], JSON_UNESCAPED_UNICODE),
                'net_amount' => $offer['net_amount'],
                'sell_amount' => $offer['sell_amount'],
                'currency' => $offer['currency'],
                'offer_expires_at' => $offer['offer_expires_at'],
                'status' => 'cotizada',
                'pnr' => null,
                'reservation_id' => null,
                'updated_by' => $actor->getKey(),
            ];

            if ($existing !== null) {
                DB::table('quote_external_offers')->where('id', $existing->id)->update($values);
            } else {
                DB::table('quote_external_offers')->insert([...$values, 'id' => (string) Str::uuid7(), 'tenant_id' => $this->context->idOrFail(), 'quote_id' => $quote->id, 'provider' => $offer['provider'], 'offer_ref' => $offer['offer_ref'], 'created_by' => $actor->getKey()]);
            }

            $this->audit->log('Cotización', (string) $quote->code, 'agregar_oferta', after: self::KINDS[$offer['kind']].' · '.$offer['summary'].' · '.Decimal::display($offer['sell_amount'], $offer['currency']), actor: $actor);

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
            DB::table('quote_external_offers')->where('id', $offer->id)->update(['status' => 'retenida', 'offer_expires_at' => $until ?? $offer->offer_expires_at, 'updated_by' => $actor->getKey()]);
            $this->audit->log('Cotización', (string) $quote->code, 'retener_oferta', 'cotizada', 'retenida · '.$offer->summary.($until !== null ? ' · hasta '.$until->setTimezone($this->context->timezone())->format('d/m/Y H:i') : ''), actor: $actor);

            return $this->state($quote);
        });
    }

    public function remove(string $quoteKey, string $offerKey, User $actor): void
    {
        DB::transaction(function () use ($quoteKey, $offerKey, $actor): void {
            $quote = $this->quote($quoteKey, $actor, self::HOLDABLE, true);
            $offer = $this->offer($quote, $offerKey);

            if ($offer->status === 'emitida') {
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
            ->lock('for no key update')->first(['id', 'provider', 'offer_ref', 'status', 'summary', 'offer_expires_at']);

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
            ->get(['id', 'provider', 'kind', 'offer_ref', 'summary', 'net_amount', 'sell_amount', 'currency', 'offer_expires_at', 'pnr', 'status']);
        $active = $offers->whereIn('status', ['cotizada', 'retenida', 'emitida']);
        $expired = $this->expired($quote);
        $editable = ! $expired && in_array($quote->status, self::EDITABLE, true);
        $holdable = ! $expired && in_array($quote->status, self::HOLDABLE, true);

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
            'available' => IntegrationReadiness::usable('travel_inventory'),
            'unavailable_message' => IntegrationReadiness::usable('travel_inventory') ? null : ProductName::text('Las ofertas de aéreo y hotel estarán disponibles cuando {producto} active un GDS o banco de camas.'),
            'external_offers' => $offers->map(fn (object $row) => [
                'id' => $row->id,
                'provider' => $row->provider,
                'kind' => $row->kind,
                'kind_label' => self::KINDS[$row->kind] ?? $row->kind,
                'offer_ref' => $row->offer_ref,
                'summary' => $row->summary,
                'net_amount' => (string) $row->net_amount,
                'sell_amount' => (string) $row->sell_amount,
                'currency' => $row->currency,
                'offer_expires_at' => $row->offer_expires_at ? Carbon::parse((string) $row->offer_expires_at)->toIso8601String() : null,
                'pnr' => $row->pnr,
                'status' => $row->status,
                'status_label' => self::STATUSES[$row->status] ?? $row->status,
                'can_hold' => $holdable && $row->status === 'cotizada',
                'can_remove' => in_array($quote->status, self::HOLDABLE, true) && $row->status !== 'emitida',
            ])->values()->all(),
            'external_total' => (string) $active->reduce(fn ($carry, object $row) => $carry->plus((string) $row->sell_amount), Decimal::round2('0')),
        ];
    }
}
