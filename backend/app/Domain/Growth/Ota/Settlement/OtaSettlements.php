<?php

declare(strict_types=1);

namespace App\Domain\Growth\Ota\Settlement;

use App\Domain\Growth\Ota\OtaChannel;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Files\TabularFile;
use App\Domain\Shared\Http\CursorPage;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Sequences\SequenceService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class OtaSettlements
{
    public const STATUSES = ['abierta' => 'Con diferencias', 'conciliada' => 'Conciliada'];

    public const LINE_STATUSES = ['conciliada' => 'Conciliada', 'diferencia' => 'Por resolver', 'resuelta' => 'Resuelta'];

    public const RESOLUTIONS = ['aceptada' => 'Aceptada como está', 'ajustada' => 'Ajustada con la OTA', 'descartada' => 'Descartada', 'liquidada_despues' => 'Pagada en otra liquidación'];

    public const MANUAL_RESOLUTIONS = ['aceptada', 'ajustada', 'descartada'];

    public function __construct(
        private readonly OtaSettlementFile $parser,
        private readonly OtaSettlementMatcher $matcher,
        private readonly SequenceService $sequences,
        private readonly AuditLogger $audit,
    ) {}

    public function overview(): array
    {
        $open = DB::table('channel_ota_settlement_lines')->where('status', 'diferencia');
        $byReason = (clone $open)->groupBy('reason')->selectRaw('reason, count(*) as total, coalesce(sum(abs(difference_amount)), 0) as amount')->get()->keyBy('reason');

        return [
            'kpis' => [
                'open' => (int) (clone $open)->count(),
                'open_amount' => Decimal::toApi((string) (clone $open)->selectRaw('coalesce(sum(abs(difference_amount)), 0) as amount')->value('amount')),
                'settlements' => DB::table('channel_ota_settlements')->count(),
                'matched_pct' => $this->matchedPct(),
            ],
            'reasons' => collect(OtaSettlementMatcher::REASONS)->map(fn (string $label, string $reason): array => [
                'value' => $reason,
                'label' => $label,
                'count' => (int) ($byReason->get($reason)->total ?? 0),
                'amount' => Decimal::toApi((string) ($byReason->get($reason)->amount ?? '0')),
            ])->values()->all(),
            'connections' => DB::table('channel_ota_connections')->where('status', '!=', 'desconectado')->orderBy('code')->get(['code', 'name', 'ota', 'settlement_tolerance'])
                ->map(fn (object $row): array => ['value' => $row->code, 'label' => $row->name, 'hint' => OtaChannel::OTAS[$row->ota] ?? $row->ota, 'tolerance' => (string) $row->settlement_tolerance])->all(),
            'catalogs' => ['reasons' => OtaSettlementMatcher::REASONS, 'statuses' => self::STATUSES, 'line_statuses' => self::LINE_STATUSES, 'resolutions' => self::RESOLUTIONS],
        ];
    }

    public function settlements(Request $request): array
    {
        $filters = CursorPage::filters($request);
        $query = DB::table('channel_ota_settlements as s')->join('channel_ota_connections as c', 'c.id', '=', 's.connection_id')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('s.status', $status))
            ->when($filters['connection'] ?? null, fn ($query, $connection) => $query->where('c.code', $connection))
            ->select(['s.*', 'c.code as connection_code', 'c.name as connection_name', 'c.ota']);

        return CursorPage::respond($request, $query, ['created_at' => 's.created_at', 'period_to' => 's.period_to'], '-created_at', fn (object $row): array => $this->present($row));
    }

    public function differences(Request $request): array
    {
        $filters = CursorPage::filters($request);
        $query = $this->lineQuery()->where('l.status', 'diferencia')
            ->when($filters['reason'] ?? null, fn ($query, $reason) => $query->where('l.reason', $reason))
            ->when($filters['connection'] ?? null, fn ($query, $connection) => $query->where('c.code', $connection));

        return CursorPage::respond($request, $query, ['created_at' => 'l.created_at', 'difference' => 'l.difference_amount'], '-created_at', fn (object $row): array => $this->line($row));
    }

    public function find(string $code): array
    {
        $row = DB::table('channel_ota_settlements as s')->join('channel_ota_connections as c', 'c.id', '=', 's.connection_id')->where('s.code', $code)
            ->first(['s.*', 'c.code as connection_code', 'c.name as connection_name', 'c.ota']) ?? throw ApiException::notFound('La liquidación no existe.');
        $reasons = DB::table('channel_ota_settlement_lines')->where('settlement_id', $row->id)->where('status', 'diferencia')->groupBy('reason')->selectRaw('reason, count(*) as total')->pluck('total', 'reason')->map(fn ($total): int => (int) $total)->all();

        return [...$this->present($row), 'open_by_reason' => $reasons];
    }

    public function lines(Request $request, string $code): array
    {
        $settlement = $this->row($code);
        $filters = CursorPage::filters($request);
        $query = $this->lineQuery()->where('l.settlement_id', $settlement->id)
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('l.status', $status))
            ->when($filters['reason'] ?? null, fn ($query, $reason) => $query->where('l.reason', $reason));

        return CursorPage::respond($request, $query, ['line_no' => 'l.line_no'], 'line_no', fn (object $row): array => $this->line($row));
    }

    public function import(array $data, UploadedFile $file, User $actor): array
    {
        $connection = DB::table('channel_ota_connections')->where('code', $data['connection'])->first(['id', 'code', 'ota', 'name'])
            ?? throw ApiException::unprocessable('VALIDATION_ERROR', 'Elige la conexión con la OTA.', ['connection' => ['Elige la conexión con la OTA.']]);
        $lines = $this->parser->parse((string) $file->getRealPath(), TabularFile::format($file->getClientOriginalExtension()));
        $currency = strtoupper((string) ($data['currency'] ?? collect($lines)->pluck('currency')->filter()->first() ?? ''));

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'Indica la moneda de la liquidación.', ['currency' => ['Indica la moneda de la liquidación.']]);
        }

        $dates = collect($lines)->pluck('date')->filter()->sort()->values();
        $from = $data['period_from'] ?? $dates->first();
        $to = $data['period_to'] ?? $dates->last();

        if ($from === null || $to === null) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'El archivo no trae fechas de viaje. Indica el periodo que liquida la OTA.', ['period_from' => ['Indica desde qué fecha de viaje liquida la OTA.']]);
        }

        if ($to < $from) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'El periodo termina antes de empezar.', ['period_to' => ['El periodo termina antes de empezar.']]);
        }

        try {
            return DB::transaction(function () use ($data, $file, $connection, $lines, $currency, $from, $to, $actor): array {
                $code = $this->sequences->next('ota_settlement');
                $id = (string) DB::table('channel_ota_settlements')->insertGetId([
                    'code' => $code,
                    'connection_id' => $connection->id,
                    'source' => 'archivo',
                    'payout_ref' => $this->blank($data['payout_ref'] ?? null),
                    'payout_date' => $data['payout_date'] ?? null,
                    'period_from' => $from,
                    'period_to' => $to,
                    'currency' => $currency,
                    'declared_total' => isset($data['declared_total']) ? (string) Decimal::money((string) $data['declared_total']) : null,
                    'filename' => mb_substr($file->getClientOriginalName(), 0, 200),
                    'created_by' => $actor->getKey(),
                    'updated_by' => $actor->getKey(),
                ]);

                foreach (array_chunk($lines, 500, true) as $chunk) {
                    DB::table('channel_ota_settlement_lines')->insert(array_map(fn (int $index, array $line): array => [
                        'settlement_id' => $id,
                        'line_no' => $index + 1,
                        'kind' => 'linea',
                        'ota_booking_ref' => $line['ref'],
                        'travel_date' => $line['date'],
                        'currency' => $line['currency'] ?? $currency,
                        'gross_amount' => $line['gross'],
                        'commission_amount' => $line['commission'],
                        'net_amount' => $line['net'],
                        'status' => 'diferencia',
                        'reason' => 'no_encontrada',
                    ], array_keys($chunk), $chunk));
                }

                $settlement = DB::table('channel_ota_settlements')->where('id', $id)->first();
                $this->matcher->run($settlement);
                $result = $this->find($code);
                $this->audit->log('Liquidación OTA', $code, 'importar', null, "{$connection->code} · {$result['lines_count']} líneas · {$result['matched_count']} conciliadas · {$result['open_count']} por resolver", actor: $actor);

                return $result;
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiException::conflict('OTA-LIQ-02', 'Ya importaste una liquidación con esa referencia de pago para esta OTA.');
        }
    }

    public function update(string $code, array $data, User $actor): array
    {
        return DB::transaction(function () use ($code, $data, $actor): array {
            $settlement = $this->row($code, true);
            $values = [];

            foreach (['payout_ref', 'payout_date', 'declared_total'] as $field) {
                if (array_key_exists($field, $data)) {
                    $values[$field] = match ($field) {
                        'payout_ref' => $this->blank($data[$field]),
                        'declared_total' => $data[$field] === null || $data[$field] === '' ? null : (string) Decimal::money((string) $data[$field]),
                        default => $data[$field],
                    };
                }
            }

            try {
                DB::table('channel_ota_settlements')->where('id', $settlement->id)->update([...$values, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            } catch (UniqueConstraintViolationException) {
                throw ApiException::conflict('OTA-LIQ-02', 'Ya existe una liquidación con esa referencia de pago para esta OTA.');
            }

            $changes = collect($values)->filter(fn ($value, string $field): bool => (string) $value !== (string) $settlement->{$field})->map(fn ($value, string $field): string => "{$field}: ".($value ?? '—'))->values()->all();
            $this->audit->log('Liquidación OTA', $code, 'editar', null, $changes === [] ? 'sin cambios' : implode(' · ', $changes), actor: $actor);

            return $this->find($code);
        });
    }

    public function rematch(string $code, User $actor): array
    {
        return DB::transaction(function () use ($code, $actor): array {
            $settlement = $this->row($code, true);
            $before = (int) $settlement->open_count;
            $this->matcher->run($settlement);
            $result = $this->find($code);
            $this->audit->log('Liquidación OTA', $code, 'recruzar', "{$before} por resolver", "{$result['open_count']} por resolver", actor: $actor);

            return $result;
        });
    }

    public function resolve(string $lineId, array $data, User $actor): array
    {
        return DB::transaction(function () use ($lineId, $data, $actor): array {
            $line = DB::table('channel_ota_settlement_lines as l')->join('channel_ota_settlements as s', 's.id', '=', 'l.settlement_id')->where('l.id', $lineId)
                ->lock('for no key update of l')->first(['l.*', 's.code as settlement_code']) ?? throw ApiException::notFound('La línea de la liquidación no existe.');

            if ($line->status !== 'diferencia') {
                throw ApiException::conflict('OTA-LIQ-03', 'Esa línea no tiene una diferencia abierta.');
            }

            DB::table('channel_ota_settlement_lines')->where('id', $line->id)->update([
                'status' => 'resuelta',
                'resolution' => $data['resolution'],
                'resolution_note' => trim((string) $data['note']),
                'resolved_by' => $actor->getKey(),
                'resolved_at' => now(),
                'updated_at' => now(),
            ]);
            OtaSettlementMatcher::recount((string) $line->settlement_id);
            $this->audit->log('Liquidación OTA', "{$line->settlement_code}#{$line->line_no}", 'resolver_diferencia', OtaSettlementMatcher::REASONS[$line->reason] ?? $line->reason, self::RESOLUTIONS[$data['resolution']].' · '.trim((string) $data['note']), actor: $actor);

            return $this->line($this->lineQuery()->where('l.id', $line->id)->first());
        });
    }

    public function delete(string $code, User $actor): void
    {
        DB::transaction(function () use ($code, $actor): void {
            $settlement = $this->row($code, true);
            $earlier = DB::table('channel_ota_settlement_lines')->where('settled_in_id', $settlement->id);
            $affected = (clone $earlier)->distinct()->pluck('settlement_id')->all();
            $earlier->update(['status' => 'diferencia', 'resolution' => null, 'resolution_note' => null, 'resolved_by' => null, 'resolved_at' => null, 'settled_in_id' => null, 'updated_at' => now()]);
            DB::table('channel_ota_settlements')->where('id', $settlement->id)->delete();

            foreach ($affected as $settlementId) {
                OtaSettlementMatcher::recount((string) $settlementId);
            }

            $this->audit->log('Liquidación OTA', $code, 'eliminar', "{$settlement->lines_count} líneas · {$settlement->open_count} por resolver", count($affected) > 0 ? 'reabre faltantes de '.count($affected).' liquidaciones' : null, actor: $actor);
        });
    }

    private function matchedPct(): ?string
    {
        $totals = DB::table('channel_ota_settlement_lines')->where('kind', 'linea')->selectRaw("count(*) as total, count(*) filter (where status = 'conciliada') as matched")->first();

        return (int) $totals->total === 0 ? null : (string) BigDecimal::of((int) $totals->matched)->multipliedBy(100)->dividedBy((int) $totals->total, 1, RoundingMode::HALF_UP);
    }

    private function row(string $code, bool $lock = false): object
    {
        $query = DB::table('channel_ota_settlements')->where('code', $code);

        return ($lock ? $query->lock('for no key update') : $query)->first() ?? throw ApiException::notFound('La liquidación no existe.');
    }

    private function lineQuery(): Builder
    {
        return DB::table('channel_ota_settlement_lines as l')->join('channel_ota_settlements as s', 's.id', '=', 'l.settlement_id')
            ->join('channel_ota_connections as c', 'c.id', '=', 's.connection_id')
            ->leftJoin('booking_reservations as r', 'r.id', '=', 'l.reservation_id')
            ->leftJoin('iam_users as u', 'u.id', '=', 'l.resolved_by')
            ->leftJoin('channel_ota_settlements as later', 'later.id', '=', 'l.settled_in_id')
            ->select(['l.*', 's.code as settlement_code', 'c.code as connection_code', 'c.name as connection_name', 'c.ota', 'r.code as reservation_code', 'u.name as resolved_by_name', 'later.code as settled_in_code']);
    }

    private function present(object $row): array
    {
        $declared = $row->declared_total === null ? null : BigDecimal::of((string) $row->declared_total);

        return [
            'code' => $row->code,
            'connection' => ['code' => $row->connection_code, 'name' => $row->connection_name, 'ota' => $row->ota, 'ota_label' => OtaChannel::OTAS[$row->ota] ?? $row->ota],
            'source' => $row->source,
            'payout_ref' => $row->payout_ref,
            'payout_date' => $row->payout_date,
            'period_from' => $row->period_from,
            'period_to' => $row->period_to,
            'currency' => $row->currency,
            'declared_total' => Decimal::toApi($row->declared_total),
            'lines_total' => Decimal::toApi($row->lines_total),
            'total_gap' => $declared === null ? null : Decimal::toApi($declared->minus((string) $row->lines_total)),
            'lines_count' => (int) $row->lines_count,
            'matched_count' => (int) $row->matched_count,
            'open_count' => (int) $row->open_count,
            'status' => $row->status,
            'status_label' => self::STATUSES[$row->status] ?? $row->status,
            'filename' => $row->filename,
            'created_at' => $row->created_at,
        ];
    }

    private function line(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'settlement' => $row->settlement_code,
            'connection' => ['code' => $row->connection_code, 'name' => $row->connection_name, 'ota_label' => OtaChannel::OTAS[$row->ota] ?? $row->ota],
            'line_no' => (int) $row->line_no,
            'kind' => $row->kind,
            'ota_booking_ref' => $row->ota_booking_ref,
            'reservation' => $row->reservation_code,
            'travel_date' => $row->travel_date,
            'currency' => $row->currency,
            'gross_amount' => Decimal::toApi($row->gross_amount),
            'commission_amount' => Decimal::toApi($row->commission_amount),
            'net_amount' => Decimal::toApi($row->net_amount),
            'expected_gross' => Decimal::toApi($row->expected_gross),
            'expected_commission' => Decimal::toApi($row->expected_commission),
            'expected_net' => Decimal::toApi($row->expected_net),
            'difference_amount' => Decimal::toApi($row->difference_amount),
            'status' => $row->status,
            'status_label' => self::LINE_STATUSES[$row->status] ?? $row->status,
            'reason' => $row->reason,
            'reason_label' => $row->reason === null ? null : (OtaSettlementMatcher::REASONS[$row->reason] ?? $row->reason),
            'resolution' => $row->resolution,
            'resolution_label' => $row->resolution === null ? null : (self::RESOLUTIONS[$row->resolution] ?? $row->resolution),
            'resolution_note' => $row->resolution_note,
            'resolved_by' => $row->resolved_by_name,
            'resolved_at' => $row->resolved_at,
            'settled_in' => $row->settled_in_code,
        ];
    }

    private function blank(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, 120);
    }
}
