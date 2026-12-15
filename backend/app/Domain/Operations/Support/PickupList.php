<?php

declare(strict_types=1);

namespace App\Domain\Operations\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PickupList
{
    public const UNKNOWN = 'Punto por confirmar';

    public const SOURCES = ['operaciones' => 'Definido por operaciones', 'cliente' => 'Indicado por el cliente', 'hotel' => 'Hotel de esa noche', 'encuentro' => 'Punto de encuentro', 'pendiente' => 'Por confirmar'];

    public function forDeparture(string $departureId): array
    {
        return $this->stops($this->rows()->where('a.shared_departure_id', $departureId)->get());
    }

    public function forAssignment(string $assignmentId): array
    {
        return $this->stops($this->rows()->where('a.id', $assignmentId)->get());
    }

    public function resolve(object $row): array
    {
        if (filled($row->pickup_point)) {
            return ['point' => trim((string) $row->pickup_point), 'address' => $row->pickup_address ? trim((string) $row->pickup_address) : null, 'source' => 'operaciones'];
        }

        $web = DB::table('booking_reservation_web_snapshots')->where('reservation_id', $row->reservation_id)
            ->orderByRaw('product_id = ? desc', [$row->product_id])->orderByRaw('service_date = ? desc', [$row->service_date])->orderBy('service_date')
            ->first(['pickup_point', 'pickup_address']);

        if ($web !== null && (filled($web->pickup_point) || filled($web->pickup_address))) {
            return ['point' => trim((string) ($web->pickup_point ?: $web->pickup_address)), 'address' => filled($web->pickup_point) && filled($web->pickup_address) ? trim((string) $web->pickup_address) : null, 'source' => 'cliente'];
        }

        $hotel = $this->hotel((string) $row->reservation_id, (string) $row->service_date);

        if ($hotel !== null) {
            return ['point' => $hotel, 'address' => null, 'source' => 'hotel'];
        }

        $meeting = $row->shared_meeting ?: $row->departure_meeting ?: $row->product_pickup;

        return filled($meeting)
            ? ['point' => trim((string) $meeting), 'address' => null, 'source' => 'encuentro']
            : ['point' => self::UNKNOWN, 'address' => null, 'source' => 'pendiente'];
    }

    private function hotel(string $reservationId, string $date): ?string
    {
        $rooming = DB::table('ops_rooming_lists')->where('reservation_id', $reservationId)->whereNull('deleted_at')->whereNotNull('hotel_name')
            ->where('check_in', '<=', $date)->where('check_out', '>=', $date)
            ->orderByRaw('check_out = ? asc', [$date])->orderByDesc('check_in')->value('hotel_name');

        if (filled($rooming)) {
            return trim((string) $rooming);
        }

        $lodging = DB::table('booking_reservation_services')->where('reservation_id', $reservationId)->where('service_kind', 'alojamiento')
            ->whereNotIn('status', ['cancelado', 'rechazado'])->whereNull('replaced_by_id')
            ->where('service_date', '<=', $date)->whereRaw('service_date + coalesce(nights, 1) >= ?::date', [$date])
            ->orderByRaw('service_date + coalesce(nights, 1) = ?::date asc', [$date])->orderByDesc('service_date')->value('name');

        return filled($lodging) ? trim((string) $lodging) : null;
    }

    private function rows(): Builder
    {
        return DB::table('ops_assignments as a')
            ->join('ops_orders as o', 'o.id', '=', 'a.order_id')
            ->join('booking_reservation_services as s', 's.id', '=', 'a.reservation_service_id')
            ->join('booking_reservations as r', 'r.id', '=', 's.reservation_id')
            ->leftJoin('ops_shared_departures as sd', 'sd.id', '=', 'a.shared_departure_id')
            ->leftJoin('catalog_product_departures as cd', 'cd.id', '=', 's.departure_id')
            ->leftJoin('catalog_products as p', 'p.id', '=', 's.product_id')
            ->whereNull('o.deleted_at')
            ->where('a.status', '<>', 'cancelada')
            ->select([
                'a.id', 'a.pickup_point', 'a.pickup_address', 'a.pickup_time', 'a.service_date', 'a.service_time',
                'r.id as reservation_id', 'r.code as reservation_code', 's.product_id',
                DB::raw('coalesce(s.pax, (select count(*) from booking_passengers bp where bp.reservation_id = s.reservation_id))::int as pax'),
                'sd.meeting_point as shared_meeting', 'cd.meeting_point as departure_meeting', 'p.pickup_text as product_pickup',
            ]);
    }

    private function stops(Collection $rows): array
    {
        $passengers = DB::table('booking_passengers')->whereIn('reservation_id', $rows->pluck('reservation_id')->unique()->values())
            ->orderByDesc('is_lead')->orderBy('seq')
            ->get(['reservation_id', 'full_name', 'pax_type', 'diet_notes', 'is_lead', 'is_placeholder', 'phone'])
            ->groupBy('reservation_id');

        return $rows->map(function (object $row) use ($passengers): array {
            $people = $passengers->get($row->reservation_id, collect());
            $lead = $people->firstWhere('is_lead', true);

            return [
                ...$this->resolve($row),
                'time' => OpsCommon::time($row->pickup_time ?? $row->service_time),
                'reservation' => [
                    'assignment_id' => (string) $row->id,
                    'code' => (string) $row->reservation_code,
                    'pax' => (int) $row->pax,
                    'contact' => $lead && filled($lead->phone) ? (string) $lead->phone : null,
                    'passengers' => $people->map(fn (object $pax): array => [
                        'name' => (string) $pax->full_name,
                        'type' => (string) $pax->pax_type,
                        'lead' => (bool) $pax->is_lead,
                        'attention' => trim((string) $pax->diet_notes) !== '',
                    ])->values()->all(),
                ],
            ];
        })
            ->groupBy(fn (array $item): string => Str::lower(Str::squish(Str::ascii($item['point']))))
            ->map(function (Collection $items): array {
                $times = $items->pluck('time')->filter()->sort()->values();
                $reservations = $items->pluck('reservation')->sortBy('code')->values();

                return [
                    'point' => $items->first()['point'],
                    'address' => $items->pluck('address')->filter()->first(),
                    'source' => $items->first()['source'],
                    'time' => $times->first(),
                    'pax' => (int) $reservations->sum('pax'),
                    'reservations' => $reservations->all(),
                ];
            })
            ->sortBy(fn (array $stop): string => ($stop['time'] ?? '99:99').'|'.Str::lower($stop['point']))
            ->values()
            ->all();
    }
}
