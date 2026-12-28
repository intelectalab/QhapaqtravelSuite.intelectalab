<?php

declare(strict_types=1);

namespace App\Domain\Site\Actions;

use App\Domain\Finance\Actions\CardSurcharges;
use App\Domain\Finance\Events\PaymentApplied;
use App\Domain\Finance\Support\PaymentFees;
use App\Domain\Finance\Support\ReceivableLedger;
use App\Domain\Portal\Support\PortalAccount;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Sequences\SequenceService;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Site\Support\CardPayments;
use App\Domain\Site\Support\CheckoutRules;
use App\Domain\Site\Support\CheckoutTerms;
use App\Domain\Site\Support\SiteAccountDirectory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SiteAccountPayment
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SequenceService $sequences,
        private readonly ReceivableLedger $ledger,
        private readonly AuditLogger $audit,
        private readonly CardPayments $cards,
        private readonly PaymentFees $fees,
        private readonly CardSurcharges $surcharges,
    ) {}

    public function session(PortalAccount $account, string $code): array
    {
        if ($account->isPassenger()) {
            throw ApiException::forbidden('PORTAL_CUSTOMER_ONLY', 'Los pagos los hace quien compró el viaje.');
        }

        [$receivable, $amount] = $this->payable($account, $code, false);
        $surcharge = $this->surcharges->quote((string) $amount, (string) $receivable->currency);
        $this->cards->rememberIntent('receivable', (string) $receivable->code, ['amount' => (string) $amount, 'surcharge' => $surcharge, 'currency' => (string) $receivable->currency, 'user' => (string) $account->user->getKey()]);

        return [...$this->cards->openSession('receivable', (string) $receivable->code, CardSurcharges::total((string) $amount, $surcharge), (string) $receivable->currency, (string) ($account->user->email ?? ''), null), 'receivable' => (string) $receivable->code, 'surcharge' => $surcharge];
    }

    private function payable(PortalAccount $account, string $code, bool $lock): array
    {
        $query = DB::table('fin_receivables')->where('code', $code)->where('client_id', $account->client->id)->whereNull('deleted_at');
        $receivable = ($lock ? $query->lockForUpdate() : $query)->first();

        if ($receivable === null || in_array($receivable->status, ['cancelada', 'pagada'], true)) {
            throw ApiException::notFound('No encontramos una cuota pendiente con ese código en tu cuenta.');
        }

        $amount = SiteAccountDirectory::payable($receivable, SiteAccountDirectory::pending((string) $receivable->id));

        if (! $amount->isPositive()) {
            throw ApiException::conflict('SIT-BR-20', 'Ya informaste un pago que cubre esta cuota; lo estamos validando.');
        }

        return [$receivable, $amount];
    }

    public function pay(PortalAccount $account, string $code, array $data): array
    {
        if ($account->isPassenger()) {
            throw ApiException::forbidden('PORTAL_CUSTOMER_ONLY', 'Los pagos los hace quien compró el viaje.');
        }

        $payment = CheckoutRules::retry($data);

        return DB::transaction(function () use ($account, $code, $payment): array {
            [$receivable, $amount] = $this->payable($account, $code, true);

            $method = (string) $payment['method'];
            CheckoutTerms::assertMethod($method, (string) $receivable->currency);
            $surcharge = $method === 'tarjeta' ? $this->surcharges->quote((string) $amount, (string) $receivable->currency) : null;
            $charged = CardSurcharges::total((string) $amount, $surcharge);
            $card = $method === 'tarjeta' ? $this->cards->charge('receivable', (string) $receivable->code, $charged, (string) $receivable->currency, (string) ($account->user->email ?? ''), (string) $payment['card_token'], $payment['session_id'] ?? null) : null;
            $result = $method === 'tarjeta' ? ($card['approved'] ? 'aprobado' : 'rechazado') : 'por_validar';
            $txn = $card['txn'] ?? null;
            $orderId = DB::table('booking_reservations')->where('id', $receivable->reservation_id)->value('ecom_order_id');
            $paymentId = null;

            if ($result === 'aprobado' && $txn !== null) {
                $this->lockTransaction((string) $txn);
                $this->cards->forgetIntent('receivable', (string) $receivable->code);

                if ($this->settledBy((string) $receivable->id, (string) $txn) !== null) {
                    return ['result' => 'aprobado', 'amount' => (string) $amount, 'currency' => $receivable->currency, 'message' => 'Pago aprobado. Te enviamos el comprobante por correo.'];
                }
            }

            if ($result !== 'rechazado') {
                $paymentId = $this->record($receivable, (string) $amount, $method === 'tarjeta' ? 'tarjeta_e_commerce' : $method, $result === 'aprobado' ? 'aplicado' : 'pendiente', $result === 'aprobado' ? $txn : $payment['operation_ref'], $result === 'aprobado' ? "Pago en línea de la cuota {$receivable->code} desde Mi cuenta (pasarela {$this->cards->gatewayName()})." : "Pago informado desde Mi cuenta para la cuota {$receivable->code}. Por validar.", (string) $account->user->getKey(), $surcharge);
            }

            if ($orderId) {
                DB::table('channel_ecom_payment_attempts')->insert([
                    'order_id' => $orderId,
                    'attempted_at' => now(),
                    'method' => $method,
                    'card_masked' => $card['masked'] ?? null,
                    'operation_ref' => $method === 'tarjeta' ? null : $payment['operation_ref'],
                    'result' => $result,
                    'gateway_code' => $card['code'] ?? null,
                    'message' => $card['message'] ?? 'Pago informado; lo validamos en un plazo de 4 horas hábiles.',
                    'gateway_txn_id' => $txn,
                    'amount' => $charged,
                    'currency' => $receivable->currency,
                    'payment_id' => $paymentId,
                ]);
            }

            $label = CheckoutTerms::METHODS[$method]." · {$receivable->currency} {$charged}".($surcharge === null ? '' : " (recargo {$surcharge})");
            $this->audit->log('Cuenta por cobrar', (string) $receivable->code, match ($result) {
                'aprobado' => 'pago_en_linea',
                'rechazado' => 'pago_rechazado',
                default => 'pago_informado',
            }, after: $result === 'rechazado' ? "{$label} · código {$card['code']}" : $label);

            return [
                'result' => $result,
                'amount' => $charged,
                'currency' => $receivable->currency,
                'message' => match ($result) {
                    'aprobado' => 'Pago aprobado. Te enviamos el comprobante por correo.',
                    'rechazado' => (string) $card['message'],
                    default => 'Recibimos tu número de operación. Validamos el pago en un plazo de 4 horas hábiles.',
                },
            ];
        });
    }

    public function settleFromGateway(string $code, string $txn, string $gateway): array
    {
        return DB::transaction(function () use ($code, $txn, $gateway): array {
            $this->lockTransaction($txn);
            $receivable = DB::table('fin_receivables')->where('code', $code)->whereNull('deleted_at')->lockForUpdate()->first();

            if ($receivable === null) {
                $this->audit->log('Cuenta por cobrar', $code, 'webhook_pago', null, "Cuota inexistente · {$gateway} · {$txn}");

                return ['result' => 'sin_efecto'];
            }

            $existing = $this->settledBy((string) $receivable->id, $txn);

            if ($existing !== null) {
                return ['result' => 'aprobado', 'duplicate' => true, 'payment' => $existing];
            }

            $intent = $this->cards->intent('receivable', $code);

            if ($intent === null || ($intent['currency'] ?? null) !== $receivable->currency) {
                $this->audit->log('Cuenta por cobrar', $code, 'webhook_pago', null, "Pago aprobado sin datos de la sesión; aplícalo a mano · {$gateway} · {$txn}");

                return ['result' => 'sin_efecto'];
            }

            $amount = Decimal::money($intent['amount']);
            $open = SiteAccountDirectory::payable($receivable, SiteAccountDirectory::pending((string) $receivable->id));
            $applies = ! in_array($receivable->status, ['cancelada', 'pagada'], true) && $open->isGreaterThanOrEqualTo($amount);
            $paymentId = $this->record($receivable, (string) $amount, 'tarjeta_e_commerce', $applies ? 'aplicado' : 'confirmado', $txn, "Pago en línea de la cuota {$receivable->code} confirmado por la pasarela {$gateway} después de cerrar la ventana.".($applies ? '' : ' La cuota ya no tenía ese saldo: aplícalo desde Finanzas › Pagos.'), isset($intent['user']) ? (string) $intent['user'] : null, $intent['surcharge'] ?? null);
            $this->cards->forgetIntent('receivable', $code);
            $paymentCode = (string) DB::table('fin_payments')->where('id', $paymentId)->value('code');
            $this->audit->log('Cuenta por cobrar', (string) $receivable->code, 'pago_en_linea', null, "Confirmado por la pasarela · {$paymentCode} · {$receivable->currency} {$amount} · {$txn}".($applies ? '' : ' · sin aplicar'));

            return ['result' => 'aprobado', 'payment' => $paymentCode, 'applied' => $applies];
        });
    }

    private function record(object $receivable, string $amount, string $method, string $status, ?string $reference, string $note, ?string $actorId, ?string $surcharge = null): string
    {
        $paymentId = (string) Str::uuid7();
        DB::table('fin_payments')->insert([
            'id' => $paymentId,
            'tenant_id' => $this->context->idOrFail(),
            'code' => $this->sequences->next('payment'),
            'reservation_id' => $receivable->reservation_id,
            'receivable_id' => $receivable->id,
            'kind' => 'cobro',
            'source' => 'ecommerce',
            'method' => $method,
            'amount' => $amount,
            'currency' => $receivable->currency,
            'fx_rate' => $receivable->fx_rate ?? null,
            'paid_on' => Carbon::now($this->context->timezone())->toDateString(),
            'reference' => $reference,
            'note' => $note,
            'status' => $status,
        ]);

        if ($method === 'tarjeta_e_commerce' && $status !== 'pendiente') {
            $extra = $surcharge === null ? null : $this->surcharges->record((string) $receivable->reservation_id, $surcharge, trim((string) $receivable->currency), $reference, "cuota {$receivable->code}", $actorId);
            $this->fees->record(array_values(array_filter([$paymentId, $extra])));

            if ($extra !== null) {
                PaymentApplied::dispatch($extra, $actorId);
            }
        }

        if ($status === 'aplicado') {
            DB::table('fin_payment_applications')->insert(['payment_id' => $paymentId, 'receivable_id' => $receivable->id, 'amount' => $amount, 'applied_at' => now()]);
            $this->ledger->recalculate((string) $receivable->id, null);
            PaymentApplied::dispatch($paymentId, $actorId);
        }

        return $paymentId;
    }

    private function settledBy(string $receivableId, string $txn): ?string
    {
        $code = DB::table('fin_payments')->where('receivable_id', $receivableId)->where('kind', 'cobro')->where('reference', $txn)->whereNotIn('status', ['rechazado', 'revertido'])->value('code');

        return $code === null ? null : (string) $code;
    }

    private function lockTransaction(string $txn): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["{$this->context->idOrFail()}:gateway_txn:{$txn}"]);
    }
}
