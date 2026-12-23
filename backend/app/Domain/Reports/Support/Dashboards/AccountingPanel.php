<?php

declare(strict_types=1);

namespace App\Domain\Reports\Support\Dashboards;

use App\Domain\Finance\Actions\PeriodCloseWorkflow;
use App\Domain\Finance\Support\InvoiceDirectory;
use App\Domain\Finance\Support\PaymentMethods;
use App\Domain\Iam\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AccountingPanel
{
    private const CREDIT_NOTE = '07';

    private const OBSERVED = ['observado', 'rechazado'];

    public function __construct(private readonly PanelData $data, private readonly PeriodCloseWorkflow $closes, private readonly PaymentMethods $methods, private readonly InvoiceDirectory $invoices) {}

    public function build(User $viewer): array
    {
        $start = $this->data->monthStart();
        $month = DB::table('fin_invoices')->whereBetween('issue_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])->where('doc_type', '<>', self::CREDIT_NOTE)->whereNotIn('status', ['anulado', 'rechazado', 'pendiente_envio'])->get(['doc_type', 'total_amount', 'fx_rate']);
        $observed = DB::table('fin_invoices')->whereIn('status', self::OBSERVED)->get(['number', 'ose_response_message']);
        $undocumented = $this->undocumented();
        $receivables = $this->data->receivables($viewer);
        $close = $this->closes->show($this->data->now()->format('Y-m'), $viewer);

        return [
            'today' => $this->data->today(),
            'month' => $this->data->monthLabel(),
            'kpis' => [
                'invoices' => ['count' => $month->count(), 'amount' => round($month->where('doc_type', '<>', self::CREDIT_NOTE)->sum(fn (object $row): float => $this->data->pen((float) $row->total_amount, $row->fx_rate)), 2)],
                'observed' => ['count' => $observed->count()],
                'undocumented' => ['count' => $undocumented->count(), 'amount' => round($undocumented->sum('amount_pen'), 2)],
                'receivables' => ['count' => $receivables->count(), 'amount' => round($receivables->sum(fn (object $row): float => $this->data->balance($row)), 2)],
            ],
            'observed' => $observed->take(3)->map(fn (object $row): array => ['number' => $row->number, 'detail' => $row->ose_response_message])->values(),
            'invoices' => $this->invoices(),
            'close' => [
                'period' => $close['period'],
                'label' => $close['label'],
                'status' => $close['status'],
                'done' => $close['done'],
                'total' => $close['total'],
                'checks' => collect([...$close['automatic'], ...$close['manual']])->map(fn (array $check): array => ['label' => $check['label'], 'ok' => (bool) $check['ok'], 'manual' => in_array($check, $close['manual'], true)])->values(),
            ],
            'undocumented' => $undocumented->take(6)->values(),
            'receivables' => $receivables->take(6)->map(fn ($row): array => ['code' => $row->code, 'client' => $row->client, 'concept' => $row->concept, 'due' => $row->due_date, 'overdue' => $this->data->overdue($row), 'balance' => round((float) $row->amount - (float) $row->paid_amount, 2), 'currency' => $row->currency, 'status' => $row->status])->values(),
        ];
    }

    private function invoices(): array
    {
        return DB::table('fin_invoices')->orderByDesc('issue_date')->orderByDesc('created_at')->limit(8)
            ->get(['number', 'doc_type', 'customer_name', 'issue_date', 'total_amount', 'currency', 'status'])
            ->map(fn (object $row): array => ['number' => $row->number, 'type' => $row->doc_type, 'client' => $row->customer_name, 'date' => $row->issue_date, 'total' => round((float) $row->total_amount, 2), 'currency' => $row->currency, 'credit' => $row->doc_type === self::CREDIT_NOTE, 'status' => $row->status])->all();
    }

    private function undocumented(): Collection
    {
        $labels = $this->methods->labels();
        $pending = $this->invoices->collectedToInvoice();
        $payments = DB::table('fin_payments as p')->join('fin_payment_applications as a', 'a.payment_id', '=', 'p.id')->whereNull('a.reversed_at')->whereIn('p.status', ['aplicado', 'confirmado'])
            ->whereIn('a.receivable_id', $pending->pluck('id'))->orderByDesc('p.paid_on')->get(['a.receivable_id', 'p.method', 'p.paid_on'])->unique('receivable_id')->keyBy('receivable_id');

        return $pending->map(fn (array $row): array => [
            'code' => $row['code'],
            'method' => isset($payments[$row['id']]) ? PaymentMethods::display((string) $payments[$row['id']]->method, $labels) : 'Cobro registrado',
            'reservation' => $row['reservation'],
            'date' => $payments[$row['id']]->paid_on ?? null,
            'amount' => round((float) $row['pending'], 2),
            'currency' => $row['currency'],
            'amount_pen' => $this->data->pen((float) $row['pending'], $row['fx_rate']),
        ])->sortByDesc('date')->values();
    }
}
