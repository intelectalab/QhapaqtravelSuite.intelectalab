<?php

declare(strict_types=1);

namespace App\Domain\Operations\Actions;

use App\Domain\Iam\Models\User;
use App\Domain\Operations\Support\GuideSpecialties;
use App\Domain\Operations\Support\OpsCommon;
use App\Domain\Operations\Support\OpsNotices;
use App\Domain\Operations\Support\ResourceDirectory;
use App\Domain\Operations\Support\SharedDepartures;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SharedDepartureWorkflow
{
    public const EDITABLE = ['meeting_point' => 'Punto de encuentro', 'notes' => 'Notas', 'min_pax' => 'Mínimo de pasajeros', 'language' => 'Idioma', 'shared_cost' => 'Costo compartido', 'cost_currency' => 'Moneda del costo', 'status' => 'Estado'];

    public function __construct(
        private readonly SharedDepartures $departures,
        private readonly AssignmentWorkflow $assignments,
        private readonly AuditLogger $audit,
        private readonly OpsNotices $notices,
    ) {}

    public function preview(string $code, array $data): array
    {
        $departure = $this->departure($code);
        $members = $this->movable($departure);
        $resources = $this->resourcesOf($data);
        $result = array_filter($resources) === [] || $members->isEmpty() ? ['blocks' => [], 'warnings' => []] : $this->validate($departure, $members, $resources);

        return [
            ...$result,
            'ready' => array_filter($resources) !== [] && $members->isNotEmpty() && $result['blocks'] === [],
            'offers' => $this->offers($departure, $resources),
            'candidates' => app(GuideSpecialties::class)->candidates($this->languages($departure, $members), $this->specialties($departure)),
            'context' => [
                'passengers' => (int) $departure->seats_taken,
                'reservations' => $this->departures->members((string) $departure->id)->where('status', '<>', 'cancelada')->count(),
                'languages' => array_map(fn (string $language) => ResourceDirectory::LANGUAGES[$language] ?? $language, $this->languages($departure, $members)),
                'specialties' => app(GuideSpecialties::class)->names($this->specialties($departure)),
                'recipients' => $this->recipients($resources)->count(),
            ],
        ];
    }

    public function assign(string $code, array $data, User $actor): array
    {
        return DB::transaction(function () use ($code, $data, $actor): array {
            $departure = $this->departure($code, lock: true);
            $this->ensureLive($departure);
            $members = $this->movable($departure);
            $resources = $this->resourcesOf($data);

            if (array_filter($resources) === []) {
                throw ApiException::unprocessable('OPS-BR-20', 'Elige al menos un guía, conductor o vehículo.');
            }

            if ($members->isEmpty()) {
                throw ApiException::conflict('OPS-BR-29', 'La salida no tiene servicios por asignar: ya empezaron, terminaron o se cancelaron.');
            }

            ['blocks' => $blocks, 'warnings' => $warnings] = $this->validate($departure, $members, $resources);

            if ($blocks !== []) {
                throw ApiException::conflict('OPS-BR-21', $blocks[0], ['blocks' => $blocks, 'warnings' => $warnings]);
            }

            if ($warnings !== [] && empty($data['ack_warnings'])) {
                throw ApiException::unprocessable('OPS-BR-28', 'Revisa las advertencias y confirma que las asumes: '.implode(' ', $warnings), ['warnings' => $warnings, 'offers' => $this->offers($departure, $resources)]);
            }

            $capacity = $resources['vehicle_id'] === null ? null : (int) DB::table('ops_vehicles')->where('id', $resources['vehicle_id'])->value('capacity');
            $previous = $this->recipients($this->resourcesOf((array) $departure));
            $ack = $warnings === [] ? null : json_encode(['items' => $warnings, 'user' => $actor->getKey(), 'at' => now()->toIso8601String()], JSON_UNESCAPED_UNICODE);
            DB::table('ops_shared_departures')->where('id', $departure->id)->update([...$resources, 'capacity' => $capacity, 'warnings_ack' => $ack, 'lock_version' => DB::raw('lock_version + 1'), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->propagate($members, $resources, $ack, $actor);
            $this->audit->log('Salida compartida', $code, 'asignar', $this->describe($this->resourcesOf((array) $departure)), $this->describe($resources).($warnings === [] ? '' : ' · '.count($warnings).' advertencias'), actor: $actor);
            $current = $this->recipients($resources);
            $channels = array_values(array_intersect(OpsNotices::CHANNELS, (array) ($data['notify'] ?? [])));
            $notified = $channels === [] || $current->isEmpty() ? 0 : $this->notices->toUsers($current, 'asignacion.creada', "Salida compartida asignada: {$departure->label}", $this->summary($departure), 'ops_shared_departure', (string) $departure->id);
            $removed = $previous->diff($current);

            if ($removed->isNotEmpty()) {
                $this->notices->toUsers($removed, 'asignacion.reasignada', "Tu salida pasó a otro operador: {$departure->label}", "{$departure->label} del ".$this->date($departure)." ({$code}) ya no está a tu cargo.", 'ops_shared_departure', (string) $departure->id);
            }

            return ['warnings' => $warnings, 'notified' => $notified, 'channels' => $channels, 'delivery' => $channels === [] ? null : 'portal', 'departure' => $code, 'assignments' => $members->count()];
        });
    }

    public function release(string $code, User $actor): void
    {
        DB::transaction(function () use ($code, $actor): void {
            $departure = $this->departure($code, lock: true);
            $this->ensureLive($departure);

            if (array_filter($this->resourcesOf((array) $departure)) === []) {
                throw ApiException::conflict('OPS-BR-05', 'La salida no tiene recursos que liberar.');
            }

            $previous = $this->recipients($this->resourcesOf((array) $departure));
            DB::table('ops_shared_departures')->where('id', $departure->id)->update(['guide_id' => null, 'driver_id' => null, 'vehicle_id' => null, 'capacity' => null, 'warnings_ack' => null, 'lock_version' => DB::raw('lock_version + 1'), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->propagate($this->movable($departure), ['guide_id' => null, 'driver_id' => null, 'vehicle_id' => null], null, $actor);
            $this->audit->log('Salida compartida', $code, 'liberar', $this->describe($this->resourcesOf((array) $departure)), 'sin recursos', actor: $actor);

            if ($previous->isNotEmpty()) {
                $this->notices->toUsers($previous, 'asignacion.liberada', "Se liberó tu salida: {$departure->label}", "{$departure->label} del ".$this->date($departure)." ({$code}) ya no está a tu cargo.", 'ops_shared_departure', (string) $departure->id);
            }
        });
    }

    public function confirm(string $code, User $actor): int
    {
        return DB::transaction(function () use ($code, $actor): int {
            $departure = $this->departure($code, lock: true);
            $this->ensureLive($departure);
            $members = $this->movable($departure)->where('status', 'asignada');

            if ($members->isEmpty()) {
                throw ApiException::conflict('OPS-BR-05', 'Solo se confirma una salida con recursos asignados y servicios por confirmar.');
            }

            DB::table('ops_assignments')->whereIn('id', $members->pluck('id')->all())->update(['status' => 'confirmada', 'confirmed_at' => now(), 'confirmed_via' => 'web', 'lock_version' => DB::raw('lock_version + 1'), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);

            foreach ($members->pluck('order_id')->unique() as $orderId) {
                $this->assignments->recompute((string) $orderId);
            }

            $this->audit->log('Salida compartida', $code, 'confirmar_recurso', 'asignada', 'confirmada · '.$members->count().' servicios', actor: $actor);

            return $members->count();
        });
    }

    public function update(string $code, array $data, User $actor): void
    {
        DB::transaction(function () use ($code, $data, $actor): void {
            $departure = $this->departure($code, lock: true);

            if (in_array($departure->status, ['completada', 'cancelada'], true)) {
                throw ApiException::conflict('OPS-BR-05', 'La salida ya terminó o se canceló: no se edita.');
            }

            if (isset($data['status']) && ! in_array($departure->status, SharedDepartures::LIVE, true) && $data['status'] !== $departure->status) {
                throw ApiException::conflict('OPS-BR-05', 'La salida ya empezó: no se abre ni se cierra.');
            }

            $changes = collect(self::EDITABLE)->keys()->filter(fn (string $field): bool => array_key_exists($field, $data))
                ->mapWithKeys(fn (string $field): array => [$field => $data[$field]])
                ->reject(fn (mixed $value, string $field): bool => (string) $value === (string) ($departure->{$field} ?? ''))
                ->all();

            if ($changes === []) {
                return;
            }

            DB::table('ops_shared_departures')->where('id', $departure->id)->update([...$changes, 'lock_version' => DB::raw('lock_version + 1'), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);

            foreach ($changes as $field => $value) {
                $this->audit->log('Salida compartida', $code, $field === 'status' ? ($value === 'cerrada' ? 'cerrar' : 'reabrir') : 'editar', self::EDITABLE[$field].': '.($departure->{$field} ?? '—'), self::EDITABLE[$field].': '.($value ?? '—'), actor: $actor);
            }
        });
    }

    public function split(string $code, array $assignmentIds, User $actor): string
    {
        return DB::transaction(function () use ($code, $assignmentIds, $actor): string {
            $departure = $this->departure($code, lock: true);
            $this->ensureLive($departure);
            $members = $this->movable($departure);
            $chosen = $members->whereIn('id', array_map('strval', $assignmentIds));

            if ($chosen->isEmpty() || $chosen->count() !== count(array_unique($assignmentIds))) {
                throw ApiException::unprocessable('VALIDATION_ERROR', 'Elige reservas de esta salida que todavía no empiezan.');
            }

            if ($chosen->count() === $this->departures->members((string) $departure->id)->where('status', '<>', 'cancelada')->count()) {
                throw ApiException::unprocessable('OPS-BR-30', 'Deja al menos una reserva en la salida original.');
            }

            $row = (object) [...(array) $departure, 'service_label' => $departure->label, 'minimum_passengers' => $departure->min_pax];
            $new = $this->departures->create($row, $departure->language, $actor);
            DB::table('ops_shared_departures')->where('id', $new->id)->update(['notes' => $departure->notes, 'cost_currency' => $departure->cost_currency]);

            foreach ($chosen as $member) {
                $this->departures->join((string) $member->id, (string) $new->id, $actor);
            }

            $this->audit->log('Salida compartida', $code, 'dividir', (string) $departure->seats_taken.' pasajeros', "{$new->code} · ".$chosen->count().' reservas', actor: $actor);

            return (string) $new->code;
        });
    }

    public function move(string $assignmentId, ?string $target, bool $ack, User $actor): array
    {
        return DB::transaction(function () use ($assignmentId, $target, $ack, $actor): array {
            $assignment = $this->assignment($assignmentId);

            if (! in_array($assignment->status, SharedDepartures::MOVABLE, true)) {
                throw ApiException::conflict('OPS-BR-29', 'El servicio ya empezó o terminó: no cambia de salida.');
            }

            if ($target === null) {
                if ($assignment->shared_departure_id === null) {
                    throw ApiException::conflict('OPS-BR-05', 'El servicio ya se opera como privado.');
                }

                $from = $this->departures->leave($assignmentId, $actor, manual: true);
                $code = (string) DB::table('ops_shared_departures')->where('id', $from)->value('code');
                $this->audit->log('Salida compartida', $code, 'desenganchar', "{$assignment->reservation_code} · {$assignment->service_label}", 'privado', actor: $actor);

                return ['departure' => null, 'warnings' => []];
            }

            $departure = $this->departure($target, lock: true);
            $this->ensureLive($departure);

            if ((string) $departure->id === (string) $assignment->shared_departure_id) {
                throw ApiException::conflict('OPS-BR-05', 'El servicio ya está en esa salida.');
            }

            if ((string) $departure->product_id !== (string) $assignment->product_id || (string) $departure->service_date !== (string) $assignment->service_date || $departure->service_kind !== $assignment->service_kind) {
                throw ApiException::unprocessable('OPS-BR-30', 'Solo se mueve a una salida del mismo producto, tipo y fecha.');
            }

            $warnings = [];
            $pax = $this->departures->paxOf($assignmentId);

            if ($departure->capacity !== null && (int) $departure->seats_taken + $pax > (int) $departure->capacity) {
                $warnings[] = "Aforo: {$departure->code} tiene {$departure->capacity} plazas y con esta reserva lleva ".((int) $departure->seats_taken + $pax).' pasajeros. Divide la salida o cambia a un vehículo mayor.';
            }

            if (OpsCommon::time($departure->service_time) !== OpsCommon::time($assignment->service_time)) {
                $warnings[] = 'La salida es a las '.(OpsCommon::time($departure->service_time) ?? 'hora por definir').' y el servicio de la reserva a las '.(OpsCommon::time($assignment->service_time) ?? 'hora por definir').': avisa al cliente del cambio.';
            }

            if ($departure->language !== null && $departure->language !== $this->departures->languageOf((string) $assignment->reservation_id)) {
                $warnings[] = 'La salida se opera en '.(ResourceDirectory::LANGUAGES[$departure->language] ?? $departure->language).' y la reserva habla otro idioma.';
            }

            if ($warnings !== [] && ! $ack) {
                throw ApiException::unprocessable('OPS-BR-28', 'Revisa las advertencias y confirma que las asumes: '.implode(' ', $warnings), ['warnings' => $warnings]);
            }

            $this->departures->join($assignmentId, (string) $departure->id, $actor);
            $this->audit->log('Salida compartida', (string) $departure->code, 'mover', $assignment->departure_code ?? 'privado', "{$assignment->reservation_code} · {$assignment->service_label}".($warnings === [] ? '' : ' · '.count($warnings).' advertencias'), actor: $actor);

            return ['departure' => (string) $departure->code, 'warnings' => $warnings];
        });
    }

    private function validate(object $departure, Collection $members, array $resources): array
    {
        $first = $members->first();
        $assignment = DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->where('a.id', $first->id)->first(['a.*', 'o.code as order_code', 'o.reservation_id']);

        return $this->assignments->validate($assignment, $resources, [
            'ids' => $this->departures->members((string) $departure->id)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all(),
            'pax' => (int) $departure->seats_taken,
            'languages' => $this->languages($departure, $members),
            'specialties' => $this->specialties($departure),
        ]);
    }

    private function specialties(object $departure): array
    {
        return app(GuideSpecialties::class)->requiredFor(DB::table('ops_assignments')->where('shared_departure_id', $departure->id)->pluck('reservation_service_id')->map(fn (mixed $id): string => (string) $id)->all());
    }

    private function languages(object $departure, Collection $members): array
    {
        if ($departure->language !== null) {
            return [(string) $departure->language];
        }

        return $members->pluck('reservation_id')->unique()->flatMap(fn (mixed $id): array => $this->assignments->requiredLanguages((string) $id))->unique()->values()->all();
    }

    private function offers(object $departure, array $resources): array
    {
        $pax = (int) $departure->seats_taken;
        $chosen = $resources['vehicle_id'] === null ? null : DB::table('ops_vehicles')->where('id', $resources['vehicle_id'])->value('capacity');
        $short = $chosen !== null ? (int) $chosen < $pax : ($departure->capacity !== null && (int) $departure->capacity < $pax);

        if (! $short) {
            return ['split' => false, 'vehicles' => []];
        }

        return [
            'split' => $this->departures->members((string) $departure->id)->where('status', '<>', 'cancelada')->count() > 1,
            'vehicles' => DB::table('ops_vehicles')->whereNull('deleted_at')->where('status', '<>', 'mantenimiento')->where('capacity', '>=', $pax)->where('soat_expires_on', '>=', $departure->service_date)
                ->orderBy('capacity')->orderBy('plate')->limit(3)->get(['id', 'plate', 'vehicle_type', 'capacity'])
                ->map(fn (object $vehicle): array => ['value' => $vehicle->id, 'label' => "{$vehicle->plate} · {$vehicle->vehicle_type}", 'capacity' => (int) $vehicle->capacity])->values()->all(),
        ];
    }

    private function propagate(Collection $members, array $resources, ?string $ack, User $actor): void
    {
        $assigned = array_filter($resources) !== [];
        DB::table('ops_assignments')->whereIn('id', $members->pluck('id')->all())->update([
            ...$resources,
            'status' => $assigned ? 'asignada' : 'pendiente',
            'confirmed_at' => null,
            'confirmed_via' => null,
            'warnings_ack' => $ack,
            'lock_version' => DB::raw('lock_version + 1'),
            'updated_by' => $actor->getKey(),
            'updated_at' => now(),
        ]);

        foreach ($members->pluck('order_id')->unique() as $orderId) {
            $this->assignments->recompute((string) $orderId);
        }
    }

    private function movable(object $departure): Collection
    {
        return $this->departures->members((string) $departure->id)->filter(fn (object $member): bool => in_array($member->status, SharedDepartures::MOVABLE, true))->values();
    }

    private function recipients(array $resources): Collection
    {
        if (! $resources['guide_id'] && ! $resources['driver_id']) {
            return collect();
        }

        return DB::table('iam_users')->whereNull('deleted_at')->where('status', 'activo')
            ->where(fn ($query) => $query->when($resources['guide_id'], fn ($inner) => $inner->orWhere('guide_id', $resources['guide_id']))->when($resources['driver_id'], fn ($inner) => $inner->orWhere('driver_id', $resources['driver_id'])))
            ->pluck('id');
    }

    private function resourcesOf(array $data): array
    {
        return ['guide_id' => $data['guide_id'] ?? null, 'driver_id' => $data['driver_id'] ?? null, 'vehicle_id' => $data['vehicle_id'] ?? null];
    }

    private function describe(array $resources): string
    {
        $names = array_filter([
            $resources['guide_id'] ? DB::table('ops_guides')->where('id', $resources['guide_id'])->value('full_name') : null,
            $resources['driver_id'] ? DB::table('ops_drivers')->where('id', $resources['driver_id'])->value('full_name') : null,
            $resources['vehicle_id'] ? DB::table('ops_vehicles')->where('id', $resources['vehicle_id'])->value('plate') : null,
        ]);

        return $names === [] ? 'sin recursos' : implode(' · ', $names);
    }

    private function summary(object $departure): string
    {
        $time = OpsCommon::time($departure->service_time);
        $reservations = $this->departures->members((string) $departure->id)->where('status', '<>', 'cancelada')->count();

        return "Tienes una salida compartida: {$departure->label} el ".$this->date($departure).($time ? " a las {$time}" : '')." ({$departure->code}), {$reservations} reservas y {$departure->seats_taken} pasajeros.";
    }

    private function date(object $departure): string
    {
        return CarbonImmutable::parse($departure->service_date)->format('d/m/Y');
    }

    private function ensureLive(object $departure): void
    {
        if (! in_array($departure->status, SharedDepartures::LIVE, true)) {
            throw ApiException::conflict('OPS-BR-29', match ($departure->status) {
                'cancelada' => 'La salida está cancelada: ya no tiene reservas.',
                'completada' => 'La salida ya terminó.',
                default => 'La salida ya empezó: sus recursos y reservas no cambian.',
            });
        }
    }

    private function departure(string $code, bool $lock = false): object
    {
        return DB::table('ops_shared_departures')->where('code', $code)->when($lock, fn ($query) => $query->lockForUpdate())->first()
            ?? throw ApiException::notFound('La salida compartida no existe.');
    }

    private function assignment(string $id): object
    {
        if (! Str::isUuid($id)) {
            throw ApiException::notFound('La asignación no existe.');
        }

        $assignment = DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->join('booking_reservations as r', 'r.id', '=', 'o.reservation_id')
            ->join('booking_reservation_services as s', 's.id', '=', 'a.reservation_service_id')->leftJoin('ops_shared_departures as d', 'd.id', '=', 'a.shared_departure_id')
            ->whereNull('o.deleted_at')->where('a.id', $id)
            ->first(['a.id', 'a.status', 'a.service_label', 'a.service_date', 'a.service_time', 'a.shared_departure_id', 'o.status as order_status', 'o.reservation_id', 'r.code as reservation_code', 's.product_id', 's.service_kind', 'd.code as departure_code'])
            ?? throw ApiException::notFound('La asignación no existe.');

        if (in_array($assignment->order_status, ['completada', 'cancelada'], true)) {
            throw ApiException::conflict('OPS-BR-05', 'La orden ya está cerrada.');
        }

        return $assignment;
    }
}
