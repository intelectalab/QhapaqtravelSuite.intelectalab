<?php

declare(strict_types=1);

namespace App\Domain\Finance\Actions;

use App\Domain\Booking\Rules\RuleResolver;
use App\Domain\Finance\Support\PaymentFees;
use App\Domain\Finance\Support\ReceivableLedger;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Sequences\SequenceService;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Showcase\Support\GatewayFees;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CardSurcharges
{
    public const CONCEPT = 'Recargo por pago con tarjeta';

    public const RULE = 'R-PAY-FEE';

    public function __construct(
        private readonly RuleResolver $rules,
        private readonly PaymentFees $fees,
        private readonly SequenceService $sequences,
        private readonly TenantContext $context,
        private readonly ReceivableLedger $ledger,
        private readonly AuditLogger $audit,
    ) {}

    public function quote(string $amount, string $currency): ?string
    {
        $base = Decimal::money($amount);

        if (! $base->isPositive()) {
            return null;
        }

        if ($this->rules->on(self::RULE)) {
            $surcharge = $base->multipliedBy(Decimal::of((string) $this->rules->param(self::RULE, 'cardPct')))->dividedBy(100, 2, RoundingMode::HALF_UP);
        } else {
            $account = $this->fees->account(null, trim($currency));

            if ($account === null || ! $account->pass_fee_to_customer) {
                return null;
            }

            $surcharge = $base->minus(GatewayFees::estimate($account, $base, trim($currency))['net']);
        }

        return $surcharge->isPositive() ? (string) Decimal::round2($surcharge) : null;
    }

    public function breakdown(string $amount, string $currency): ?array
    {
        $surcharge = $this->quote($amount, $currency);

        return $surcharge === null ? null : ['amount' => $surcharge, 'total' => self::total($amount, $surcharge)];
    }

    public static function total(string $amount, ?string $surcharge): string
    {
        return $surcharge === null ? $amount : (string) Decimal::round2(BigDecimal::of($amount)->plus($surcharge));
    }

    public function record(string $reservationId, string $surcharge, string $currency, ?string $txn, string $origin, ?string $actorId = null): string
    {
        $reservation = DB::table('booking_reservations')->where('id', $reservationId)->first(['id', 'code', 'client_id', 'currency', 'fx_rate']);
        $today = Carbon::now($this->context->timezone())->toDateString();
        $receivableId = (string) Str::uuid7();
        $receivableCode = $this->sequences->next('receivable');
        $paymentId = (string) Str::uuid7();
        DB::table('fin_receivables')->insert([
            'id' => $receivableId,
            'tenant_id' => $this->context->idOrFail(),
            'code' => $receivableCode,
            'reservation_id' => $reservation->id,
            'client_id' => $reservation->client_id,
            'kind' => 'cargo',
            'concept' => Str::limit(self::CONCEPT." · {$origin}", 250),
            'amount' => $surcharge,
            'currency' => $currency,
            'fx_rate' => $reservation->fx_rate ?? 1,
            'due_date' => $today,
            'status' => 'abierta',
        ]);
        DB::table('fin_payments')->insert([
            'id' => $paymentId,
            'tenant_id' => $this->context->idOrFail(),
            'code' => $this->sequences->next('payment'),
            'reservation_id' => $reservation->id,
            'receivable_id' => $receivableId,
            'kind' => 'cobro',
            'source' => 'ecommerce',
            'method' => 'tarjeta_e_commerce',
            'amount' => $surcharge,
            'currency' => $currency,
            'fx_rate' => $currency === 'PEN' ? null : ($reservation->fx_rate ?? null),
            'paid_on' => $today,
            'reference' => $txn,
            'note' => self::CONCEPT.", {$origin}. Se cobró en la misma operación de la pasarela.",
            'status' => 'aplicado',
        ]);
        DB::table('fin_payment_applications')->insert(['payment_id' => $paymentId, 'receivable_id' => $receivableId, 'amount' => $surcharge, 'applied_at' => now()]);

        if (trim((string) $reservation->currency) === $currency) {
            DB::table('booking_reservations')->where('id', $reservation->id)->update(['total_amount' => DB::raw('total_amount + '.Decimal::money($surcharge)), 'updated_at' => now()]);
        }

        $this->ledger->recalculate($receivableId, null);
        $this->audit->log('Cuenta por cobrar', $receivableCode, 'recargo_tarjeta', null, "{$reservation->code} · {$currency} {$surcharge} · {$origin}");

        return $paymentId;
    }
}
