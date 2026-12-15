<?php

declare(strict_types=1);

namespace App\Domain\Operations\Actions;

use App\Domain\Crm\Support\CodeSequence;
use App\Domain\Finance\Actions\TreasuryOperations;
use App\Domain\Finance\Support\Consolidation;
use App\Domain\Finance\Support\TreasuryDirectory;
use App\Domain\Iam\Models\User;
use App\Domain\Operations\Support\CashAdvanceDirectory;
use App\Domain\Operations\Support\OperationsSettings;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Sequences\SequenceService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CashAdvanceWorkflow
{
    public const OPEN = ['entregado', 'rendido_parcial'];

    public function __construct(
        private readonly CodeSequence $codes,
        private readonly SequenceService $sequences,
        private readonly Consolidation $money,
        private readonly AuditLogger $audit,
        private readonly TreasuryOperations $treasury,
        private readonly EvidenceWorkflow $evidence,
    ) {}

    public function deliver(array $data, User $actor): string
    {
        return DB::transaction(function () use ($data, $actor): string {
            $guide = DB::table('ops_guides')->where('id', $data['guide_id'])->whereNull('deleted_at')->first(['id', 'full_name', 'status']) ?? throw ApiException::unprocessable('VALIDATION_ERROR', 'El guía no existe.', ['guide_id' => ['Elige un guía de la lista.']]);
            $target = $this->target($data);
            $account = $this->account((string) $data['account'], true);
            $amount = Decimal::money($data['amount']);
            $expected = filled($data['expected_amount'] ?? null) ? Decimal::money($data['expected_amount']) : null;

            if ($account->currency !== $data['currency']) {
                throw ApiException::unprocessable('OPS-BR-102', "La cuenta {$account->name} es en {$account->currency}: entrega el viático en esa moneda o elige otra cuenta.", ['account' => ['La moneda de la cuenta no coincide.']]);
            }

            $warnings = $this->warnings($guide, $target, $amount, $expected);

            if ($warnings !== [] && ! ($data['acknowledge'] ?? false)) {
                throw ApiException::unprocessable('OPS-BR-100', $warnings[0], ['warnings' => $warnings]);
            }

            if ($amount->isGreaterThan($this->treasury->balance($account))) {
                throw ApiException::unprocessable('TES-BR-02', "El importe supera el saldo disponible de {$account->name}.");
            }

            $id = (string) Str::uuid7();
            $code = $this->codes->next('ops_cash_advances', 'VIA-', 5);
            DB::table('ops_cash_advances')->insert([
                'id' => $id, 'code' => $code, 'guide_id' => $guide->id, 'order_id' => $target['order_id'], 'shared_departure_id' => $target['shared_departure_id'],
                'service_date' => $data['service_date'] ?? $target['date'], 'account_id' => $account->id, 'currency' => $account->currency,
                'amount' => (string) $amount, 'expected_amount' => $expected !== null ? (string) $expected : null, 'purpose' => $data['purpose'],
                'note' => $data['note'] ?? null, 'warnings_ack' => $warnings === [] ? null : json_encode(['warnings' => $warnings, 'by' => $actor->getKey(), 'at' => now()->toIso8601String()]),
                'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey(),
            ]);
            $movement = $this->movement($account, 'out', 'guide_advance', $amount, $id, "Viático {$code} · {$guide->full_name} · {$target['label']}", $code, $actor, $guide->full_name, $target['reservation_id']);
            DB::table('ops_cash_advances')->where('id', $id)->update(['delivery_movement_id' => $movement]);
            $this->audit->log('Viático', $code, 'entregar', null, "{$guide->full_name} · {$account->currency} {$amount} · {$target['label']}");

            return $id;
        });
    }

    public function update(string $id, array $data, User $actor): void
    {
        DB::transaction(function () use ($id, $data, $actor): void {
            $advance = $this->open($id);
            $values = collect($data)->only(['purpose', 'note', 'expected_amount', 'service_date'])->all();

            if (array_key_exists('expected_amount', $values)) {
                $values['expected_amount'] = filled($values['expected_amount']) ? (string) Decimal::money($values['expected_amount']) : null;
            }

            DB::table('ops_cash_advances')->where('id', $advance->id)->update([...$values, 'lock_version' => DB::raw('lock_version + 1'), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->log('Viático', $advance->code, 'editar', json_encode(collect((array) $advance)->only(array_keys($values))->all()), json_encode($values));
        });
    }

    public function addExpense(string $id, array $data, User $actor, ?UploadedFile $file = null): string
    {
        return DB::transaction(function () use ($id, $data, $actor, $file): string {
            $advance = $this->open($id);
            $evidenceId = $file !== null ? $this->evidence->uploadForOrder($this->orderCode($advance), $file, null, $actor)['id'] : null;

            return $this->insertExpense($advance, $data, $actor, ['evidence_id' => $evidenceId, 'source' => 'web', 'captured_at' => now()]);
        });
    }

    public function expenseFromApp(object $assignment, array $action, CarbonImmutable $at, array $payload, User $actor, string $guideId): array
    {
        $clientAction = (string) $action['client_action_id'];
        $existing = DB::table('ops_cash_advance_expenses')->where('client_action_id', $clientAction)->value('id');

        if ($existing !== null) {
            return ['result' => 'conflict_resolved', 'conflict_rule' => 'MOB-BR-09', 'message' => 'Ese gasto ya estaba registrado.', 'data' => ['expense_id' => $existing]];
        }

        $advance = Str::isUuid((string) ($payload['advance_id'] ?? '')) ? DB::table('ops_cash_advances')->where('id', (string) $payload['advance_id'])->where('guide_id', $guideId)->lockForUpdate()->first() : null;

        if ($advance === null) {
            throw ApiException::unprocessable('OPS-BR-102', 'El viático no existe o no te fue entregado a ti.');
        }

        if (! in_array($advance->status, self::OPEN, true)) {
            throw ApiException::conflict('OPS-BR-101', 'El viático ya se cerró: avisa a Operaciones para registrar el gasto.');
        }

        $evidenceId = null;

        $upload = $payload['upload_id'] ?? (((array) ($payload['upload_ids'] ?? []))[0] ?? null);

        if (filled($upload)) {
            $sha = Str::lower((string) ($payload['sha256'] ?? ''));
            $evidenceId = $sha === '' ? null : DB::table('ops_evidences')->where('order_id', $assignment->order_id)->where('sha256', $sha)->whereNull('removed_at')->value('id');
            $evidenceId ??= $this->evidence->registerForOrder((string) $assignment->order_code, (string) $assignment->reservation_service_id, [['upload_id' => $upload, 'sha256' => $sha ?: null]], 'app_operador', $actor)[0]['id'];
        }

        $expense = $this->insertExpense($advance, [
            'category' => (string) ($payload['category'] ?? ''), 'description' => $payload['description'] ?? null, 'amount' => (string) ($payload['amount'] ?? '0'),
            'spent_on' => $at->setTimezone($this->money->now()->getTimezone())->toDateString(), 'receipt_type' => $payload['receipt_type'] ?? null,
            'series_number' => $payload['series_number'] ?? null, 'supplier_name' => $payload['supplier_name'] ?? null,
        ], $actor, [
            'evidence_id' => $evidenceId, 'source' => 'app', 'captured_at' => $at, 'captured_offline' => (bool) ($action['offline'] ?? false),
            'latitude' => $payload['latitude'] ?? null, 'longitude' => $payload['longitude'] ?? null, 'client_action_id' => $clientAction,
        ]);

        return ['result' => 'applied', 'data' => ['expense_id' => $expense]];
    }

    public function removeExpense(string $expenseId, string $reason, User $actor): void
    {
        DB::transaction(function () use ($expenseId, $reason, $actor): void {
            $expense = DB::table('ops_cash_advance_expenses')->where('id', $expenseId)->whereNull('removed_at')->first() ?? throw ApiException::notFound('El gasto no existe.');
            $advance = $this->open((string) $expense->advance_id);
            DB::table('ops_cash_advance_expenses')->where('id', $expense->id)->update(['removed_at' => now(), 'removed_by' => $actor->getKey(), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->refresh($advance, $actor);
            $this->audit->log('Viático', $advance->code, 'retirar_gasto', "{$expense->category} · {$advance->currency} {$expense->amount}", $reason);
        });
    }

    public function settle(string $id, array $data, User $actor): void
    {
        DB::transaction(function () use ($id, $data, $actor): void {
            $advance = $this->open($id);
            $spent = $this->spent((string) $advance->id);
            $amount = Decimal::of($advance->amount);
            $difference = $amount->minus($spent);
            $guide = (string) DB::table('ops_guides')->where('id', $advance->guide_id)->value('full_name');
            $reservation = $advance->order_id !== null ? DB::table('ops_orders')->where('id', $advance->order_id)->value('reservation_id') : null;
            $values = ['spent_amount' => (string) $spent, 'settled_at' => now(), 'settled_by' => $actor->getKey(), 'status' => 'rendido', 'note' => $data['note'] ?? $advance->note];

            if (! $difference->isZero()) {
                $account = $this->account((string) ($data['account'] ?? DB::table('fin_treasury_accounts')->where('id', $advance->account_id)->value('code')), true);

                if ($account->currency !== $advance->currency) {
                    throw ApiException::unprocessable('OPS-BR-102', "El viático es en {$advance->currency}: el saldo se liquida en una cuenta de esa moneda.", ['account' => ['La moneda de la cuenta no coincide.']]);
                }

                $returned = $difference->isPositive();
                $abs = $difference->abs();

                if (! $returned && $abs->isGreaterThan($this->treasury->balance($account))) {
                    throw ApiException::unprocessable('TES-BR-02', "El reembolso supera el saldo disponible de {$account->name}.");
                }

                $values['settlement_movement_id'] = $this->movement($account, $returned ? 'in' : 'out', $returned ? 'guide_advance_return' : 'guide_advance_reimbursement', $abs, (string) $advance->id, ($returned ? 'Devolución de saldo' : 'Reembolso al guía')." · viático {$advance->code} · {$guide}", $advance->code, $actor, $guide, $reservation);
                $values[$returned ? 'returned_amount' : 'reimbursed_amount'] = (string) $abs;
                $values['status'] = $returned ? 'saldo_devuelto' : 'rendido';
            }

            DB::table('ops_cash_advances')->where('id', $advance->id)->update([...$values, 'lock_version' => DB::raw('lock_version + 1'), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->log('Viático', $advance->code, 'rendir', $advance->status, "{$values['status']} · gastado {$advance->currency} {$spent} de {$amount}");
        });
    }

    public function void(string $id, string $reason, User $actor): void
    {
        DB::transaction(function () use ($id, $reason, $actor): void {
            $advance = $this->open($id);

            if ($this->spent((string) $advance->id)->isPositive()) {
                throw ApiException::conflict('OPS-BR-101', 'El viático ya tiene gastos rendidos: retíralos o ciérralo con la rendición.');
            }

            DB::table('fin_treasury_movements')->where('id', $advance->delivery_movement_id)->where('status', 'posted')
                ->update(['status' => 'voided', 'void_reason' => mb_substr("Viático {$advance->code} anulado: {$reason}", 0, 500), 'voided_by' => $actor->getKey(), 'voided_at' => now(), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            DB::table('ops_cash_advances')->where('id', $advance->id)->update(['status' => 'anulado', 'voided_at' => now(), 'voided_by' => $actor->getKey(), 'void_reason' => $reason, 'lock_version' => DB::raw('lock_version + 1'), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->log('Viático', $advance->code, 'anular', $advance->status, $reason);
        });
    }

    private function insertExpense(object $advance, array $data, User $actor, array $extra): string
    {
        if (! in_array($data['category'], CashAdvanceDirectory::CATEGORIES, true)) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'Elige una categoría de gasto de la lista.', ['category' => ['La categoría no es válida.']]);
        }

        if (($data['receipt_type'] ?? null) !== null && ! array_key_exists((string) $data['receipt_type'], TreasuryDirectory::RECEIPTS)) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'Elige un tipo de comprobante de la lista.', ['receipt_type' => ['El comprobante no es válido.']]);
        }

        $amount = Decimal::money($data['amount']);

        if (! $amount->isPositive()) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'El gasto debe ser mayor que cero.', ['amount' => ['Escribe el importe del gasto.']]);
        }

        $id = (string) Str::uuid7();
        DB::table('ops_cash_advance_expenses')->insert([
            'id' => $id, 'advance_id' => $advance->id, 'category' => $data['category'], 'description' => $data['description'] ?? null, 'amount' => (string) $amount,
            'spent_on' => $data['spent_on'] ?? $this->money->today(), 'receipt_type' => $data['receipt_type'] ?? null, 'series_number' => $data['series_number'] ?? null,
            'supplier_name' => $data['supplier_name'] ?? null, 'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey(),
            ...array_filter($extra, fn (mixed $value): bool => $value !== null),
        ]);
        $this->refresh($advance, $actor);
        $this->audit->log('Viático', $advance->code, 'rendir_gasto', null, "{$data['category']} · {$advance->currency} {$amount}".(($extra['source'] ?? 'web') === 'app' ? ' (app)' : ''));

        return $id;
    }

    private function refresh(object $advance, User $actor): void
    {
        $spent = $this->spent((string) $advance->id);
        DB::table('ops_cash_advances')->where('id', $advance->id)->update(['spent_amount' => (string) $spent, 'status' => $spent->isPositive() ? 'rendido_parcial' : 'entregado', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
    }

    private function spent(string $id): BigDecimal
    {
        return Decimal::of((string) DB::table('ops_cash_advance_expenses')->where('advance_id', $id)->whereNull('removed_at')->sum('amount'))->toScale(2, RoundingMode::HALF_UP);
    }

    private function warnings(object $guide, array $target, BigDecimal $amount, ?BigDecimal $expected): array
    {
        $warnings = [];

        if ($guide->status === 'vacaciones') {
            $warnings[] = "{$guide->full_name} figura de vacaciones.";
        }

        if (! in_array((string) $guide->id, $target['guides'], true)) {
            $warnings[] = "{$guide->full_name} no está asignado a {$target['label']}.";
        }

        $cap = app(OperationsSettings::class)->cashAdvanceCapPct();

        if ($expected !== null && $cap > 0 && $amount->multipliedBy(100)->isGreaterThan($expected->multipliedBy($cap))) {
            $warnings[] = "El viático supera el {$cap} % del costo previsto en efectivo ({$expected}).";
        }

        $open = DB::table('ops_cash_advances')->where('guide_id', $guide->id)->whereIn('status', self::OPEN)->where('service_date', '<', $this->money->today())->count();

        if ($open > 0) {
            $warnings[] = "{$guide->full_name} tiene {$open} ".($open === 1 ? 'viático anterior' : 'viáticos anteriores').' sin rendir.';
        }

        return $warnings;
    }

    private function target(array $data): array
    {
        if (filled($data['order'] ?? null)) {
            $order = DB::table('ops_orders')->where('code', $data['order'])->whereNull('deleted_at')->first(['id', 'code', 'title', 'status', 'date_from', 'reservation_id']) ?? throw ApiException::unprocessable('VALIDATION_ERROR', 'La orden operativa no existe.', ['order' => ['Elige una orden de la lista.']]);

            if (in_array($order->status, ['completada', 'cancelada'], true)) {
                throw ApiException::conflict('OPS-BR-05', 'La orden ya está cerrada.');
            }

            return ['order_id' => $order->id, 'shared_departure_id' => null, 'date' => $order->date_from, 'label' => "la orden {$order->code}", 'reservation_id' => $order->reservation_id,
                'guides' => DB::table('ops_assignments')->where('order_id', $order->id)->whereNotNull('guide_id')->pluck('guide_id')->map(fn (mixed $id): string => (string) $id)->all()];
        }

        $departure = filled($data['shared_departure'] ?? null) ? DB::table('ops_shared_departures')->where('code', $data['shared_departure'])->first(['id', 'code', 'label', 'status', 'service_date', 'guide_id']) : null;

        if ($departure === null) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'Elige la orden operativa o la salida compartida del viático.', ['order' => ['Elige una orden o una salida.']]);
        }

        if ($departure->status === 'cancelada') {
            throw ApiException::conflict('OPS-BR-101', 'La salida compartida está cancelada.');
        }

        return ['order_id' => null, 'shared_departure_id' => $departure->id, 'date' => $departure->service_date, 'label' => "la salida {$departure->code}", 'reservation_id' => null,
            'guides' => array_filter([(string) $departure->guide_id])];
    }

    private function open(string $id): object
    {
        $advance = Str::isUuid($id) ? DB::table('ops_cash_advances')->where('id', $id)->lockForUpdate()->first() : null;

        if ($advance === null) {
            throw ApiException::notFound('El viático no existe.');
        }

        if (! in_array($advance->status, self::OPEN, true)) {
            throw ApiException::conflict('OPS-BR-101', 'El viático ya se cerró o se anuló: no admite cambios.');
        }

        return $advance;
    }

    private function orderCode(object $advance): string
    {
        $order = $advance->order_id ?? DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')
            ->where('a.shared_departure_id', $advance->shared_departure_id)->whereNotIn('o.status', ['completada', 'cancelada'])->orderBy('o.code')->value('o.id');

        return (string) (DB::table('ops_orders')->where('id', $order)->value('code') ?? throw ApiException::conflict('OPS-BR-05', 'La salida no tiene una orden abierta donde guardar el comprobante.'));
    }

    private function account(string $code, bool $lock): object
    {
        $query = DB::table('fin_treasury_accounts')->where('code', $code)->whereNull('deleted_at');
        $account = ($lock ? $query->lockForUpdate() : $query)->first() ?? throw ApiException::unprocessable('VALIDATION_ERROR', 'La cuenta no existe.', ['account' => ['Elige una cuenta de la lista.']]);

        if ($account->status !== 'active' || $account->kind === 'gateway') {
            throw ApiException::unprocessable('OPS-BR-102', "Los viáticos salen de un banco o una caja activa; {$account->name} no lo es.", ['account' => ['Elige un banco o una caja activa.']]);
        }

        return $account;
    }

    private function movement(object $account, string $direction, string $type, BigDecimal $amount, string $sourceId, string $description, string $reference, User $actor, string $counterparty, ?string $reservationId): string
    {
        $id = (string) Str::uuid7();
        $code = $this->sequences->next('treasury_movement');
        DB::table('fin_treasury_movements')->insert(array_filter([
            'id' => $id, 'code' => $code, 'account_id' => $account->id, 'movement_date' => $this->money->today(), 'direction' => $direction, 'type' => $type,
            'amount' => (string) $amount->toScale(2, RoundingMode::HALF_UP), 'currency' => $account->currency, 'fx_rate' => $this->money->fxFor($account->currency),
            'source_type' => 'cash_advance', 'source_id' => $sourceId, 'description' => mb_substr($description, 0, 255), 'reference' => $reference, 'sede_id' => $account->sede_id ?? null,
            'counterparty' => $counterparty, 'reservation_id' => $reservationId, 'category' => 'Viáticos de guías',
            'status' => 'posted', 'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey(),
        ], fn (mixed $value): bool => $value !== null));
        $this->audit->log('Movimiento de tesorería', $code, 'registrar', null, "{$account->code} · {$direction} · {$account->currency} {$amount}");

        return $id;
    }
}
