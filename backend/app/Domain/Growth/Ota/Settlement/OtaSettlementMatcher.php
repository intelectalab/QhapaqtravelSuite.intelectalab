<?php

declare(strict_types=1);

namespace App\Domain\Growth\Ota\Settlement;

use App\Domain\Growth\Ota\OtaBookingConversion;
use App\Domain\Shared\Money\Decimal;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class OtaSettlementMatcher
{
    public const REASONS = [
        'no_encontrada' => 'La OTA liquida una reserva que no está en el canal',
        'monto_distinto' => 'El neto pagado no coincide con el esperado',
        'comision_distinta' => 'La OTA cobró otra comisión',
        'no_liquidada' => 'Reserva confirmada que la OTA no pagó',
        'cancelada' => 'La OTA paga una reserva cancelada',
        'duplicada' => 'La reserva ya se liquidó antes',
        'moneda_distinta' => 'La moneda no coincide con la de la reserva',
    ];

    public function run(object $settlement): void
    {
        $connection = DB::table('channel_ota_connections')->where('id', $settlement->connection_id)->first(['id', 'commission_pct', 'settlement_tolerance']);
        $tolerance = BigDecimal::of((string) $connection->settlement_tolerance);
        $lines = DB::table('channel_ota_settlement_lines')->where('settlement_id', $settlement->id)->where('kind', 'linea')->orderBy('line_no')->get();
        $bookings = $this->bookings((string) $connection->id, $lines->pluck('ota_booking_ref')->all());
        $settledElsewhere = $this->settledElsewhere((string) $settlement->id, $bookings->pluck('id')->unique()->all());
        $seen = [];

        foreach ($lines as $line) {
            if ($line->status === 'resuelta') {
                if ($line->booking_id !== null) {
                    $seen[(string) $line->booking_id] = true;
                }

                continue;
            }

            $booking = $bookings->get($this->key((string) $line->ota_booking_ref));
            $values = $this->evaluate($line, $booking, (string) $connection->commission_pct, $tolerance, (string) $settlement->currency, $seen, $settledElsewhere);
            DB::table('channel_ota_settlement_lines')->where('id', $line->id)->update([...$values, 'updated_at' => now()]);

            if ($booking !== null) {
                $seen[(string) $booking->id] = true;
            }
        }

        $this->missing($settlement, (string) $connection->commission_pct, $seen);
        $this->settleEarlier($settlement, array_keys($seen));
        self::recount((string) $settlement->id);
    }

    public static function recount(string $settlementId): void
    {
        $totals = DB::table('channel_ota_settlement_lines')->where('settlement_id', $settlementId)
            ->selectRaw("count(*) filter (where kind = 'linea') as lines_count, count(*) filter (where status = 'conciliada') as matched_count, count(*) filter (where status = 'diferencia') as open_count, coalesce(sum(net_amount) filter (where kind = 'linea'), 0) as lines_total")
            ->first();

        DB::table('channel_ota_settlements')->where('id', $settlementId)->update([
            'lines_count' => (int) $totals->lines_count,
            'matched_count' => (int) $totals->matched_count,
            'open_count' => (int) $totals->open_count,
            'lines_total' => (string) $totals->lines_total,
            'status' => (int) $totals->open_count === 0 ? 'conciliada' : 'abierta',
            'updated_at' => now(),
        ]);
    }

    private function evaluate(object $line, ?object $booking, string $commissionPct, BigDecimal $tolerance, string $currency, array $seen, array $settledElsewhere): array
    {
        $empty = ['booking_id' => null, 'reservation_id' => null, 'expected_gross' => null, 'expected_commission' => null, 'expected_net' => null, 'difference_amount' => null, 'resolution' => null, 'resolution_note' => null, 'resolved_by' => null, 'resolved_at' => null];

        if ($booking === null) {
            return [...$empty, 'status' => 'diferencia', 'reason' => 'no_encontrada', 'difference_amount' => (string) $line->net_amount];
        }

        $amounts = OtaBookingConversion::amounts($booking, $booking->price_mode === null ? null : $booking, $commissionPct);
        $expected = [
            'booking_id' => $booking->id,
            'reservation_id' => $booking->reservation_id,
            'expected_gross' => $amounts['gross'] === null ? null : (string) $amounts['gross'],
            'expected_commission' => $amounts['commission'] === null ? null : (string) $amounts['commission'],
            'expected_net' => $amounts['net'] === null ? null : (string) $amounts['net'],
        ];
        $net = Decimal::money((string) $line->net_amount);
        $difference = $amounts['net'] === null ? $net : $net->minus($amounts['net']);
        $base = [...$empty, ...$expected, 'difference_amount' => (string) $difference];

        if (isset($seen[(string) $booking->id]) || isset($settledElsewhere[(string) $booking->id])) {
            return [...$base, 'status' => 'diferencia', 'reason' => 'duplicada', 'difference_amount' => (string) $net];
        }

        if (in_array($booking->status, ['cancelada', 'rechazada'], true) && $net->isGreaterThan(0)) {
            return [...$base, 'status' => 'diferencia', 'reason' => 'cancelada', 'difference_amount' => (string) $net];
        }

        if ($booking->currency !== null && strtoupper((string) $booking->currency) !== strtoupper((string) ($line->currency ?: $currency))) {
            return [...$base, 'status' => 'diferencia', 'reason' => 'moneda_distinta'];
        }

        if ($amounts['net'] !== null && $difference->abs()->isLessThanOrEqualTo($tolerance)) {
            return [...$base, 'status' => 'conciliada', 'reason' => null];
        }

        $grossMatches = $line->gross_amount !== null && $amounts['gross'] !== null
            && Decimal::money((string) $line->gross_amount)->minus($amounts['gross'])->abs()->isLessThanOrEqualTo($tolerance);

        return [...$base, 'status' => 'diferencia', 'reason' => $grossMatches ? 'comision_distinta' : 'monto_distinto'];
    }

    private function missing(object $settlement, string $commissionPct, array $seen): void
    {
        DB::table('channel_ota_settlement_lines')->where('settlement_id', $settlement->id)->where('kind', 'faltante')->where('status', 'diferencia')->delete();

        $kept = DB::table('channel_ota_settlement_lines')->where('settlement_id', $settlement->id)->where('kind', 'faltante')->pluck('booking_id')->map(fn ($id): string => (string) $id)->all();
        $covered = DB::table('channel_ota_settlement_lines as l')->join('channel_ota_settlements as s', 's.id', '=', 'l.settlement_id')
            ->where('s.connection_id', $settlement->connection_id)->where('l.settlement_id', '!=', $settlement->id)->whereNotNull('l.booking_id')
            ->distinct()->pluck('l.booking_id')->map(fn ($id): string => (string) $id)->all();
        $exclude = array_flip([...array_keys($seen), ...$kept, ...$covered]);

        $candidates = DB::table('channel_ota_bookings as b')->leftJoin('channel_ota_product_mappings as m', 'm.id', '=', 'b.mapping_id')
            ->where('b.connection_id', $settlement->connection_id)->where('b.status', 'confirmada')
            ->whereBetween('b.travel_date', [$settlement->period_from, $settlement->period_to])
            ->where(fn ($query) => $query->whereNull('b.currency')->orWhere('b.currency', $settlement->currency))
            ->orderBy('b.travel_date')->orderBy('b.ota_booking_ref')
            ->get(['b.id', 'b.ota_booking_ref', 'b.travel_date', 'b.currency', 'b.pax', 'b.gross_amount', 'b.net_amount', 'b.reservation_id', 'm.price_mode', 'm.fixed_price'])
            ->reject(fn (object $booking): bool => isset($exclude[(string) $booking->id]));

        $next = (int) DB::table('channel_ota_settlement_lines')->where('settlement_id', $settlement->id)->max('line_no');

        foreach ($candidates as $booking) {
            $amounts = OtaBookingConversion::amounts($booking, $booking->price_mode === null ? null : $booking, $commissionPct);
            DB::table('channel_ota_settlement_lines')->insert([
                'settlement_id' => $settlement->id,
                'line_no' => ++$next,
                'kind' => 'faltante',
                'ota_booking_ref' => $booking->ota_booking_ref,
                'travel_date' => $booking->travel_date,
                'currency' => $settlement->currency,
                'booking_id' => $booking->id,
                'reservation_id' => $booking->reservation_id,
                'expected_gross' => $amounts['gross'] === null ? null : (string) $amounts['gross'],
                'expected_commission' => $amounts['commission'] === null ? null : (string) $amounts['commission'],
                'expected_net' => $amounts['net'] === null ? null : (string) $amounts['net'],
                'difference_amount' => $amounts['net'] === null ? null : (string) $amounts['net']->negated(),
                'status' => 'diferencia',
                'reason' => 'no_liquidada',
            ]);
        }
    }

    private function settleEarlier(object $settlement, array $bookingIds): void
    {
        if ($bookingIds === []) {
            return;
        }

        $matched = DB::table('channel_ota_settlement_lines')->where('settlement_id', $settlement->id)->where('kind', 'linea')->where('status', 'conciliada')->whereIn('booking_id', $bookingIds)->pluck('booking_id')->all();
        $earlier = DB::table('channel_ota_settlement_lines')->where('settlement_id', '!=', $settlement->id)->where('kind', 'faltante')->where('status', 'diferencia')->whereIn('booking_id', $matched);
        $affected = (clone $earlier)->distinct()->pluck('settlement_id')->all();

        $earlier->update([
            'status' => 'resuelta',
            'resolution' => 'liquidada_despues',
            'resolution_note' => 'La OTA la pagó en la liquidación '.$settlement->code.'.',
            'settled_in_id' => $settlement->id,
            'resolved_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($affected as $settlementId) {
            self::recount((string) $settlementId);
        }
    }

    private function bookings(string $connectionId, array $refs): Collection
    {
        $keys = array_values(array_unique(array_map(fn (mixed $ref): string => $this->key((string) $ref), $refs)));

        if ($keys === []) {
            return collect();
        }

        $rows = DB::table('channel_ota_bookings as b')->leftJoin('channel_ota_product_mappings as m', 'm.id', '=', 'b.mapping_id')
            ->where('b.connection_id', $connectionId)
            ->where(fn ($query) => $query->whereIn(DB::raw('lower(b.ota_booking_ref)'), $keys)->orWhereIn(DB::raw('lower(b.ota_alt_ref)'), $keys))
            ->get(['b.id', 'b.ota_booking_ref', 'b.ota_alt_ref', 'b.status', 'b.currency', 'b.pax', 'b.gross_amount', 'b.net_amount', 'b.reservation_id', 'm.price_mode', 'm.fixed_price']);
        $index = collect();

        foreach ($rows as $row) {
            $index->put($this->key((string) $row->ota_booking_ref), $row);

            if ($row->ota_alt_ref !== null && ! $index->has($this->key((string) $row->ota_alt_ref))) {
                $index->put($this->key((string) $row->ota_alt_ref), $row);
            }
        }

        return $index;
    }

    private function settledElsewhere(string $settlementId, array $bookingIds): array
    {
        if ($bookingIds === []) {
            return [];
        }

        return DB::table('channel_ota_settlement_lines')->where('settlement_id', '!=', $settlementId)->where('kind', 'linea')
            ->where(fn ($query) => $query->where('status', 'conciliada')->orWhere(fn ($query) => $query->where('status', 'resuelta')->where('resolution', '!=', 'descartada')))
            ->whereIn('booking_id', $bookingIds)->distinct()->pluck('booking_id')->mapWithKeys(fn ($id): array => [(string) $id => true])->all();
    }

    private function key(string $ref): string
    {
        return mb_strtolower(trim($ref));
    }
}
