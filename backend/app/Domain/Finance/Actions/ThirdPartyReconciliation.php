<?php

declare(strict_types=1);

namespace App\Domain\Finance\Actions;

use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Contracts\TravelInventory;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Quotes\Support\ThirdPartyPricing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Money\Decimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ThirdPartyReconciliation
{
    public const STATUSES = ['pendiente' => 'Por conciliar', 'conciliada' => 'Conciliada', 'diferencia' => 'Con diferencia', 'sin_proveedor' => 'Sin proveedor vinculado'];

    private const OPEN = ['pendiente', 'diferencia', 'sin_proveedor'];

    private const LIMIT = 500;

    public function __construct(
        private readonly TravelInventory $inventory,
        private readonly AuditLogger $audit,
        private readonly SyncServicePayables $payables,
        private readonly ThirdPartyPricing $pricing,
    ) {}

    public function overview(?string $status = null): array
    {
        $rows = $this->rows()->when($status !== null && isset(self::STATUSES[$status]), fn ($query) => $query->where('o.reconciliation_status', $status))->limit(self::LIMIT)->get();
        $counts = DB::table('quote_external_offers')->whereIn('status', ['emitida', 'anulada'])->whereNotNull('reconciliation_status')
            ->selectRaw('reconciliation_status, count(*) as total')->groupBy('reconciliation_status')->pluck('total', 'reconciliation_status');

        return [
            'rows' => $rows->map(fn (object $row): array => $this->present($row))->values()->all(),
            'kpis' => collect(self::STATUSES)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label, 'count' => (int) ($counts[$key] ?? 0)])->values()->all(),
            'provider_linked' => $this->pricing->providerId() !== null,
            'available' => IntegrationReadiness::usable('travel_inventory'),
        ];
    }

    public function run(?User $actor = null): array
    {
        $summary = ['checked' => 0, 'conciliada' => 0, 'diferencia' => 0, 'sin_proveedor' => 0, 'errores' => 0];

        if (! IntegrationReadiness::usable('travel_inventory')) {
            return $summary;
        }

        $offers = $this->rows()->where('o.status', 'emitida')->whereIn('o.reconciliation_status', self::OPEN)->limit(self::LIMIT)->get();

        foreach ($offers as $offer) {
            $summary['checked']++;
            $result = $this->inventory->booking((string) $offer->provider, (string) $offer->pnr);

            if (! $result->ok) {
                $summary['errores']++;
                DB::table('quote_external_offers')->where('id', $offer->id)->update(['reconciliation_note' => mb_substr('No pudimos consultar al proveedor: '.($result->message ?? 'sin respuesta'), 0, 300), 'updated_at' => now()]);

                continue;
            }

            [$status, $note, $confirmed] = $this->compare($offer, $result->status, $result->payload);
            $summary[$status]++;
            DB::table('quote_external_offers')->where('id', $offer->id)->update([
                'reconciliation_status' => $status,
                'reconciliation_note' => $note,
                'provider_confirmed_net' => $confirmed,
                'reconciled_at' => $status === 'conciliada' ? now() : null,
                'updated_at' => now(),
            ]);

            if ($status !== $offer->reconciliation_status) {
                $this->audit->log('Reserva', (string) $offer->reservation_code, 'conciliar_oferta', $offer->reconciliation_status, mb_substr(self::STATUSES[$status].' · '.$offer->pnr.($note !== null ? ' · '.$note : ''), 0, 500), actor: $actor);
            }
        }

        return $summary;
    }

    public function accept(string $offerId, User $actor): array
    {
        return DB::transaction(function () use ($offerId, $actor): array {
            $offer = $this->rows()->where('o.id', $offerId)->lock('for no key update of o')->first();

            if ($offer === null) {
                throw ApiException::notFound('La reserva con el proveedor no existe.');
            }

            if ($offer->reconciliation_status !== 'diferencia' || $offer->provider_confirmed_net === null) {
                throw ApiException::conflict('RECONCILIATION_NOT_PENDING', 'Solo se acepta el monto del proveedor cuando la conciliación encontró una diferencia de importe.');
            }

            $payable = DB::table('fin_payables')->where('reservation_service_id', $offer->service_id)->where('kind', 'servicio')->whereNull('deleted_at')->where('status', '<>', 'cancelada')->orderByDesc('created_at')->first(['id', 'code', 'status', 'approved_at', 'paid_amount']);

            if ($payable !== null && ! SyncServicePayables::pending($payable)) {
                throw ApiException::conflict('PAYABLE_LOCKED', 'La cuenta por pagar '.$payable->code.' ya está aprobada o pagada: registra la diferencia como costo adicional de la reserva.');
            }

            $before = Decimal::display((string) $offer->cost_amount, (string) $offer->service_currency);
            DB::table('booking_reservation_services')->where('id', $offer->service_id)->update(['cost_amount' => (string) Decimal::round2((string) $offer->provider_confirmed_net), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            DB::table('quote_external_offers')->where('id', $offer->id)->update(['provider_net_amount' => (string) Decimal::round2((string) $offer->provider_confirmed_net), 'reconciliation_status' => 'conciliada', 'reconciliation_note' => 'Se aceptó el monto del proveedor.', 'reconciled_at' => now(), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->payables->handle((string) $offer->reservation_id, $actor);
            $this->audit->log('Reserva', (string) $offer->reservation_code, 'aceptar_monto_proveedor', $before, Decimal::display((string) $offer->provider_confirmed_net, (string) $offer->service_currency).' · '.$offer->pnr, actor: $actor);

            return $this->present($this->rows()->where('o.id', $offerId)->first());
        });
    }

    private function compare(object $offer, string $providerStatus, array $payload): array
    {
        if ($providerStatus === 'cancelada') {
            return ['diferencia', 'El proveedor la tiene anulada y en la reserva sigue activa: cancela el servicio en la reserva.', null];
        }

        $currency = (string) ($payload['currency'] ?? $offer->service_currency);
        $net = isset($payload['net_amount']) && is_numeric($payload['net_amount']) ? Decimal::round2((string) $payload['net_amount']) : null;

        if ($net === null) {
            return ['diferencia', 'El proveedor no informó el importe de la reserva: revísala en su sistema.', null];
        }

        if ($currency !== $offer->service_currency) {
            return ['diferencia', 'El proveedor cobra en '.$currency.' y el servicio está en '.$offer->service_currency.'.', null];
        }

        if (! $net->isEqualTo(Decimal::round2((string) $offer->cost_amount))) {
            return ['diferencia', 'El proveedor cobra '.Decimal::display((string) $net, $currency).' y el costo registrado es '.Decimal::display((string) $offer->cost_amount, $currency).'.', (string) $net];
        }

        if ($offer->payable_amount !== null && ! Decimal::round2((string) $offer->payable_amount)->isEqualTo($net)) {
            return ['diferencia', 'La cuenta por pagar '.$offer->payable_code.' es de '.Decimal::display((string) $offer->payable_amount, (string) $offer->payable_currency).' y el proveedor cobra '.Decimal::display((string) $net, $currency).'.', (string) $net];
        }

        if ($offer->provider_id === null) {
            return ['sin_proveedor', 'El importe coincide, pero el servicio no tiene proveedor de tu catálogo: vincúlalo en Configuración › Políticas comerciales para generar la cuenta por pagar.', (string) $net];
        }

        return ['conciliada', null, (string) $net];
    }

    private function rows(): Builder
    {
        return DB::table('quote_external_offers as o')
            ->join('booking_reservations as r', 'r.id', '=', 'o.reservation_id')
            ->leftJoin('booking_reservation_services as s', 's.id', '=', 'o.reservation_service_id')
            ->leftJoin('fin_payables as p', fn ($join) => $join->on('p.reservation_service_id', '=', 'o.reservation_service_id')->where('p.kind', 'servicio')->whereNull('p.deleted_at')->where('p.status', '<>', 'cancelada'))
            ->leftJoin('fin_payables as pp', 'pp.id', '=', 'o.penalty_payable_id')
            ->whereIn('o.status', ['emitida', 'anulada'])
            ->whereNull('r.deleted_at')
            ->orderByDesc('o.updated_at')
            ->select([
                'o.id', 'o.provider', 'o.kind', 'o.summary', 'o.pnr', 'o.status', 'o.sell_amount', 'o.currency', 'o.provider_net_amount', 'o.provider_currency', 'o.fx_rate', 'o.markup_pct',
                'o.reconciliation_status', 'o.reconciliation_note', 'o.provider_confirmed_net', 'o.reconciled_at', 'o.penalty_amount', 'o.cancelled_at', 'o.reservation_id',
                'r.code as reservation_code', 's.id as service_id', 's.code as service_code', 's.cost_amount', 's.currency as service_currency', 's.provider_id',
                'p.code as payable_code', 'p.amount as payable_amount', 'p.currency as payable_currency', 'p.status as payable_status',
                'pp.code as penalty_payable_code',
            ]);
    }

    private function present(object $row): array
    {
        return [
            'id' => $row->id,
            'provider' => $row->provider,
            'kind' => $row->kind,
            'summary' => $row->summary,
            'pnr' => $row->pnr,
            'status' => $row->status,
            'reservation_code' => $row->reservation_code,
            'service_code' => $row->service_code,
            'cost_amount' => $row->cost_amount !== null ? (string) $row->cost_amount : null,
            'cost_currency' => $row->service_currency,
            'sell_amount' => (string) $row->sell_amount,
            'sell_currency' => $row->currency,
            'markup_pct' => $row->markup_pct !== null ? (string) $row->markup_pct : null,
            'fx_rate' => $row->fx_rate !== null ? (string) $row->fx_rate : null,
            'payable' => $row->payable_code !== null ? ['code' => $row->payable_code, 'amount' => (string) $row->payable_amount, 'currency' => $row->payable_currency, 'status' => $row->payable_status] : null,
            'penalty_amount' => $row->penalty_amount !== null ? (string) $row->penalty_amount : null,
            'penalty_payable_code' => $row->penalty_payable_code,
            'cancelled_at' => $row->cancelled_at !== null ? Carbon::parse((string) $row->cancelled_at)->toIso8601String() : null,
            'reconciliation_status' => $row->reconciliation_status,
            'reconciliation_label' => self::STATUSES[$row->reconciliation_status] ?? null,
            'reconciliation_note' => $row->reconciliation_note,
            'provider_confirmed_net' => $row->provider_confirmed_net !== null ? (string) $row->provider_confirmed_net : null,
            'reconciled_at' => $row->reconciled_at !== null ? Carbon::parse((string) $row->reconciled_at)->toIso8601String() : null,
            'can_accept' => $row->reconciliation_status === 'diferencia' && $row->provider_confirmed_net !== null,
        ];
    }
}
