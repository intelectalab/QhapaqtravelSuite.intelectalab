<?php

declare(strict_types=1);

namespace App\Domain\Booking\Inventory;

use App\Domain\Booking\Contracts\InventoryReader;
use Illuminate\Support\Facades\DB;

final class DatabaseInventoryReader implements InventoryReader
{
    public function soldOn(string $productId, string $date): int
    {
        return $this->soldBetween([$productId], $date, $date)["{$productId}|{$date}"] ?? 0;
    }

    public function soldBetween(array $productIds, string $from, string $to): array
    {
        if ($productIds === []) {
            return [];
        }

        $perReservation = DB::table('booking_reservation_services as s')
            ->join('booking_reservations as r', 'r.id', '=', 's.reservation_id')
            ->whereIn('s.product_id', $productIds)
            ->whereBetween('s.service_date', [$from, $to])
            ->where('s.status', '<>', 'cancelado')
            ->whereNotIn('r.status', ['borrador', 'cancelada'])
            ->whereNull('r.deleted_at')
            ->groupBy('s.product_id', 's.service_date', 's.reservation_id')
            ->selectRaw('s.product_id, s.service_date, max(coalesce(s.pax, 0)) as pax');

        return DB::query()->fromSub($perReservation, 'x')->groupBy('product_id', 'service_date')
            ->selectRaw('product_id, service_date, sum(pax) as sold')->get()
            ->mapWithKeys(fn (object $row): array => ["{$row->product_id}|{$row->service_date}" => (int) $row->sold])
            ->all();
    }

    public function heldOn(string $productId, string $date): int
    {
        return (int) DB::table('catalog_availability_holds')
            ->where('product_id', $productId)
            ->where('service_date', $date)
            ->where('status', 'hold')
            ->where('expires_at', '>', now())
            ->sum('quantity');
    }
}
