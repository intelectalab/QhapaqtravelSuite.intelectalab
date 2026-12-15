<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Support;

use Illuminate\Support\Facades\DB;

final class DepartureSeats
{
    public static function take(string $departureId, int $pax, ?string $actorId = null): int
    {
        return DB::update(
            "update catalog_product_departures set sold = sold + ?, status = case when sold + ? >= capacity then 'completa' else status end, updated_by = coalesce(?, updated_by) where id = ?",
            [$pax, $pax, $actorId, $departureId],
        );
    }

    public static function release(string $departureId, int $pax, ?string $actorId = null): int
    {
        return DB::update(
            "update catalog_product_departures set sold = greatest(0, sold - ?), status = case when status = 'completa' and sold - ? < capacity then 'abierta' else status end, updated_by = coalesce(?, updated_by) where id = ?",
            [$pax, $pax, $actorId, $departureId],
        );
    }
}
