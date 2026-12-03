<?php

declare(strict_types=1);

namespace App\Domain\Finance\Actions;

use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Contracts\PaymentGateway;
use App\Domain\Integrations\Payments\AgencyPaymentGateways;
use App\Domain\Integrations\Payments\ConnectorCatalog;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Concurrency\IfMatch;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Money\Decimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class GatewayRefunds
{
    public const FULL_ONLY = ['niubiz'];

    public const CARD_METHODS = ['tarjeta_e_commerce'];

    public function __construct(
        private readonly AgencyPaymentGateways $gateways,
        private readonly PaymentWorkflow $workflow,
        private readonly AuditLogger $audit,
    ) {}

    public function sources(string $reservationId, string $currency): array
    {
        return $this->candidates(collect([$reservationId]), $currency)->get($reservationId, []);
    }

    public function sourcesFor(Collection $refunds): array
    {
        $byCurrency = $refunds->groupBy('currency');
        $out = [];

        foreach ($byCurrency as $currency => $rows) {
            foreach ($this->candidates($rows->pluck('reservation_id')->unique()->values(), (string) $currency) as $reservation => $options) {
                $out[$reservation.'|'.$currency] = $options;
            }
        }

        return $out;
    }

    public function refund(string $code, string $sourceCode, ?int $lockVersion, User $actor): array
    {
        return DB::transaction(function () use ($code, $sourceCode, $lockVersion, $actor): array {
            $refund = DB::table('fin_payments')->where('code', $code)->lockForUpdate()->first() ?? throw ApiException::notFound('El pago no existe.');

            if ($lockVersion !== null) {
                IfMatch::assertMatches($lockVersion, (int) $refund->lock_version, 'El reembolso');
            }

            if ($refund->kind !== 'reembolso' || $refund->status !== 'pendiente') {
                throw ApiException::conflict('FIN-REFUND', 'Solo se devuelven por la pasarela los reembolsos pendientes.');
            }

            $source = DB::table('fin_payments')->where('code', $sourceCode)->lockForUpdate()->first();
            $option = $source === null ? null : collect($this->sources((string) $refund->reservation_id, (string) $refund->currency))->firstWhere('code', $source->code);

            if ($source === null || $option === null) {
                throw ApiException::unprocessable('FIN-REFUND-SOURCE', 'Elige un cobro con tarjeta de la misma reserva y moneda que pasó por la pasarela.', ['field' => 'source']);
            }

            $amount = Decimal::money((string) $refund->amount);

            if ($amount->isGreaterThan($option['refundable'])) {
                throw ApiException::unprocessable('FIN-REFUND-AMOUNT', 'El reembolso supera lo que queda por devolver de ese cobro ('.Decimal::display($option['refundable'], (string) $refund->currency).').', ['field' => 'source']);
            }

            if ($option['full_only'] && ! $amount->isEqualTo(Decimal::money((string) $source->amount))) {
                throw ApiException::unprocessable('FIN-REFUND-FULL', $option['gateway'].' solo anula la venta completa. Para una devolución parcial hazla desde su portal y regístrala como hecha.', ['field' => 'source']);
            }

            $result = $this->gateway($option)->refund((string) $source->reference, (string) $amount, (string) $refund->currency, 'Reembolso '.$refund->code);

            if (! $result->ok) {
                $this->audit->logOutsideTransaction('Pago', (string) $refund->code, 'reembolso_rechazado_pasarela', null, $option['gateway'].' · '.mb_substr((string) $result->message, 0, 160));

                throw ApiException::conflict('FIN-REFUND-GATEWAY', $result->message ?? $option['gateway'].' no aceptó la devolución.', ['transient' => $result->errorClass === 'transitorio']);
            }

            $reference = mb_substr((string) ($result->externalId ?? $source->reference), 0, 120);
            DB::table('fin_payments')->where('id', $refund->id)->update(['refund_source_id' => $source->id, 'gateway_refund_ref' => $reference, 'reference' => mb_substr($reference, 0, 80), 'method' => 'Devolución a la tarjeta']);
            $this->workflow->confirm((string) $refund->code, null, $actor);
            $this->audit->log('Pago', (string) $refund->code, 'reembolso_por_pasarela', 'pendiente', $option['gateway'].' · '.$source->code.' · '.Decimal::display($amount, (string) $refund->currency).' · '.$reference, actor: $actor);

            return ['code' => $refund->code, 'source' => $source->code, 'gateway' => $option['gateway'], 'reference' => $reference, 'amount' => (string) $amount, 'currency' => $refund->currency];
        });
    }

    private function candidates(Collection $reservationIds, string $currency): Collection
    {
        if ($reservationIds->isEmpty()) {
            return collect();
        }

        $connected = $this->gateways->connected();
        $payments = DB::table('fin_payments as p')->leftJoin('fin_payment_fees as f', 'f.payment_id', '=', 'p.id')->leftJoin('fin_gateway_accounts as g', 'g.id', '=', 'f.gateway_account_id')
            ->whereIn('p.reservation_id', $reservationIds->all())->where('p.currency', $currency)->where('p.kind', 'cobro')->whereIn('p.method', self::CARD_METHODS)
            ->whereIn('p.status', ['confirmado', 'aplicado'])->whereNotNull('p.reference')
            ->orderBy('p.paid_on')->get(['p.id', 'p.code', 'p.reservation_id', 'p.amount', 'p.paid_on', 'p.reference', 'g.id as account_id', 'g.provider']);

        if ($payments->isEmpty()) {
            return collect();
        }

        $refunded = DB::table('fin_payments')->whereIn('refund_source_id', $payments->pluck('id')->all())->where('status', 'confirmado')
            ->groupBy('refund_source_id')->selectRaw('refund_source_id, sum(amount) as total')->pluck('total', 'refund_source_id');

        return $payments->map(function (object $payment) use ($connected, $refunded): ?array {
            $connector = $payment->provider !== null && ConnectorCatalog::has((string) $payment->provider);

            if (! $connector && $connected) {
                return null;
            }

            $refundable = Decimal::money((string) $payment->amount)->minus(Decimal::money((string) ($refunded[$payment->id] ?? '0')));
            $fullOnly = $connector && in_array($payment->provider, self::FULL_ONLY, true);

            if (! $refundable->isPositive() || ($fullOnly && isset($refunded[$payment->id]))) {
                return null;
            }

            return [
                'code' => $payment->code,
                'reservation_id' => (string) $payment->reservation_id,
                'paid_on' => $payment->paid_on,
                'amount' => Decimal::toApi((string) $payment->amount),
                'refundable' => $refundable,
                'gateway' => $connector ? ConnectorCatalog::label((string) $payment->provider) : 'Pasarela de prueba',
                'account_id' => $connector ? (string) $payment->account_id : null,
                'full_only' => $fullOnly,
            ];
        })->filter()->groupBy('reservation_id')->map(fn (Collection $rows): array => $rows->values()->all());
    }

    private function gateway(array $option): PaymentGateway
    {
        if ($option['account_id'] === null) {
            return app(PaymentGateway::class);
        }

        $account = $this->gateways->find($option['account_id']) ?? throw ApiException::conflict('FIN-REFUND-GATEWAY', 'La cuenta de '.$option['gateway'].' ya no tiene credenciales. Revísala en Finanzas › Pasarelas.');

        return $this->gateways->connector($account);
    }

    public static function present(array $option): array
    {
        return [...array_diff_key($option, ['reservation_id' => true, 'account_id' => true]), 'refundable' => Decimal::toApi($option['refundable'])];
    }
}
