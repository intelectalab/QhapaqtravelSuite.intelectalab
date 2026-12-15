<?php

declare(strict_types=1);

namespace App\Domain\Operations\Support;

use App\Domain\Iam\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SharedDepartureDirectory
{
    public const PAST_DAYS = 30;

    public function __construct(
        private readonly OpsCommon $common,
        private readonly SharedDepartures $departures,
        private readonly ResourceDirectory $resources,
    ) {}

    public function list(User $viewer): array
    {
        $today = $this->common->today();
        $from = CarbonImmutable::parse($today)->subDays(self::PAST_DAYS)->toDateString();
        $rows = $this->query()->where('d.service_date', '>=', $from)->where('d.status', '<>', 'cancelada')
            ->orderBy('d.service_date')->orderByRaw('d.service_time nulls last')->orderBy('d.code')->get();
        $stats = $this->memberStats($rows->pluck('id')->all());
        $items = $rows->map(fn (object $row): array => $this->shape($row, $stats->get($row->id), $viewer))->values();
        $live = $items->filter(fn (array $item): bool => $item['date'] >= $today && in_array($item['status'], SharedDepartures::LIVE, true));

        return [
            'items' => $items,
            'today' => $today,
            'kpis' => [
                'today' => $items->where('date', $today)->count(),
                'without_resources' => $live->where('resource_status', 'pendiente')->count(),
                'over_capacity' => $live->where('over_capacity', true)->count(),
                'below_min' => $live->where('below_min', true)->count(),
                'passengers' => (int) $live->sum('seats_taken'),
            ],
            'can' => ['assign' => $viewer->can('operations.assign'), 'costs' => $viewer->can('finance.profitability')],
        ];
    }

    public function find(User $viewer, string $code): ?array
    {
        $row = $this->query()->where('d.code', $code)->first();

        if ($row === null) {
            return null;
        }

        $members = $this->membersOf((string) $row->id);
        $live = $members->where('status', '<>', 'cancelada');
        $checkins = DB::table('ops_assignment_checkins')->whereIn('assignment_id', $live->pluck('assignment_id')->all())->whereNull('undone_at')->pluck('checked_at', 'passenger_id');
        $roster = DB::table('booking_passengers as p')->join('booking_reservations as r', 'r.id', '=', 'p.reservation_id')
            ->whereIn('p.reservation_id', $live->pluck('reservation_id')->unique()->all())
            ->orderBy('r.code')->orderByDesc('p.is_lead')->orderBy('p.seq')
            ->get(['p.id', 'p.full_name', 'p.pax_type', 'p.nationality', 'p.diet_notes', 'p.is_lead', 'p.phone', 'r.code as reservation_code']);
        $canAssign = $viewer->can('operations.assign');
        $costs = $viewer->can('finance.profitability');
        $stats = $this->memberStats([(string) $row->id]);

        return [
            ...$this->shape($row, $stats->get($row->id), $viewer),
            'notes' => $row->notes,
            'warnings_ack' => $row->warnings_ack ? json_decode((string) $row->warnings_ack, true) : null,
            'members' => $members->map(fn (array $member): array => [
                ...$member,
                ...($costs ? ['cost_share' => $this->departures->shareOf($row, $member['pax'])] : []),
            ])->values(),
            'roster' => $roster->map(fn (object $pax): array => [
                'id' => $pax->id,
                'name' => $pax->full_name,
                'type' => $pax->pax_type,
                'nationality' => $pax->nationality,
                'diet' => $pax->diet_notes,
                'lead' => (bool) $pax->is_lead,
                'phone' => $pax->is_lead ? $pax->phone : null,
                'reservation' => $pax->reservation_code,
                'checked_at' => $checkins[$pax->id] ?? null,
            ])->values(),
            'targets' => $canAssign ? $this->targets($row) : [],
            'options' => $canAssign ? $this->resources->options() : null,
            'languages' => collect(ResourceDirectory::LANGUAGES)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
        ];
    }

    public function forAssignment(string $departureId, string $resourceColumn, string $resourceId): ?array
    {
        $row = $this->query()->where('d.id', $departureId)->first();

        if ($row === null) {
            return null;
        }

        $members = $this->membersOf($departureId)->where('status', '<>', 'cancelada');

        return [
            'code' => $row->code,
            'label' => $row->label,
            'language' => $row->language,
            'passengers' => (int) $row->seats_taken,
            'capacity' => $row->capacity === null ? null : (int) $row->capacity,
            'meeting_point' => $row->meeting_point,
            'reservations' => $members->sortBy(fn (array $member): string => ($member['pickup']['resolved']['time'] ?? '99:99').'|'.$member['reservation']['code'])->map(fn (array $member): array => [
                'assignment_id' => $member['assignment_id'],
                'reservation' => $member['reservation']['code'],
                'passengers' => $member['pax'],
                'status' => $member['status'],
                'mine' => DB::table('ops_assignments')->where('id', $member['assignment_id'])->where(str_replace('a.', '', $resourceColumn), $resourceId)->exists(),
                'pickup' => $member['pickup']['resolved'] === null ? null : ['point' => $member['pickup']['resolved']['point'], 'address' => $member['pickup']['resolved']['address'], 'time' => $member['pickup']['resolved']['time']],
            ])->values()->all(),
        ];
    }

    private function targets(object $row): array
    {
        return DB::table('ops_shared_departures')->where('product_id', $row->product_id)->where('service_date', $row->service_date)->where('service_kind', $row->service_kind)
            ->whereIn('status', SharedDepartures::LIVE)->where('id', '<>', $row->id)->orderBy('service_time')->orderBy('code')
            ->get(['code', 'service_time', 'language', 'seats_taken', 'capacity'])
            ->map(fn (object $target): array => ['code' => $target->code, 'time' => OpsCommon::time($target->service_time), 'language' => $target->language, 'seats_taken' => (int) $target->seats_taken, 'capacity' => $target->capacity === null ? null : (int) $target->capacity])
            ->values()->all();
    }

    private function membersOf(string $departureId): Collection
    {
        $stops = collect(app(PickupList::class)->forDeparture($departureId))
            ->flatMap(fn (array $stop): array => array_map(fn (array $item): array => [$item['assignment_id'], ['point' => $stop['point'], 'address' => $stop['address'], 'time' => $stop['time'], 'source' => $stop['source']]], $stop['reservations']))
            ->mapWithKeys(fn (array $pair): array => [$pair[0] => $pair[1]]);

        return DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->join('booking_reservations as r', 'r.id', '=', 'o.reservation_id')
            ->join('crm_clients as c', 'c.id', '=', 'r.client_id')->join('booking_reservation_services as s', 's.id', '=', 'a.reservation_service_id')
            ->where('a.shared_departure_id', $departureId)->whereNull('o.deleted_at')->orderBy('r.code')
            ->get(['a.id', 'a.status', 'a.lock_version', 'a.service_label', 'a.service_time', 'a.pickup_point', 'a.pickup_address', 'a.pickup_time', 'o.code as order_code', 'o.status as order_status', 'r.id as reservation_id', 'r.code as reservation_code', 'c.name as client_name', 's.code as service_code',
                DB::raw('coalesce(s.pax, (select count(*) from booking_passengers bp where bp.reservation_id = r.id))::int as pax')])
            ->map(fn (object $member): array => [
                'assignment_id' => $member->id,
                'lock_version' => (int) $member->lock_version,
                'status' => $member->order_status === 'cancelada' ? 'cancelada' : $member->status,
                'label' => $member->service_label,
                'time' => OpsCommon::time($member->service_time),
                'order_code' => $member->order_code,
                'reservation_id' => $member->reservation_id,
                'reservation' => ['code' => $member->reservation_code, 'client' => $member->client_name],
                'service_code' => $member->service_code,
                'pax' => (int) $member->pax,
                'pickup' => [
                    'point' => $member->pickup_point,
                    'address' => $member->pickup_address,
                    'time' => OpsCommon::time($member->pickup_time),
                    'resolved' => $stops->get((string) $member->id),
                ],
            ])->values();
    }

    private function memberStats(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->whereIn('a.shared_departure_id', $ids)->whereNull('o.deleted_at')
            ->where('a.status', '<>', 'cancelada')->where('o.status', '<>', 'cancelada')
            ->groupBy('a.shared_departure_id')
            ->selectRaw("a.shared_departure_id as id, count(*) as total, count(distinct o.reservation_id) as reservations, sum(case when a.status = 'pendiente' then 1 else 0 end) as pending, sum(case when a.status in ('confirmada', 'en_curso', 'completada') then 1 else 0 end) as confirmed")
            ->get()->keyBy('id');
    }

    private function shape(object $row, ?object $stats, User $viewer): array
    {
        $total = (int) ($stats->total ?? 0);
        $seats = (int) $row->seats_taken;
        $capacity = $row->capacity === null ? null : (int) $row->capacity;

        return [
            'code' => $row->code,
            'lock_version' => (int) $row->lock_version,
            'label' => $row->label,
            'product' => ['code' => $row->product_code, 'name' => $row->product_name],
            'kind' => $row->service_kind,
            'date' => $row->service_date,
            'time' => OpsCommon::time($row->service_time),
            'language' => $row->language,
            'language_label' => $row->language === null ? null : (ResourceDirectory::LANGUAGES[$row->language] ?? $row->language),
            'status' => $row->status,
            'status_label' => SharedDepartures::STATUSES[$row->status] ?? $row->status,
            'seats_taken' => $seats,
            'capacity' => $capacity,
            'min_pax' => (int) $row->min_pax,
            'reservations' => (int) ($stats->reservations ?? 0),
            'resource_status' => match (true) {
                $total === 0 || (int) $stats->pending > 0 => 'pendiente',
                (int) $stats->confirmed === $total => 'confirmada',
                default => 'asignada',
            },
            'over_capacity' => $capacity !== null && $seats > $capacity,
            'below_min' => $seats < (int) $row->min_pax,
            'meeting_point' => $row->meeting_point,
            'guide' => $row->guide_id ? ['id' => $row->guide_id, 'name' => $row->guide_name] : null,
            'driver' => $row->driver_id ? ['id' => $row->driver_id, 'name' => $row->driver_name] : null,
            'vehicle' => $row->vehicle_id ? ['id' => $row->vehicle_id, 'name' => "{$row->vehicle_plate} · {$row->vehicle_type}", 'capacity' => (int) $row->vehicle_capacity] : null,
            ...($viewer->can('finance.profitability') ? ['shared_cost' => (string) $row->shared_cost, 'cost_currency' => $row->cost_currency] : []),
        ];
    }

    private function query(): Builder
    {
        return DB::table('ops_shared_departures as d')->join('catalog_products as p', 'p.id', '=', 'd.product_id')
            ->leftJoin('ops_guides as g', 'g.id', '=', 'd.guide_id')->leftJoin('ops_drivers as dr', 'dr.id', '=', 'd.driver_id')->leftJoin('ops_vehicles as v', 'v.id', '=', 'd.vehicle_id')
            ->select(['d.*', 'p.code as product_code', 'p.name as product_name', 'g.full_name as guide_name', 'dr.full_name as driver_name', 'v.plate as vehicle_plate', 'v.vehicle_type', 'v.capacity as vehicle_capacity']);
    }
}
