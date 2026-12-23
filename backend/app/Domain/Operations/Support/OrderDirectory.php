<?php

declare(strict_types=1);

namespace App\Domain\Operations\Support;

use App\Domain\Booking\Actions\ProviderServiceResponse;
use App\Domain\Booking\Support\ReservationSections;
use App\Domain\Finance\Support\NetSales;
use App\Domain\Iam\Models\User;
use App\Domain\Operations\Actions\RoomingPrefill;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OrderDirectory
{
    public const ACTIVE = ['planificada', 'pendiente_asignacion', 'asignada', 'confirmada', 'en_ejecucion'];

    public const OPEN_INCIDENT = ['abierta', 'en_proceso'];

    public const REPLICATED_KINDS = ['tour', 'traslado'];

    public const MARGIN_PERMISSIONS = ['finance.profitability', 'catalog.products.view_profitability', 'quotes.approve_internal'];

    public function __construct(private readonly OpsCommon $common, private readonly ResourceDirectory $resources, private readonly EvidenceStore $evidences, private readonly RoomingPrefill $prefill) {}

    public function list(User $viewer, ?string $code = null): array
    {
        $today = $this->common->today();
        $orders = DB::table('ops_orders as o')
            ->join('booking_reservations as r', 'r.id', '=', 'o.reservation_id')
            ->join('crm_clients as c', 'c.id', '=', 'r.client_id')
            ->leftJoin('iam_users as u', 'u.id', '=', 'o.coordinator_id')
            ->whereNull('o.deleted_at')
            ->when($code !== null, fn ($query) => $query->where('o.code', $code))
            ->orderBy('o.date_from')
            ->get(['o.id', 'o.code', 'o.lock_version', 'o.title', 'o.status', 'o.date_from', 'o.date_to', 'o.created_at', 'o.cancel_reason', 'r.id as reservation_id', 'r.code as reservation_code', 'r.status as reservation_status', 'r.channel as reservation_channel', 'c.name as client_name', 'u.id as coordinator_id', 'u.name as coordinator_name', 'u.avatar_color as coordinator_color']);
        $ids = $orders->pluck('id');
        $assignments = DB::table('ops_assignments')->whereIn('order_id', $ids)->get(['order_id', 'status', 'service_date']);
        $tasks = DB::table('ops_order_tasks')->whereIn('order_id', $ids)->whereNull('deleted_at')->get(['order_id', 'done']);
        $incidents = DB::table('ops_incidents')->whereIn('order_id', $ids)->whereIn('status', self::OPEN_INCIDENT)->get(['order_id', 'severity']);
        $passengers = DB::table('booking_passengers')->whereIn('reservation_id', $orders->pluck('reservation_id'))->selectRaw('reservation_id, count(*) as total')->groupBy('reservation_id')->pluck('total', 'reservation_id');
        $services = DB::table('booking_reservation_services')->whereIn('reservation_id', $orders->pluck('reservation_id'))->where('status', '<>', 'cancelado')->selectRaw('reservation_id, count(*) as total')->groupBy('reservation_id')->pluck('total', 'reservation_id');

        return [
            'today' => $today,
            'can' => ['assign' => $viewer->can('operations.assign'), 'close' => $viewer->can('operations.close')],
            'kpis' => $this->kpis(),
            'items' => $orders->map(function (object $order) use ($assignments, $tasks, $incidents, $passengers, $services): array {
                $own = $assignments->where('order_id', $order->id);
                $ownTasks = $tasks->where('order_id', $order->id);
                $ownIncidents = $incidents->where('order_id', $order->id);

                return [
                    'id' => $order->id,
                    'code' => $order->code,
                    'lock_version' => (int) $order->lock_version,
                    'title' => $order->title,
                    'status' => $order->status,
                    'date_from' => $order->date_from,
                    'date_to' => $order->date_to,
                    'created_at' => $order->created_at,
                    'reservation' => ['code' => $order->reservation_code, 'status' => $order->reservation_status, 'client' => $order->client_name, 'channel' => $order->reservation_channel],
                    'services' => (int) ($services[$order->reservation_id] ?? 0),
                    'coordinator' => ['id' => $order->coordinator_id, 'name' => $order->coordinator_name, 'color' => $order->coordinator_color],
                    'passengers' => (int) ($passengers[$order->reservation_id] ?? 0),
                    'assignments' => ['total' => $own->count(), 'pending' => $own->where('status', 'pendiente')->count(), 'confirmed' => $own->whereIn('status', ['confirmada', 'en_curso', 'completada'])->count()],
                    'tasks' => ['total' => $ownTasks->count(), 'done' => $ownTasks->where('done', true)->count()],
                    'open_incidents' => $ownIncidents->count(),
                    'critical' => $ownIncidents->where('severity', 'critica')->count() > 0,
                ];
            })->values(),
            'candidates' => $viewer->can('operations.assign') ? $this->candidates() : [],
            'coordinators' => $viewer->can('operations.assign') ? $this->common->coordinators() : [],
            'viewer_id' => $viewer->getKey(),
        ];
    }

    public function kpis(): array
    {
        $today = $this->common->today();
        $tomorrow = $this->common->now()->addDay()->toDateString();
        $orders = DB::table('ops_orders')->whereNull('deleted_at');
        $assignments = DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->whereNull('o.deleted_at')->whereIn('o.status', self::ACTIVE)->get(['a.status', 'a.service_date']);
        $incidents = DB::table('ops_incidents')->whereIn('status', self::OPEN_INCIDENT)->get(['severity']);

        return [
            'running' => (clone $orders)->where('status', 'en_ejecucion')->count(),
            'pending_assignment' => $assignments->where('status', 'pendiente')->where('service_date', '>=', $today)->count(),
            'services_today' => $assignments->where('service_date', $today)->count(),
            'services_tomorrow' => $assignments->where('service_date', $tomorrow)->count(),
            'open_incidents' => $incidents->count(),
            'critical_incidents' => $incidents->where('severity', 'critica')->count(),
        ];
    }

    public function order(string $reference): ?object
    {
        return DB::table('ops_orders')->whereNull('deleted_at')->where(Str::isUuid($reference) ? 'id' : 'code', $reference)->first();
    }

    public function closeChecks(User $viewer, string $reference): ?array
    {
        $order = $this->order($reference);

        if ($order === null) {
            return null;
        }

        $checks = $this->checks($order->id, $order->reservation_id);
        $pending = DB::table('ops_order_tasks')->where('order_id', $order->id)->whereNull('deleted_at')->where('done', false)->orderBy('position')->get(['id', 'title']);

        return [
            'code' => $order->code,
            'status' => $order->status,
            'lock_version' => (int) $order->lock_version,
            'checks' => $checks,
            'pending_tasks' => $pending->map(fn (object $task): array => ['id' => $task->id, 'title' => $task->title])->values(),
            'ready' => collect($checks)->every(fn (array $check): bool => $check['ok']) && $order->status === 'en_ejecucion',
            'can_close' => $viewer->can('operations.close'),
        ];
    }

    public function costSummary(User $viewer, string $reference): ?array
    {
        $order = $this->order($reference);

        if ($order === null) {
            return null;
        }

        $seesMargin = collect(self::MARGIN_PERMISSIONS)->contains(fn (string $permission): bool => $viewer->can($permission));
        $services = DB::table('booking_reservation_services as s')->leftJoin('catalog_providers as p', 'p.id', '=', 's.provider_id')
            ->where('s.reservation_id', $order->reservation_id)->where('s.status', '<>', 'cancelado')->orderBy('s.service_date')->orderBy('s.code')
            ->get(['s.code', 's.name', 's.service_date', 's.status', 's.cost_amount', 's.price_amount', 's.currency', 'p.ref as provider_ref', 'p.name as provider_name']);
        $sale = fn (object $service): float => (float) (string) NetSales::of($service->price_amount, $service->currency);

        return [
            'code' => $order->code,
            'sees_margin' => $seesMargin,
            'services' => $services->map(fn (object $service): array => [
                'code' => $service->code,
                'name' => $service->name,
                'date' => $service->service_date,
                'status' => $service->status,
                'provider' => $service->provider_name ? ['ref' => $service->provider_ref, 'name' => $service->provider_name] : null,
                'cost' => (string) round((float) $service->cost_amount, 2),
                'currency' => $service->currency,
                'missing_cost' => (float) $service->cost_amount <= 0,
                ...($seesMargin ? ['sale' => (string) round($sale($service), 2)] : []),
            ])->values(),
            'by_provider' => $services->groupBy(fn (object $service): string => ($service->provider_name ?? 'Sin proveedor').'|'.$service->currency)
                ->map(fn (Collection $group): array => ['provider' => $group->first()->provider_name, 'currency' => $group->first()->currency, 'services' => $group->count(), 'cost' => (string) round($group->sum(fn (object $service): float => (float) $service->cost_amount), 2)])
                ->sortByDesc('cost')->values(),
            'totals' => $services->groupBy('currency')->map(function (Collection $group, string $currency) use ($seesMargin, $sale): array {
                $cost = round($group->sum(fn (object $service): float => (float) $service->cost_amount), 2);
                $total = round($group->sum($sale), 2);

                return [
                    'currency' => $currency,
                    'cost' => (string) $cost,
                    ...($seesMargin ? ['sale' => (string) $total, 'margin' => (string) round($total - $cost, 2), 'margin_pct' => $total > 0 ? round(($total - $cost) / $total * 100, 1) : null] : []),
                ];
            })->values(),
        ];
    }

    public function candidates(): Collection
    {
        return DB::table('booking_reservations as r')
            ->join('crm_clients as c', 'c.id', '=', 'r.client_id')
            ->whereNull('r.deleted_at')
            ->whereIn('r.status', ['confirmada', 'en_operacion'])
            ->whereNotExists(fn ($query) => $query->from('ops_orders as o')->whereColumn('o.reservation_id', 'r.id')->whereNull('o.deleted_at'))
            ->orderBy('r.travel_from')
            ->get(['r.id', 'r.code', 'r.title', 'r.status', 'r.travel_from', 'r.travel_to', 'c.name as client_name'])
            ->map(function (object $row): array {
                $services = DB::table('booking_reservation_services')->where('reservation_id', $row->id)->where('status', '<>', 'cancelado')->get(['service_kind', 'requires_assignment']);

                return [
                    'code' => $row->code,
                    'title' => $row->title,
                    'status' => $row->status,
                    'travel_from' => $row->travel_from,
                    'travel_to' => $row->travel_to,
                    'client' => $row->client_name,
                    'services' => $services->count(),
                    'replicable' => $services->whereIn('service_kind', self::REPLICATED_KINDS)->where('requires_assignment', true)->count(),
                    'passengers' => DB::table('booking_passengers')->where('reservation_id', $row->id)->count(),
                ];
            })
            ->values();
    }

    public function find(User $viewer, string $code): ?array
    {
        $order = DB::table('ops_orders as o')
            ->join('booking_reservations as r', 'r.id', '=', 'o.reservation_id')
            ->join('crm_clients as c', 'c.id', '=', 'r.client_id')
            ->leftJoin('iam_users as u', 'u.id', '=', 'o.coordinator_id')
            ->whereNull('o.deleted_at')->where('o.code', $code)
            ->first(['o.*', 'r.code as reservation_code', 'r.status as reservation_status', 'r.title as reservation_title', 'r.notes as reservation_notes', 'c.name as client_name', 'u.name as coordinator_name', 'u.avatar_color as coordinator_color']);

        if ($order === null) {
            return null;
        }

        $names = $this->common->userNames();
        $checkins = DB::table('ops_assignment_checkins as k')->join('ops_assignments as a', 'a.id', '=', 'k.assignment_id')->where('a.order_id', $order->id)->whereNull('k.undone_at')->get(['k.assignment_id', 'k.passenger_id', 'k.checked_at', 'k.source']);
        $fieldTimes = DB::table('ops_assignments')->where('order_id', $order->id)->get(['id', 'reservation_service_id', 'confirmed_at', 'started_at', 'finished_at'])->keyBy('id');
        $evidenceTimes = DB::table('ops_evidences')->where('order_id', $order->id)->whereNull('removed_at')->whereNotNull('reservation_service_id')->groupBy('reservation_service_id')->selectRaw('reservation_service_id, min(captured_at) as at')->pluck('at', 'reservation_service_id');
        $assignments = $this->resources->assignments(['a.order_id' => $order->id])->map(fn (array $item): array => [
            ...$item,
            'checked_in' => $checkins->where('assignment_id', $item['id'])->pluck('passenger_id')->values(),
            'steps' => $this->fieldSteps($item['status'], $fieldTimes->get($item['id']), $checkins->where('assignment_id', $item['id'])->min('checked_at'), $evidenceTimes),
        ])->values();
        $assigned = $assignments->pluck('service_code')->all();
        $services = DB::table('booking_reservation_services as s')->leftJoin('catalog_providers as p', 'p.id', '=', 's.provider_id')->leftJoin('catalog_products as pr', 'pr.id', '=', 's.product_id')
            ->where('s.reservation_id', $order->reservation_id)->orderBy('s.service_date')->orderBy('s.service_time')
            ->get(['s.id', 's.code', 's.lock_version', 's.name', 's.service_date', 's.service_time', 's.service_kind', 's.status', 's.confirmation_code', 's.cost_amount', 's.price_amount', 's.currency', 's.reject_reason', 's.replaced_by_id', 'p.ref as provider_ref', 'p.name as provider_name', 'p.status as provider_status', 'pr.code as product_code']);
        $seesMargin = $viewer->can('finance.profitability');
        $incidents = DB::table('ops_incidents')->where('order_id', $order->id)->orderByDesc('created_at')->get(['code', 'title', 'type', 'severity', 'status', 'sla_due_at', 'created_at']);
        $evidences = DB::table('ops_evidences')->where('order_id', $order->id)->whereNull('removed_at')->count();
        $passengers = DB::table('booking_passengers')->where('reservation_id', $order->reservation_id)->orderBy('seq')->get(['id', 'full_name', 'pax_type', 'nationality', 'diet_notes', 'is_lead', 'relationship', 'doc_type', 'doc_number', 'age', 'birth_date', 'phone']);
        $canAssign = $viewer->can('operations.assign');

        return [
            'code' => $order->code,
            'lock_version' => (int) $order->lock_version,
            'title' => $order->title,
            'status' => $order->status,
            'date_from' => $order->date_from,
            'date_to' => $order->date_to,
            'created_at' => $order->created_at,
            'closed_at' => $order->closed_at,
            'cancelled_at' => $order->cancelled_at,
            'cancel_reason' => $order->cancel_reason,
            'today' => $this->common->today(),
            'reservation' => ['code' => $order->reservation_code, 'title' => $order->reservation_title, 'status' => $order->reservation_status, 'client' => $order->client_name, 'notes' => $order->reservation_notes],
            'coordinator' => ['id' => $order->coordinator_id, 'name' => $order->coordinator_name, 'color' => $order->coordinator_color],
            'tasks' => DB::table('ops_order_tasks')->where('order_id', $order->id)->whereNull('deleted_at')->orderBy('position')->get(['id', 'title', 'done', 'done_by', 'done_at'])
                ->map(fn (object $task): array => ['id' => $task->id, 'title' => $task->title, 'done' => (bool) $task->done, 'done_at' => $task->done_at, 'done_by' => $task->done_by ? ($names[$task->done_by] ?? null) : null])->values(),
            'assignments' => $assignments,
            'services' => $services->map(fn (object $service): array => [
                'id' => $service->id,
                'code' => $service->code,
                'lock_version' => (int) $service->lock_version,
                'name' => $service->name,
                'date' => $service->service_date,
                'time' => OpsCommon::time($service->service_time),
                'kind' => $service->service_kind,
                'status' => $service->status,
                'confirmation' => $service->confirmation_code,
                'cost' => $service->cost_amount,
                'currency' => $service->currency,
                'assigned' => in_array($service->code, $assigned, true),
                'reject_reason' => $service->reject_reason,
                'replaced' => $service->replaced_by_id !== null,
                'provider' => $service->provider_name ? ['ref' => $service->provider_ref, 'name' => $service->provider_name, 'active' => $service->provider_status === 'activo'] : null,
                'product' => $service->product_code,
                ...($seesMargin ? ['price' => $service->price_amount] : []),
            ])->values(),
            'web' => app(ReservationSections::class)->webSnapshot($order->reservation_id, ['price' => false]),
            'rooming' => DB::table('ops_rooming_lists as l')->leftJoin('catalog_providers as h', 'h.id', '=', 'l.hotel_provider_id')->where('l.reservation_id', $order->reservation_id)->whereNull('l.deleted_at')->orderBy('l.check_in')
                ->selectSub(DB::table('ops_rooming_rooms as rr')->whereColumn('rr.rooming_list_id', 'l.id')->selectRaw('count(*)'), 'rooms')
                ->selectSub(DB::table('ops_rooming_guests as rg')->whereColumn('rg.rooming_list_id', 'l.id')->selectRaw('count(*)'), 'guests')
                ->addSelect(['l.id', 'l.city', 'l.hotel_name', 'h.name as hotel', 'l.check_in', 'l.check_out', 'l.status', 'l.sent_at', 'l.hotel_confirmed_at'])->get(),
            'vouchers' => DB::table('ops_vouchers as v')->leftJoin('catalog_providers as p', 'p.id', '=', 'v.provider_id')->leftJoin('booking_reservation_services as vs', 'vs.id', '=', 'v.reservation_service_id')->where('v.reservation_id', $order->reservation_id)->orderBy('v.service_date')
                ->get(['v.code', 'v.service_label', 'v.service_date', 'v.pax', 'v.status', 'v.version', 'p.name as provider', 'vs.code as service_code']),
            'economics' => $seesMargin ? [
                'sale' => (string) round($services->where('status', '<>', 'cancelado')->sum(fn (object $service) => (float) (string) NetSales::of($service->price_amount, $service->currency)), 2),
                'cost' => (string) $services->where('status', '<>', 'cancelado')->sum(fn (object $service) => (float) $service->cost_amount),
                'currency' => $services->first()->currency ?? 'PEN',
            ] : null,
            'reject_reasons' => $viewer->can('reservations.modify') ? ProviderServiceResponse::REJECT_REASONS : [],
            'passengers' => $passengers->map(fn (object $passenger): array => [...(array) $passenger, 'checkins' => $checkins->where('passenger_id', $passenger->id)->count(), 'last_checkin_at' => $checkins->where('passenger_id', $passenger->id)->max('checked_at')])->values(),
            'lodging_pending' => $this->prefill->pending($order->reservation_id)->map(fn (array $leg): array => ['city' => $leg['city'], 'hotel' => $leg['hotel'], 'check_in' => $leg['check_in'], 'check_out' => $leg['check_out'], 'rooms' => count($leg['rooms'])])->values(),
            'no_shows' => app(NoShowDirectory::class)->forReservation((string) $order->reservation_id),
            'incidents' => $incidents,
            'evidences' => $evidences,
            'evidence_files' => $this->evidences->forOrder($order->id, $order->reservation_id),
            'evidence_rules' => ['max_bytes' => EvidenceStore::MAX_BYTES, 'mimes' => array_keys(EvidenceStore::MIME)],
            'checks' => $this->checks($order->id, $order->reservation_id),
            'transitions' => $canAssign ? OrderFlow::targets($order->status) : [],
            'can' => ['assign' => $canAssign, 'close' => $viewer->can('operations.close'), 'incidents' => $viewer->can('operations.incidents'), 'services' => $viewer->can('reservations.modify'), 'vouchers' => $viewer->can('operations.vouchers'), 'rooming' => $viewer->can('reservations.modify')],
            'coordinators' => $canAssign ? $this->common->coordinators() : [],
            'options' => $canAssign ? $this->resources->options() : null,
        ];
    }

    private function fieldSteps(string $status, ?object $times, mixed $checkinAt, Collection $evidenceTimes): array
    {
        $moments = [
            'confirmado' => $times?->confirmed_at,
            'inicio' => $times?->started_at,
            'checkin' => $checkinAt,
            'evidencia' => $times?->reservation_service_id !== null ? $evidenceTimes->get($times->reservation_service_id) : null,
            'fin' => $times?->finished_at,
        ];
        $active = ! in_array($status, ['pendiente', 'completada'], true);
        $steps = [];
        $currentTaken = false;

        foreach ($moments as $key => $at) {
            $done = $at !== null && $at !== '';
            $state = $done ? 'done' : ($active && ! $currentTaken ? 'current' : 'todo');
            $currentTaken = $currentTaken || $state === 'current';
            $steps[] = ['key' => $key, 'state' => $state, 'at' => $done ? CarbonImmutable::parse((string) $at)->utc()->format('Y-m-d\TH:i:s\Z') : null];
        }

        return $steps;
    }

    public function checks(string $orderId, string $reservationId): array
    {
        $services = DB::table('booking_reservation_services')->where('reservation_id', $reservationId)->where('status', '<>', 'cancelado')->where('service_kind', '<>', 'libre')->get(['status', 'cost_amount']);
        $incidents = DB::table('ops_incidents')->where('order_id', $orderId)->get(['id', 'status', 'severity']);
        $withEvidence = DB::table('ops_evidences')->whereIn('incident_id', $incidents->pluck('id'))->whereNull('removed_at')->pluck('incident_id')->unique();
        $orderEvidence = DB::table('ops_evidences')->where('order_id', $orderId)->whereNull('removed_at')->count();
        $serious = $incidents->whereIn('severity', ['alta', 'critica'])->reject(fn (object $incident) => $withEvidence->contains($incident->id));

        return [
            ['id' => 'services', 'label' => 'Servicios completados', 'ok' => $services->every(fn (object $service) => $service->status === 'completado'), 'detail' => $services->where('status', 'completado')->count().' de '.$services->count()],
            ['id' => 'incidents', 'label' => 'Incidencias gestionadas', 'ok' => $incidents->whereIn('status', self::OPEN_INCIDENT)->isEmpty(), 'detail' => $incidents->whereIn('status', self::OPEN_INCIDENT)->count().' abiertas'],
            ['id' => 'evidence', 'label' => 'Evidencias registradas', 'ok' => $orderEvidence > 0 && $serious->isEmpty(), 'detail' => $serious->isNotEmpty() ? $serious->count().' incidencias graves sin evidencia' : $orderEvidence.' evidencias'],
            ['id' => 'costs', 'label' => 'Costos de proveedor cargados', 'ok' => $services->every(fn (object $service) => (float) $service->cost_amount > 0), 'detail' => $services->filter(fn (object $service) => (float) $service->cost_amount <= 0)->count().' sin costo'],
        ];
    }
}
