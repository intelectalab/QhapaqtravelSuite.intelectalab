<?php

declare(strict_types=1);

namespace App\Domain\Growth\Ota;

use App\Domain\Catalog\Support\DepartureDirectory;
use App\Domain\Catalog\Support\RateResolver;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class OtaAvailability
{
    public const FREE_SALE = 99;

    public const MAX_DAYS = 365;

    public const PUSH_DAYS = 90;

    public function __construct(private readonly TenantContext $context) {}

    public function slots(object $connection, object $mapping, string $from, string $to, ?string $excludeHold = null): array
    {
        $timezone = $this->context->timezone();
        $today = CarbonImmutable::now($timezone)->toDateString();
        $from = max($from, $today);
        $last = CarbonImmutable::parse($from)->addDays(self::MAX_DAYS)->toDateString();
        $to = min($to, $last);

        if ($to < $from) {
            return [];
        }

        $product = DB::table('catalog_products')->where('id', $mapping->product_id)->first(['id', 'code', 'name', 'status', 'availability_model', 'maximum_passengers']);

        if ($product === null || $product->status !== 'ACTIVE') {
            return [];
        }

        $rates = DB::table('catalog_rates')->where('product_id', $product->id)->get(['segment', 'channel', 'rate_type', 'status', 'valid_from', 'valid_to', 'price', 'cost', 'currency']);
        $closed = (bool) $mapping->stop_sale || $mapping->status !== 'activo' || $connection->status === 'pausado';
        $slots = [];

        foreach ($this->openings($product, $from, $to, $excludeHold) as $opening) {
            $vacancies = $closed ? 0 : $opening['vacancies'];
            $vacancies = $mapping->allotment === null ? $vacancies : min($vacancies, (int) $mapping->allotment);
            [$price, $currency] = self::unitPrice($connection, $mapping, $rates, $opening['date']);

            $slots[] = [
                'date' => $opening['date'],
                'time' => $opening['time'],
                'start' => CarbonImmutable::parse("{$opening['date']} {$opening['time']}", $timezone)->toIso8601String(),
                'vacancies' => max(0, $vacancies),
                'capacity' => $opening['capacity'],
                'departure_id' => $opening['departure_id'],
                'currency' => $currency,
                'price' => $price,
            ];
        }

        return $slots;
    }

    public function slot(object $connection, object $mapping, string $date, ?string $time, ?string $excludeHold = null): ?array
    {
        $slots = array_values(array_filter($this->slots($connection, $mapping, $date, $date, $excludeHold), fn (array $slot): bool => $time === null || $time === '' || $slot['time'] === substr($time, 0, 5)));

        return $slots[0] ?? null;
    }

    public function listings(object $connection, ?array $productIds = null, int $days = self::PUSH_DAYS): array
    {
        $from = CarbonImmutable::now($this->context->timezone())->toDateString();
        $to = CarbonImmutable::parse($from)->addDays($days)->toDateString();

        return DB::table('channel_ota_product_mappings as m')->join('catalog_products as p', 'p.id', '=', 'm.product_id')
            ->where('m.connection_id', $connection->id)->whereIn('m.status', ['pendiente', 'activo', 'error'])
            ->when($productIds !== null, fn ($query) => $query->whereIn('m.product_id', $productIds))
            ->orderBy('p.code')
            ->get(['m.*', 'p.code as product_code'])
            ->map(fn (object $mapping): array => [
                'product' => $mapping->product_code,
                'ota_product_ref' => $mapping->ota_product_ref,
                'ota_option_ref' => $mapping->ota_option_ref,
                'price_mode' => $mapping->price_mode,
                'fixed_price' => $mapping->fixed_price,
                'markup_pct' => (string) $connection->markup_pct,
                'slots' => $this->slots($connection, (object) [...(array) $mapping, 'status' => 'activo', 'stop_sale' => $mapping->stop_sale || $mapping->status === 'pausado'], $from, $to),
            ])->all();
    }

    public static function unitPrice(object $connection, object $mapping, iterable $rates, string $date): array
    {
        if ($mapping->price_mode === 'fijo' && $mapping->fixed_price !== null) {
            $rate = RateResolver::pick($rates, $date, ['Adulto', 'Pasajero'], 'Directo');

            return [(string) Decimal::money((string) $mapping->fixed_price), is_object($rate) ? trim((string) $rate->currency) : 'USD'];
        }

        $rate = RateResolver::pick($rates, $date, ['Adulto', 'Pasajero'], $mapping->price_mode === 'neto' ? 'B2B' : 'Directo');

        if (! is_object($rate)) {
            return [null, null];
        }

        $base = BigDecimal::of((string) $rate->price);
        $price = $mapping->price_mode === 'neto' ? $base : $base->multipliedBy(BigDecimal::of((string) $connection->markup_pct)->plus(100))->dividedBy(100, 2, RoundingMode::HALF_UP);

        return [(string) Decimal::round2($price), trim((string) $rate->currency)];
    }

    private function openings(object $product, string $from, string $to, ?string $excludeHold): array
    {
        if ($product->availability_model === 'POR_SALIDA') {
            $held = DB::table('catalog_availability_holds')->where('status', 'hold')->where('expires_at', '>', now())
                ->whereIn('departure_id', DB::table('catalog_product_departures')->where('product_id', $product->id)->select('id'))
                ->when($excludeHold !== null, fn ($query) => $query->where('id', '<>', $excludeHold))
                ->selectRaw('departure_id, sum(quantity) as total')->groupBy('departure_id')->pluck('total', 'departure_id');

            return DB::table('catalog_product_departures')->where('product_id', $product->id)->whereBetween('departure_date', [$from, $to])
                ->where('status', '<>', 'cancelada')->orderBy('departure_date')->orderBy('departure_time')
                ->get(['id', 'departure_date', 'departure_time', 'capacity', 'sold', 'status'])
                ->map(fn (object $departure): array => [
                    'date' => (string) $departure->departure_date,
                    'time' => $departure->departure_time === null ? '00:00' : substr((string) $departure->departure_time, 0, 5),
                    'vacancies' => DepartureDirectory::available($departure, (int) ($held[$departure->id] ?? 0)),
                    'capacity' => (int) $departure->capacity,
                    'departure_id' => (string) $departure->id,
                ])->all();
        }

        $ranges = DB::table('catalog_availability_ranges')->where('product_id', $product->id)->whereNull('deleted_at')
            ->where('date_from', '<=', $to)->where('date_to', '>=', $from)->where('status', '<>', 'disponible')->get(['date_from', 'date_to']);
        $daily = $product->maximum_passengers === null ? self::FREE_SALE : max(1, (int) $product->maximum_passengers);
        $openings = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $date = $day->toDateString();
            $blocked = $ranges->contains(fn (object $range): bool => (string) $range->date_from <= $date && (string) $range->date_to >= $date);
            $openings[] = ['date' => $date, 'time' => '00:00', 'vacancies' => $blocked ? 0 : $daily, 'capacity' => $daily, 'departure_id' => null];
        }

        return $openings;
    }
}
