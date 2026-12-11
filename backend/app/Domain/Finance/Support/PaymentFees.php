<?php

declare(strict_types=1);

namespace App\Domain\Finance\Support;

use App\Domain\Integrations\Payments\AgencyPaymentGateways;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Showcase\Support\GatewayFees;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PaymentFees
{
    public function __construct(private readonly AgencyPaymentGateways $gateways) {}

    public function record(array $paymentIds, ?string $accountId = null): int
    {
        $payments = DB::table('fin_payments')->whereIn('id', $paymentIds)->whereNotIn('id', DB::table('fin_payment_fees')->select('payment_id'))->orderBy('created_at')->get(['id', 'amount', 'currency']);

        if ($payments->isEmpty()) {
            return 0;
        }

        $account = $this->account($accountId, (string) $payments->first()->currency);

        if ($account === null) {
            return 0;
        }

        $first = true;

        foreach ($payments as $payment) {
            $totals = GatewayFees::estimate($account, (string) $payment->amount, (string) $payment->currency, $first);
            $first = false;

            if (Decimal::of($totals['net'])->isNegative()) {
                continue;
            }

            DB::table('fin_payment_fees')->insert([
                'id' => (string) Str::uuid7(),
                'payment_id' => $payment->id,
                'gateway_account_id' => $account->id,
                'currency' => $payment->currency,
                'status' => 'estimado',
                'passed_to_customer' => (bool) $account->pass_fee_to_customer,
                ...$totals,
            ]);
        }

        return $payments->count();
    }

    public function costByReservation(array $reservationIds): Collection
    {
        if ($reservationIds === []) {
            return collect();
        }

        $rows = DB::table('fin_payment_fees as f')->join('fin_payments as p', 'p.id', '=', 'f.payment_id')
            ->whereIn('p.reservation_id', $reservationIds)->where('p.kind', 'cobro')->whereNotIn('p.status', ['revertido', 'rechazado'])
            ->get(['p.id', 'p.amount', 'p.reservation_id', 'f.currency', 'p.fx_rate', DB::raw('f.fee + f.fee_tax + f.fx_spread as cost')]);
        $refunded = TreasurySettings::refundFeeMode() === 'se_recupera' ? $this->refunded($rows->pluck('id')->all()) : collect();

        return $rows->groupBy('reservation_id')
            ->map(fn (Collection $group): BigDecimal => $group->reduce(fn (BigDecimal $sum, object $row) => $sum->plus($this->kept($row, (string) ($refunded[$row->id] ?? '0'))->multipliedBy($row->currency === 'PEN' ? '1' : (string) ($row->fx_rate ?: 1))->toScale(2, RoundingMode::HALF_UP)), BigDecimal::zero()->toScale(2)));
    }

    private function kept(object $row, string $refunded): BigDecimal
    {
        $cost = Decimal::of((string) $row->cost);
        $amount = Decimal::of((string) $row->amount);

        if (! $amount->isPositive() || ! Decimal::of($refunded)->isPositive()) {
            return $cost;
        }

        $share = BigDecimal::min(Decimal::of($refunded), $amount)->dividedBy($amount, 6, RoundingMode::HALF_UP);

        return $cost->minus($cost->multipliedBy($share))->toScale(6, RoundingMode::HALF_UP);
    }

    private function refunded(array $paymentIds): Collection
    {
        return $paymentIds === [] ? collect() : DB::table('fin_payments')->whereIn('refund_source_id', $paymentIds)->where('kind', 'reembolso')->where('status', 'confirmado')
            ->groupBy('refund_source_id')->selectRaw('refund_source_id, sum(amount) as total')->pluck('total', 'refund_source_id');
    }

    private function account(?string $accountId, string $currency): ?object
    {
        $id = $accountId ?? $this->gateways->account($currency)?->id;

        if ($id !== null) {
            return DB::table('fin_gateway_accounts')->where('id', $id)->first();
        }

        return DB::table('fin_gateway_accounts')->where('status', 'activa')->where('provider', 'pasarela_local')
            ->orderByRaw('case when currency = ? then 0 else 1 end', [$currency])->orderByDesc('updated_at')->first();
    }
}
