<?php

declare(strict_types=1);

namespace App\Domain\Finance\Support;

use App\Domain\Shared\Money\Decimal;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class InvoicedAmounts
{
    public static function byReceivable(?string $reservationId = null): Collection
    {
        $invoices = DB::table('fin_invoices')->whereNotIn('status', InvoiceDirectory::VOID)->when($reservationId, fn ($query, string $id) => $query->where('reservation_id', $id))
            ->get(['receivable_id', 'reservation_id', 'currency', 'doc_type', 'total_amount']);
        $amounts = $invoices->whereNotNull('receivable_id')->groupBy('receivable_id')->map(self::net(...));
        $loose = $invoices->whereNull('receivable_id')->whereNotNull('reservation_id')->groupBy('reservation_id');

        if ($loose->isEmpty()) {
            return $amounts;
        }

        $receivables = DB::table('fin_receivables')->whereNull('deleted_at')->where('status', '<>', 'cancelada')->whereIn('reservation_id', $loose->keys())
            ->orderBy('due_date')->orderBy('code')->get(['id', 'reservation_id', 'currency', 'amount'])->groupBy('reservation_id');

        foreach ($loose as $reservation => $items) {
            foreach ($items->groupBy('currency') as $currency => $rows) {
                $left = self::net($rows);

                foreach (($receivables[$reservation] ?? collect())->where('currency', $currency) as $receivable) {
                    $own = $amounts[$receivable->id] ?? BigDecimal::zero();
                    $room = Decimal::of($receivable->amount)->minus($own);

                    if ($left->isPositive() && $room->isPositive()) {
                        $taken = BigDecimal::min($left, $room);
                        $amounts[$receivable->id] = $own->plus($taken);
                        $left = $left->minus($taken);
                    }
                }
            }
        }

        return $amounts;
    }

    private static function net(Collection $rows): BigDecimal
    {
        return $rows->reduce(fn (BigDecimal $sum, object $row): BigDecimal => $row->doc_type === '07' ? $sum->minus(Decimal::of($row->total_amount)) : $sum->plus(Decimal::of($row->total_amount)), BigDecimal::zero());
    }
}
