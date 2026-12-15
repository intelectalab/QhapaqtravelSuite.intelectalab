<?php

declare(strict_types=1);

namespace App\Domain\Booking\Support;

use App\Domain\Operations\Support\OperationsSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ScheduleConflicts
{
    public const DAY_MINUTES = 1440;

    public function __construct(private readonly OperationsSettings $settings) {}

    public function check(array $entries, ?string $arrivalTime = null, ?string $departureTime = null): array
    {
        if (! $this->settings->enabled('schedule_warnings')) {
            return [];
        }

        $timed = collect($entries)->filter(fn (array $entry): bool => filled($entry['time'] ?? null) && filled($entry['date'] ?? null) && ($entry['kind'] ?? '') !== 'alojamiento')
            ->map(fn (array $entry): array => [...$entry, 'start' => self::minutes((string) $entry['time']), 'end' => min(self::DAY_MINUTES, self::minutes((string) $entry['time']) + $this->duration($entry))])
            ->sortBy(fn (array $entry): string => $entry['date'].sprintf('%04d', $entry['start']))->values();
        $warnings = [];

        foreach ($timed->groupBy('date') as $date => $day) {
            $day = $day->values();

            foreach ($day as $index => $first) {
                foreach ($day->slice($index + 1) as $second) {
                    if ($first['start'] < $second['end'] && $second['start'] < $first['end']) {
                        $warnings[] = $this->warning('cruce', (string) $date, $first, $second, sprintf('«%s» (%s a %s) se cruza con «%s», que empieza a las %s.', $first['label'], self::clock($first['start']), self::clock($first['end']), $second['label'], self::clock($second['start'])));
                    }
                }
            }
        }

        if ($timed->isEmpty()) {
            return $warnings;
        }

        $firstDate = (string) $timed->min('date');
        $lastDate = (string) $timed->max('date');
        $firstDay = $timed->where('date', $firstDate)->values();
        $lastDay = $timed->where('date', $lastDate)->values();
        $arrivalTransfer = $firstDay->firstWhere('kind', 'traslado');
        $arrival = filled($arrivalTime) ? self::minutes((string) $arrivalTime) : null;

        foreach ($firstDay->where('kind', '<>', 'traslado') as $entry) {
            if ($arrival !== null && $entry['start'] < $arrival) {
                $warnings[] = $this->warning('antes_de_llegada', $firstDate, $entry, ['key' => 'vuelo_llegada', 'label' => 'Vuelo de llegada', 'start' => $arrival], sprintf('«%s» empieza a las %s, antes de la llegada del vuelo (%s).', $entry['label'], self::clock($entry['start']), self::clock($arrival)));
            } elseif ($arrivalTransfer !== null && $entry['start'] < $arrivalTransfer['start']) {
                $warnings[] = $this->warning('antes_de_llegada', $firstDate, $entry, $arrivalTransfer, sprintf('«%s» empieza a las %s, antes del traslado de llegada «%s» (%s).', $entry['label'], self::clock($entry['start']), $arrivalTransfer['label'], self::clock($arrivalTransfer['start'])));
            }
        }

        $departure = filled($departureTime) ? self::minutes((string) $departureTime) : null;
        $transfers = $lastDay->where('kind', 'traslado')->values();
        $departureTransfer = $lastDate === $firstDate && $transfers->count() < 2 ? null : $transfers->last();

        if ($departure !== null && $departureTransfer !== null && $departureTransfer['start'] > $departure) {
            $warnings[] = $this->warning('despues_del_vuelo', $lastDate, $departureTransfer, ['key' => 'vuelo_regreso', 'label' => 'Vuelo de regreso', 'start' => $departure], sprintf('El traslado «%s» sale a las %s y el vuelo de regreso es a las %s.', $departureTransfer['label'], self::clock($departureTransfer['start']), self::clock($departure)));
        }

        foreach ($lastDay->where('kind', '<>', 'traslado') as $entry) {
            if ($departure !== null && $entry['end'] > $departure) {
                $warnings[] = $this->warning('despues_del_vuelo', $lastDate, $entry, ['key' => 'vuelo_regreso', 'label' => 'Vuelo de regreso', 'start' => $departure], sprintf('«%s» termina a las %s, después del vuelo de regreso (%s).', $entry['label'], self::clock($entry['end']), self::clock($departure)));
            } elseif ($departureTransfer !== null && $entry['start'] >= $departureTransfer['start']) {
                $warnings[] = $this->warning('despues_del_vuelo', $lastDate, $entry, $departureTransfer, sprintf('«%s» empieza a las %s, después de que sale el traslado «%s» (%s).', $entry['label'], self::clock($entry['start']), $departureTransfer['label'], self::clock($departureTransfer['start'])));
            }
        }

        return collect($warnings)->unique('key')->values()->all();
    }

    public function forQuoteLines(Collection $lines, ?string $arrivalTime, ?string $departureTime): array
    {
        $products = DB::table('catalog_products as p')->leftJoin('catalog_product_types as t', 't.id', '=', 'p.product_type_id')
            ->whereIn('p.id', $lines->pluck('product_id')->filter()->unique()->values()->all())
            ->get(['p.id', 'p.name', 'p.duration_value', 'p.duration_unit', 't.name as type'])->keyBy('id');
        $firstTimes = $this->firstItineraryTimes($products->keys()->all());

        return $this->check($lines->values()->map(function (array $line, int $index) use ($products, $firstTimes): ?array {
            $product = $products->get($line['product_id'] ?? '');

            if ($product === null || $this->multiDay($product)) {
                return null;
            }

            return [
                'key' => 'linea-'.($index + 1),
                'label' => (string) $product->name,
                'date' => (string) $line['date'],
                'time' => $line['service_time'] ?? $firstTimes[$product->id] ?? null,
                'kind' => $this->kindOf((string) ($product->type ?? '')),
                'minutes' => $this->productMinutes($product),
            ];
        })->filter()->values()->all(), $arrivalTime, $departureTime);
    }

    public function forReservation(string $reservationId): array
    {
        $reservation = DB::table('booking_reservations')->where('id', $reservationId)->first(['arrival_time', 'departure_time', 'schedule_ack']);

        if ($reservation === null) {
            return ['items' => [], 'pending' => 0];
        }

        $services = DB::table('booking_reservation_services as s')->leftJoin('catalog_products as p', 'p.id', '=', 's.product_id')
            ->where('s.reservation_id', $reservationId)->whereNotIn('s.status', ['cancelado', 'rechazado'])->whereNull('s.replaced_by_id')
            ->orderBy('s.service_date')->orderBy('s.service_time')
            ->get(['s.code', 's.name', 's.service_date', 's.service_time', 's.service_kind', 'p.duration_value', 'p.duration_unit']);
        $warnings = $this->check($services->map(fn (object $service): array => [
            'key' => (string) $service->code,
            'label' => (string) $service->name,
            'date' => (string) $service->service_date,
            'time' => $service->service_time === null ? null : substr((string) $service->service_time, 0, 5),
            'kind' => (string) $service->service_kind,
            'minutes' => $service->service_kind === 'tour' && $service->duration_unit === 'horas' ? (int) round((float) $service->duration_value * 60) : null,
        ])->all(), $reservation->arrival_time, $reservation->departure_time);

        return self::withAck($warnings, $reservation->schedule_ack);
    }

    public static function withAck(array $warnings, mixed $ack): array
    {
        $acknowledged = is_string($ack) ? (array) json_decode($ack, true) : (array) $ack;

        return [
            'items' => array_map(fn (array $warning): array => [...$warning, 'acknowledged' => in_array($warning['key'], $acknowledged, true)], $warnings),
            'pending' => count(array_filter($warnings, fn (array $warning): bool => ! in_array($warning['key'], $acknowledged, true))),
        ];
    }

    public static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', array_pad(explode(':', $time), 2, '0'));

        return $hours * 60 + $minutes;
    }

    public static function clock(int $minutes): string
    {
        $minutes = max(0, min(self::DAY_MINUTES - 1, $minutes));

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function duration(array $entry): int
    {
        $minutes = $entry['minutes'] ?? null;

        return is_int($minutes) && $minutes > 0 ? $minutes : $this->settings->scheduleDefaultMinutes();
    }

    private function warning(string $type, string $date, array $first, array $second, string $text): array
    {
        return [
            'key' => substr(hash('sha256', implode('|', [$type, $date, $first['key'], $first['start'], $second['key'], $second['start']])), 0, 16),
            'type' => $type,
            'date' => $date,
            'first' => $first['label'],
            'second' => $second['label'],
            'time' => self::clock((int) $second['start']),
            'text' => 'El '.CarbonImmutable::parse($date)->format('d/m').': '.$text,
        ];
    }

    private function kindOf(string $type): string
    {
        $type = mb_strtolower($type);

        return match (true) {
            str_contains($type, 'traslado') => 'traslado',
            str_contains($type, 'alojamiento'), str_contains($type, 'hotel') => 'alojamiento',
            default => 'tour',
        };
    }

    private function multiDay(object $product): bool
    {
        return $product->duration_unit === 'noches' || ($product->duration_unit === 'días' && (float) $product->duration_value > 1);
    }

    private function productMinutes(object $product): ?int
    {
        return match ($product->duration_unit) {
            'horas' => (int) round((float) $product->duration_value * 60),
            'días' => self::DAY_MINUTES,
            default => null,
        };
    }

    private function firstItineraryTimes(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return DB::table('catalog_itineraries as it')->join('catalog_itinerary_days as d', 'd.itinerary_id', '=', 'it.id')->join('catalog_itinerary_items as x', 'x.day_id', '=', 'd.id')
            ->whereIn('it.product_id', $productIds)->where('it.is_default', true)->where('d.day_number', 1)->whereNotNull('x.start_time')
            ->groupBy('it.product_id')->selectRaw('it.product_id, min(x.start_time) as start_time')->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->product_id => substr((string) $row->start_time, 0, 5)])->all();
    }
}
