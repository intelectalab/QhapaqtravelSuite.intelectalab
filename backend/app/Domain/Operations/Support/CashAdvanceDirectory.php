<?php

declare(strict_types=1);

namespace App\Domain\Operations\Support;

use App\Domain\Finance\Support\Consolidation;
use App\Domain\Finance\Support\TreasuryDirectory;
use App\Domain\Operations\Actions\CashAdvanceWorkflow;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CashAdvanceDirectory
{
    public const CATEGORIES = ['Entradas y boletos', 'Alimentación del grupo', 'Movilidad local', 'Estacionamiento y peajes', 'Combustible', 'Propinas', 'Botiquín y oxígeno', 'Imprevistos', 'Otros'];

    public const STATUSES = ['entregado' => 'Entregado', 'rendido_parcial' => 'Con gastos por cerrar', 'rendido' => 'Rendido', 'saldo_devuelto' => 'Saldo devuelto', 'anulado' => 'Anulado'];

    public function __construct(private readonly Consolidation $money) {}

    public function list(array $filters): array
    {
        $rows = $this->base()
            ->when(filled($filters['status'] ?? null), fn (Builder $query) => $filters['status'] === 'abiertos' ? $query->whereIn('v.status', CashAdvanceWorkflow::OPEN) : $query->where('v.status', $filters['status']))
            ->when(filled($filters['guide'] ?? null), fn (Builder $query) => $query->where('v.guide_id', $filters['guide']))
            ->when(filled($filters['q'] ?? null), function (Builder $query) use ($filters): void {
                $term = '%'.mb_strtolower((string) $filters['q']).'%';
                $query->where(fn (Builder $inner) => $inner->whereRaw('lower(v.code) like ?', [$term])->orWhereRaw('lower(g.full_name) like ?', [$term])->orWhereRaw('lower(o.code) like ?', [$term])->orWhereRaw('lower(d.code) like ?', [$term])->orWhereRaw('lower(v.purpose) like ?', [$term]));
            })
            ->orderByDesc('v.service_date')->orderByDesc('v.code')->limit(500)->get($this->columns())
            ->map(fn (object $row): array => $this->row($row));

        return ['items' => $rows->values(), 'metrics' => $this->metrics(), 'pending_by_guide' => $this->pendingByGuide()];
    }

    public function detail(string $id): array
    {
        $row = Str::isUuid($id) ? $this->base()->where('v.id', $id)->first($this->columns()) : null;

        if ($row === null) {
            throw ApiException::notFound('El viático no existe.');
        }

        $movements = DB::table('fin_treasury_movements as m')->join('fin_treasury_accounts as a', 'a.id', '=', 'm.account_id')
            ->where('m.source_type', 'cash_advance')->where('m.source_id', $row->id)->orderBy('m.created_at')
            ->get(['m.code', 'm.type', 'm.direction', 'm.amount', 'm.currency', 'm.movement_date', 'm.status', 'a.name as account']);

        return [
            ...$this->row($row),
            'note' => $row->note,
            'warnings_ack' => $row->warnings_ack !== null ? json_decode((string) $row->warnings_ack, true) : null,
            'void_reason' => $row->void_reason,
            'expenses' => $this->expenses([(string) $row->id])->values(),
            'movements' => $movements->map(fn (object $movement): array => [
                'code' => $movement->code, 'type' => $movement->type, 'type_label' => TreasuryDirectory::TYPES[$movement->type] ?? $movement->type, 'direction' => $movement->direction,
                'amount' => (float) $movement->amount, 'currency' => $movement->currency, 'date' => $movement->movement_date, 'account' => $movement->account, 'voided' => $movement->status === 'voided',
            ])->values(),
        ];
    }

    public function options(): array
    {
        return [
            'categories' => self::CATEGORIES,
            'statuses' => collect(self::STATUSES)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
            'receipts' => collect(TreasuryDirectory::RECEIPTS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
            'guides' => DB::table('ops_guides')->whereNull('deleted_at')->orderBy('full_name')->get(['id', 'full_name', 'status'])->map(fn (object $guide): array => ['value' => $guide->id, 'label' => $guide->full_name, 'status' => $guide->status])->values(),
            'accounts' => DB::table('fin_treasury_accounts')->whereNull('deleted_at')->where('status', 'active')->where('kind', '<>', 'gateway')->orderBy('kind', 'desc')->orderBy('name')
                ->get(['code', 'name', 'kind', 'currency'])->map(fn (object $account): array => ['value' => $account->code, 'label' => "{$account->name} · {$account->currency}", 'currency' => $account->currency, 'kind' => $account->kind])->values(),
            'orders' => DB::table('ops_orders')->whereNull('deleted_at')->whereNotIn('status', ['completada', 'cancelada'])->where('date_to', '>=', now()->subDays(30)->toDateString())->orderBy('date_from')->limit(300)
                ->get(['code', 'title', 'date_from'])->map(fn (object $order): array => ['value' => $order->code, 'label' => "{$order->code} · {$order->title}", 'date' => $order->date_from,
                    'guides' => DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->where('o.code', $order->code)->whereNotNull('a.guide_id')->distinct()->pluck('a.guide_id')->values()])->values(),
            'departures' => DB::table('ops_shared_departures')->where('status', '<>', 'cancelada')->where('service_date', '>=', now()->subDays(30)->toDateString())->orderBy('service_date')->limit(300)
                ->get(['code', 'label', 'service_date', 'guide_id'])->map(fn (object $departure): array => ['value' => $departure->code, 'label' => "{$departure->code} · {$departure->label}", 'date' => $departure->service_date, 'guides' => $departure->guide_id !== null ? [$departure->guide_id] : []])->values(),
            'cap_pct' => app(OperationsSettings::class)->cashAdvanceCapPct(),
        ];
    }

    public function pendingByGuide(): Collection
    {
        return DB::table('ops_cash_advances as v')->join('ops_guides as g', 'g.id', '=', 'v.guide_id')->whereIn('v.status', CashAdvanceWorkflow::OPEN)
            ->groupBy('g.id', 'g.full_name', 'v.currency')
            ->selectRaw('g.id, g.full_name, v.currency, count(*) as advances, sum(v.amount) as delivered, sum(v.spent_amount) as spent, min(v.service_date) as oldest')
            ->orderBy('g.full_name')->get()
            ->map(fn (object $row): array => ['guide_id' => $row->id, 'guide' => $row->full_name, 'currency' => $row->currency, 'advances' => (int) $row->advances,
                'delivered' => (float) $row->delivered, 'spent' => (float) $row->spent, 'pending' => round((float) $row->delivered - (float) $row->spent, 2), 'oldest' => $row->oldest])->values();
    }

    public function forOrder(string $orderId): array
    {
        $departures = DB::table('ops_assignments')->where('order_id', $orderId)->whereNotNull('shared_departure_id')->pluck('shared_departure_id')->all();

        return $this->base()->where(fn (Builder $query) => $query->where('v.order_id', $orderId)->orWhereIn('v.shared_departure_id', $departures))
            ->orderBy('v.service_date')->get($this->columns())->map(fn (object $row): array => $this->row($row))->values()->all();
    }

    public function forGuide(string $guideId, array $orderIds, array $departureIds): array
    {
        $rows = DB::table('ops_cash_advances')->where('guide_id', $guideId)->whereIn('status', CashAdvanceWorkflow::OPEN)
            ->where(fn (Builder $query) => $query->whereIn('order_id', $orderIds)->orWhereIn('shared_departure_id', $departureIds))
            ->orderBy('service_date')->get(['id', 'code', 'currency', 'amount', 'spent_amount', 'purpose', 'service_date']);
        $expenses = $this->expenses($rows->pluck('id')->map(fn (mixed $id): string => (string) $id)->all())->groupBy('advance_id');

        return $rows->map(fn (object $row): array => [
            'id' => $row->id, 'code' => $row->code, 'currency' => $row->currency, 'amount' => (float) $row->amount, 'spent' => (float) $row->spent_amount,
            'balance' => round((float) $row->amount - (float) $row->spent_amount, 2), 'purpose' => $row->purpose, 'date' => $row->service_date,
            'expenses' => ($expenses->get((string) $row->id) ?? collect())->map(fn (array $expense): array => collect($expense)->except('advance_id')->all())->values()->all(),
        ])->values()->all();
    }

    public function costByReservation(array $reservationIds): Collection
    {
        if ($reservationIds === [] || ! app(OperationsSettings::class)->enabled('cash_advance_in_profit')) {
            return collect();
        }

        $shares = [];
        $direct = DB::table('ops_cash_advances as v')->join('ops_orders as o', 'o.id', '=', 'v.order_id')->whereIn('o.reservation_id', $reservationIds)
            ->where('v.status', '<>', 'anulado')->where('v.spent_amount', '>', 0)->get(['o.reservation_id', 'v.spent_amount', 'v.currency']);

        foreach ($direct as $row) {
            $shares[(string) $row->reservation_id] = ($shares[(string) $row->reservation_id] ?? 0.0) + $this->money->pen((string) $row->spent_amount, (string) $row->currency);
        }

        $departures = DB::table('ops_cash_advances as v')->join('ops_assignments as a', 'a.shared_departure_id', '=', 'v.shared_departure_id')->join('ops_orders as o', 'o.id', '=', 'a.order_id')
            ->whereIn('o.reservation_id', $reservationIds)->whereNull('v.order_id')->where('v.status', '<>', 'anulado')->where('v.spent_amount', '>', 0)
            ->groupBy('v.shared_departure_id')->selectRaw('v.shared_departure_id, max(v.currency) as currency')->get();
        $shared = app(SharedDepartures::class);

        foreach ($departures as $departure) {
            $spent = DB::table('ops_cash_advances')->where('shared_departure_id', $departure->shared_departure_id)->whereNull('order_id')->where('status', '<>', 'anulado')
                ->get(['spent_amount', 'currency'])->sum(fn (object $row): float => $this->money->pen((string) $row->spent_amount, (string) $row->currency));
            $members = $shared->members((string) $departure->shared_departure_id)->reject(fn (object $member): bool => $member->status === 'cancelada');
            $total = max(1, (int) $members->sum('pax'));

            foreach ($members as $member) {
                if (in_array((string) $member->reservation_id, $reservationIds, true)) {
                    $shares[(string) $member->reservation_id] = ($shares[(string) $member->reservation_id] ?? 0.0) + $spent * $member->pax / $total;
                }
            }
        }

        return collect($shares)->map(fn (float $value): float => round($value, 2));
    }

    private function expenses(array $advanceIds): Collection
    {
        if ($advanceIds === []) {
            return collect();
        }

        return DB::table('ops_cash_advance_expenses as e')->leftJoin('ops_evidences as ev', 'ev.id', '=', 'e.evidence_id')->leftJoin('iam_users as u', 'u.id', '=', 'e.created_by')
            ->whereIn('e.advance_id', $advanceIds)->whereNull('e.removed_at')->orderBy('e.spent_on')->orderBy('e.created_at')
            ->get(['e.id', 'e.advance_id', 'e.category', 'e.description', 'e.amount', 'e.spent_on', 'e.receipt_type', 'e.series_number', 'e.supplier_name', 'e.evidence_id', 'ev.file_name', 'ev.mime_type', 'e.source', 'e.captured_at', 'e.captured_offline', 'e.latitude', 'e.longitude', 'u.name as created_name'])
            ->map(fn (object $row): array => [
                'id' => $row->id, 'advance_id' => (string) $row->advance_id, 'category' => $row->category, 'description' => $row->description, 'amount' => (float) $row->amount,
                'spent_on' => $row->spent_on, 'receipt_type' => $row->receipt_type, 'receipt_label' => TreasuryDirectory::RECEIPTS[$row->receipt_type ?? ''] ?? null,
                'series_number' => $row->series_number, 'supplier_name' => $row->supplier_name,
                'evidence' => $row->evidence_id !== null ? ['id' => $row->evidence_id, 'name' => $row->file_name, 'mime' => $row->mime_type] : null,
                'source' => $row->source, 'captured_at' => $row->captured_at, 'offline' => (bool) $row->captured_offline,
                'location' => $row->latitude !== null ? ['lat' => (float) $row->latitude, 'lng' => (float) $row->longitude] : null, 'by' => $row->created_name,
            ]);
    }

    private function metrics(): array
    {
        $open = DB::table('ops_cash_advances')->whereIn('status', CashAdvanceWorkflow::OPEN)->get(['amount', 'spent_amount', 'currency', 'service_date']);
        $pending = $open->sum(fn (object $row): float => $this->money->pen((string) $row->amount, (string) $row->currency) - $this->money->pen((string) $row->spent_amount, (string) $row->currency));
        $today = $this->money->today();

        return [
            'open' => $open->count(),
            'pending_pen' => round($pending, 2),
            'overdue' => $open->filter(fn (object $row): bool => (string) $row->service_date < $today)->count(),
            'settled_month' => DB::table('ops_cash_advances')->whereIn('status', ['rendido', 'saldo_devuelto'])->where('settled_at', '>=', $this->money->monthStart())->count(),
        ];
    }

    private function base(): Builder
    {
        return DB::table('ops_cash_advances as v')->join('ops_guides as g', 'g.id', '=', 'v.guide_id')->join('fin_treasury_accounts as a', 'a.id', '=', 'v.account_id')
            ->leftJoin('ops_orders as o', 'o.id', '=', 'v.order_id')->leftJoin('booking_reservations as r', 'r.id', '=', 'o.reservation_id')
            ->leftJoin('ops_shared_departures as d', 'd.id', '=', 'v.shared_departure_id')->leftJoin('iam_users as u', 'u.id', '=', 'v.created_by');
    }

    private function columns(): array
    {
        return ['v.id', 'v.code', 'v.guide_id', 'g.full_name as guide', 'v.service_date', 'v.currency', 'v.amount', 'v.expected_amount', 'v.spent_amount', 'v.returned_amount', 'v.reimbursed_amount',
            'v.purpose', 'v.status', 'v.note', 'v.warnings_ack', 'v.void_reason', 'v.settled_at', 'v.created_at', 'v.lock_version', 'a.code as account_code', 'a.name as account',
            'o.code as order_code', 'o.title as order_title', 'r.code as reservation_code', 'd.code as departure_code', 'd.label as departure_label', 'u.name as delivered_by',
            DB::raw('(select count(*) from ops_cash_advance_expenses e where e.advance_id = v.id and e.removed_at is null) as expenses_count')];
    }

    private function row(object $row): array
    {
        return [
            'id' => $row->id, 'code' => $row->code, 'guide_id' => $row->guide_id, 'guide' => $row->guide, 'date' => $row->service_date,
            'currency' => $row->currency, 'amount' => (float) $row->amount, 'expected_amount' => $row->expected_amount !== null ? (float) $row->expected_amount : null,
            'spent' => (float) $row->spent_amount, 'balance' => round((float) $row->amount - (float) $row->spent_amount, 2),
            'returned' => (float) $row->returned_amount, 'reimbursed' => (float) $row->reimbursed_amount,
            'purpose' => $row->purpose, 'status' => $row->status, 'status_label' => self::STATUSES[$row->status] ?? $row->status, 'open' => in_array($row->status, CashAdvanceWorkflow::OPEN, true),
            'account' => ['code' => $row->account_code, 'name' => $row->account],
            'target' => $row->order_code !== null
                ? ['kind' => 'orden', 'code' => $row->order_code, 'label' => $row->order_title, 'reservation' => $row->reservation_code]
                : ['kind' => 'salida', 'code' => $row->departure_code, 'label' => $row->departure_label, 'reservation' => null],
            'expenses_count' => (int) $row->expenses_count, 'delivered_by' => $row->delivered_by, 'delivered_at' => $row->created_at, 'settled_at' => $row->settled_at,
            'lock_version' => (int) $row->lock_version,
        ];
    }
}
