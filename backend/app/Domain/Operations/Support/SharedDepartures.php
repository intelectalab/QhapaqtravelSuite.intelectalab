<?php

declare(strict_types=1);

namespace App\Domain\Operations\Support;

use App\Domain\Finance\Support\Consolidation;
use App\Domain\Iam\Models\User;
use App\Domain\Operations\Actions\AssignmentWorkflow;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Sequences\SequenceService;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SharedDepartures
{
    public const STATUSES = ['abierta' => 'Abierta', 'cerrada' => 'Cerrada', 'en_curso' => 'En curso', 'completada' => 'Completada', 'cancelada' => 'Cancelada'];

    public const LIVE = ['abierta', 'cerrada'];

    public const MOVABLE = ['pendiente', 'asignada', 'confirmada'];

    public const MODALITY = 'Compartido';

    public function __construct(
        private readonly SequenceService $sequences,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public function attach(string $assignmentId, ?User $actor = null): ?string
    {
        if (! app(OperationsSettings::class)->enabled('shared_auto_join')) {
            return null;
        }

        return DB::transaction(function () use ($assignmentId, $actor): ?string {
            $row = $this->candidate($assignmentId);

            if ($row === null) {
                return null;
            }

            $language = app(OperationsSettings::class)->enabled('shared_split_language') ? $this->languageOf((string) $row->reservation_id) : null;
            $this->lock((string) $row->product_id, (string) $row->service_kind, (string) $row->service_date, $row->service_time, $language);
            $pax = (int) $row->pax;
            $departure = $this->open((string) $row->product_id, (string) $row->service_kind, (string) $row->service_date, $row->service_time, $language)
                ->first(fn (object $item): bool => $item->capacity === null || (int) $item->seats_taken + $pax <= (int) $item->capacity);
            $departure ??= $this->create($row, $language, $actor);
            $this->join($assignmentId, (string) $departure->id, $actor);
            $this->audit->log('Salida compartida', (string) $departure->code, 'enganchar', null, "{$row->reservation_code} · {$row->service_label}", actor: $actor);

            return (string) $departure->code;
        });
    }

    public function syncReservation(string $reservationId, ?User $actor = null): array
    {
        $assignments = DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->join('booking_reservation_services as s', 's.id', '=', 'a.reservation_service_id')
            ->where('o.reservation_id', $reservationId)->whereNull('o.deleted_at')
            ->get(['a.id', 'a.status', 'a.shared_departure_id', 'a.service_date', 'a.service_time', 'o.status as order_status', 's.status as service_status']);
        $joined = [];

        foreach ($assignments as $assignment) {
            $cancelled = $assignment->status === 'cancelada' || $assignment->order_status === 'cancelada' || in_array($assignment->service_status, ['cancelado', 'rechazado'], true);

            if ($assignment->shared_departure_id !== null && ($cancelled || $this->moved($assignment))) {
                $this->leave((string) $assignment->id, $actor, manual: false);
            }

            if (! $cancelled && ($code = $this->attach((string) $assignment->id, $actor)) !== null) {
                $joined[] = $code;
            }
        }

        return $joined;
    }

    public function join(string $assignmentId, string $departureId, ?User $actor = null): void
    {
        $departure = DB::table('ops_shared_departures')->where('id', $departureId)->first(['id', 'guide_id', 'driver_id', 'vehicle_id']);
        $assignment = DB::table('ops_assignments')->where('id', $assignmentId)->first(['id', 'order_id', 'status', 'guide_id', 'driver_id', 'vehicle_id', 'shared_departure_id']);

        if ($departure === null || $assignment === null) {
            return;
        }

        $resources = ['guide_id' => $departure->guide_id, 'driver_id' => $departure->driver_id, 'vehicle_id' => $departure->vehicle_id];
        $same = $resources === ['guide_id' => $assignment->guide_id, 'driver_id' => $assignment->driver_id, 'vehicle_id' => $assignment->vehicle_id];
        $status = array_filter($resources) === [] ? 'pendiente' : ($same && $assignment->status === 'confirmada' ? 'confirmada' : 'asignada');
        DB::table('ops_assignments')->where('id', $assignmentId)->update([
            ...$resources,
            'shared_departure_id' => $departureId,
            'shared_detached_at' => null,
            'status' => $status,
            ...($status === 'confirmada' ? [] : ['confirmed_at' => null, 'confirmed_via' => null]),
            'lock_version' => DB::raw('lock_version + 1'),
            'updated_by' => $actor?->getKey(),
            'updated_at' => now(),
        ]);
        $this->recompute($departureId);

        if ($assignment->shared_departure_id !== null && (string) $assignment->shared_departure_id !== $departureId) {
            $this->recompute((string) $assignment->shared_departure_id);
        }

        app(AssignmentWorkflow::class)->recompute((string) $assignment->order_id);
    }

    public function leave(string $assignmentId, ?User $actor, bool $manual): ?string
    {
        $assignment = DB::table('ops_assignments')->where('id', $assignmentId)->first(['id', 'order_id', 'status', 'shared_departure_id']);

        if ($assignment === null || $assignment->shared_departure_id === null) {
            return null;
        }

        $movable = in_array($assignment->status, self::MOVABLE, true);
        DB::table('ops_assignments')->where('id', $assignmentId)->update([
            'shared_departure_id' => null,
            'shared_detached_at' => $manual ? now() : null,
            ...($movable ? ['guide_id' => null, 'driver_id' => null, 'vehicle_id' => null, 'status' => 'pendiente', 'confirmed_at' => null, 'confirmed_via' => null, 'warnings_ack' => null] : []),
            'lock_version' => DB::raw('lock_version + 1'),
            'updated_by' => $actor?->getKey(),
            'updated_at' => now(),
        ]);
        $this->recompute((string) $assignment->shared_departure_id);
        app(AssignmentWorkflow::class)->recompute((string) $assignment->order_id);

        return (string) $assignment->shared_departure_id;
    }

    public function recompute(string $departureId): void
    {
        $departure = DB::table('ops_shared_departures')->where('id', $departureId)->first(['id', 'status']);

        if ($departure === null) {
            return;
        }

        $members = $this->members($departureId)->reject(fn (object $member): bool => $member->status === 'cancelada');
        $next = match (true) {
            $members->isEmpty() => 'cancelada',
            $members->every(fn (object $member): bool => $member->status === 'completada') => 'completada',
            $members->contains(fn (object $member): bool => in_array($member->status, ['en_curso', 'completada'], true)) => 'en_curso',
            in_array($departure->status, self::LIVE, true) => $departure->status,
            default => 'abierta',
        };

        DB::table('ops_shared_departures')->where('id', $departureId)->update([
            'seats_taken' => (int) $members->sum('pax'),
            'status' => $next,
            'updated_at' => now(),
        ]);
    }

    public function members(string $departureId): Collection
    {
        return DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->join('booking_reservation_services as s', 's.id', '=', 'a.reservation_service_id')
            ->where('a.shared_departure_id', $departureId)->whereNull('o.deleted_at')
            ->orderBy('a.created_at')
            ->get(['a.id', 'a.status', 'a.order_id', 'a.reservation_service_id', 'a.service_label', 'o.reservation_id', 'o.code as order_code', 'o.status as order_status', $this->paxColumn()])
            ->map(fn (object $member): object => (object) [...(array) $member, 'status' => $member->order_status === 'cancelada' ? 'cancelada' : $member->status, 'pax' => (int) $member->pax]);
    }

    public function paxOf(string $assignmentId): int
    {
        return (int) DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->join('booking_reservation_services as s', 's.id', '=', 'a.reservation_service_id')
            ->where('a.id', $assignmentId)->value($this->paxColumn());
    }

    public function languageOf(string $reservationId): string
    {
        $spoken = DB::table('booking_passengers')->where('reservation_id', $reservationId)->pluck('nationality')
            ->map(fn (?string $nationality): ?string => AssignmentWorkflow::NATIONALITY_LANGUAGE[$nationality ?? ''] ?? null)->filter()->countBy()->sortDesc();

        if ($spoken->isNotEmpty()) {
            return (string) $spoken->keys()->first();
        }

        $locale = DB::table('booking_reservations as r')->join('crm_clients as c', 'c.id', '=', 'r.client_id')->where('r.id', $reservationId)->value('c.preferred_locale');

        return $locale === null ? 'ES' : strtoupper((string) $locale);
    }

    public function lockKey(string $productId, string $kind, string $date, ?string $time, ?string $language): string
    {
        return implode(':', [$this->context->idOrFail(), 'ops_shared_departures', $productId, $kind, $date, $time === null ? '-' : substr($time, 0, 5), $language ?? '*']);
    }

    public function create(object $row, ?string $language, ?User $actor): object
    {
        $id = (string) Str::uuid7();
        $code = $this->sequences->next('shared_departure', year: (int) substr((string) $row->service_date, 0, 4));
        DB::table('ops_shared_departures')->insert([
            'id' => $id,
            'code' => $code,
            'product_id' => $row->product_id,
            'service_kind' => $row->service_kind,
            'label' => mb_substr((string) $row->service_label, 0, 200),
            'service_date' => $row->service_date,
            'service_time' => $row->service_time,
            'language' => $language,
            'min_pax' => max(1, (int) ($row->minimum_passengers ?? 1)),
            'meeting_point' => $row->meeting_point ?? null,
            'created_by' => $actor?->getKey(),
            'updated_by' => $actor?->getKey(),
        ]);
        $this->audit->log('Salida compartida', $code, 'crear', null, "{$row->service_label} · {$row->service_date}", actor: $actor);

        return DB::table('ops_shared_departures')->where('id', $id)->first();
    }

    public function costShares(array $reservationIds): Collection
    {
        if ($reservationIds === []) {
            return collect();
        }

        $departures = DB::table('ops_shared_departures as d')->join('ops_assignments as a', 'a.shared_departure_id', '=', 'd.id')->join('ops_orders as o', 'o.id', '=', 'a.order_id')
            ->whereIn('o.reservation_id', $reservationIds)->where('d.shared_cost', '>', 0)->where('d.status', '<>', 'cancelada')
            ->distinct()->pluck('d.id');

        if ($departures->isEmpty()) {
            return collect();
        }

        $money = app(Consolidation::class);
        $shares = [];

        foreach (DB::table('ops_shared_departures')->whereIn('id', $departures->all())->get(['id', 'shared_cost', 'cost_currency']) as $departure) {
            $members = $this->members((string) $departure->id)->reject(fn (object $member): bool => $member->status === 'cancelada');
            $total = max(1, (int) $members->sum('pax'));
            $cost = $money->pen((string) $departure->shared_cost, (string) $departure->cost_currency, $money->fxFor((string) $departure->cost_currency));

            foreach ($members as $member) {
                $shares[(string) $member->reservation_id] = ($shares[(string) $member->reservation_id] ?? 0.0) + $cost * $member->pax / $total;
            }
        }

        return collect($shares)->map(fn (float $value): float => round($value, 2));
    }

    public function fieldProof(string $assignmentId): ?array
    {
        $departureId = DB::table('ops_assignments')->where('id', $assignmentId)->value('shared_departure_id');

        if ($departureId === null) {
            return null;
        }

        $members = DB::table('ops_assignments')->where('shared_departure_id', $departureId)->where('status', '<>', 'cancelada');

        return [
            'checkins' => DB::table('ops_assignment_checkins')->whereIn('assignment_id', (clone $members)->select('id'))->whereNull('undone_at')->count(),
            'evidences' => DB::table('ops_evidences as e')->joinSub((clone $members)->select(['order_id', 'reservation_service_id']), 'm', fn ($join) => $join->on('m.order_id', '=', 'e.order_id')->on('m.reservation_service_id', '=', 'e.reservation_service_id'))
                ->whereNull('e.removed_at')->count(),
        ];
    }

    public function shareOf(object $departure, int $pax): float
    {
        $total = max(1, (int) $departure->seats_taken);

        return round((float) $departure->shared_cost * $pax / $total, 2);
    }

    private function candidate(string $assignmentId): ?object
    {
        if (! Str::isUuid($assignmentId)) {
            return null;
        }

        return DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->join('booking_reservations as r', 'r.id', '=', 'o.reservation_id')
            ->join('booking_reservation_services as s', 's.id', '=', 'a.reservation_service_id')->join('catalog_products as p', 'p.id', '=', 's.product_id')
            ->leftJoin('catalog_product_departures as cd', 'cd.id', '=', 's.departure_id')
            ->where('a.id', $assignmentId)->whereNull('a.shared_departure_id')->whereNull('a.shared_detached_at')->where('a.status', 'pendiente')
            ->whereNull('o.deleted_at')->whereNotIn('o.status', ['completada', 'cancelada'])
            ->where('p.modality', self::MODALITY)->whereIn('s.service_kind', AssignmentWorkflow::ASSIGNABLE_KINDS)->whereNotIn('s.status', ['cancelado', 'rechazado', 'en_curso', 'completado'])
            ->first(['a.id', 'a.service_date', 'a.service_time', 'a.service_label', 'o.reservation_id', 'r.code as reservation_code', 's.product_id', 's.service_kind', 'p.minimum_passengers', 'cd.meeting_point', $this->paxColumn()]);
    }

    private function open(string $productId, string $kind, string $date, ?string $time, ?string $language): Collection
    {
        return DB::table('ops_shared_departures')->where('status', 'abierta')->where('product_id', $productId)->where('service_kind', $kind)->where('service_date', $date)
            ->when($time === null, fn ($query) => $query->whereNull('service_time'), fn ($query) => $query->where('service_time', $time))
            ->when($language !== null, fn ($query) => $query->where('language', $language))
            ->orderBy('created_at')->orderBy('id')->lockForUpdate()->get();
    }

    private function lock(string $productId, string $kind, string $date, ?string $time, ?string $language): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', [$this->lockKey($productId, $kind, $date, $time, $language)]);
    }

    private function moved(object $assignment): bool
    {
        $departure = DB::table('ops_shared_departures')->where('id', $assignment->shared_departure_id)->first(['service_date', 'service_time']);

        return $departure !== null && ($departure->service_date !== $assignment->service_date || $departure->service_time !== $assignment->service_time);
    }

    private function paxColumn(): mixed
    {
        return DB::raw('coalesce(s.pax, (select count(*) from booking_passengers bp where bp.reservation_id = s.reservation_id))::int as pax');
    }
}
