<?php

declare(strict_types=1);

namespace App\Domain\Booking\Actions;

use App\Domain\Booking\Enums\ReservationStatus as S;
use App\Domain\Booking\Models\Reservation;
use App\Domain\Booking\StateMachines\ReservationStateMachine;
use App\Domain\Booking\Support\ReservationConfirmation;
use App\Domain\Booking\Support\ReservationNotices;
use App\Domain\Booking\Support\ReservationReceivables;
use App\Domain\Catalog\Listeners\ConsumeAllotmentOnServiceChange;
use App\Domain\Crm\Support\Advisors;
use App\Domain\Crm\Support\Portfolio;
use App\Domain\Finance\Actions\SyncServicePayables;
use App\Domain\Iam\Models\User;
use App\Domain\Operations\Actions\OrderWorkflow;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Outbox\OutboxWriter;
use App\Domain\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ReservationLifecycle
{
    public const CONFIRMABLE = [S::Borrador->value, S::PendienteDisponibilidad->value, S::PendienteProveedor->value, S::Reprogramada->value];

    public const STARTABLE = [S::Confirmada->value, S::Reprogramada->value, S::PendientePago->value, S::PendienteProveedor->value];

    public const ORDERABLE = [S::Confirmada->value, S::PendientePago->value, S::PendienteProveedor->value, S::Reprogramada->value, S::EnOperacion->value];

    public function __construct(
        private readonly ReservationStateMachine $states,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
        private readonly Advisors $advisors,
        private readonly ReservationReceivables $receivables,
        private readonly SyncServicePayables $payables,
        private readonly OutboxWriter $outbox,
    ) {}

    public function load(string $code, User $actor): Reservation
    {
        $reservation = Reservation::query()->where('code', $code)->lock('for no key update')->first()
            ?? throw Portfolio::missing($actor, 'booking_reservations', $code, 'La reserva no existe.', 'Esta reserva');
        Gate::forUser($actor)->authorize('view', $reservation);

        return $reservation;
    }

    public function open(string $code, User $actor): Reservation
    {
        $reservation = $this->load($code, $actor);

        if (S::from((string) $reservation->status)->isClosed()) {
            throw ApiException::conflict('RESERVATION_CLOSED', 'La reserva ya está '.($reservation->status === S::Cancelada->value ? 'cancelada' : 'completada').' y no admite cambios.');
        }

        return $reservation;
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->context->timezone())->startOfDay();
    }

    public function confirm(string $code, User $actor): Reservation
    {
        return DB::transaction(function () use ($code, $actor): Reservation {
            $reservation = $this->open($code, $actor);
            $from = (string) $reservation->status;

            if (! in_array($from, self::CONFIRMABLE, true)) {
                throw ApiException::conflict('RES-BR-07', 'Solo se confirma una reserva en borrador, pendiente de disponibilidad o de proveedor, o reprogramada.');
            }

            if (! DB::table('booking_passengers')->where('reservation_id', $reservation->id)->exists()) {
                throw ApiException::conflict('RES-BR-07', 'La reserva necesita al menos un pasajero para confirmarse.');
            }

            $services = DB::table('booking_reservation_services')->where('reservation_id', $reservation->id)->where('is_required', true)
                ->where('status', '<>', 'cancelado')->orderBy('service_date')->get(['id', 'code', 'name', 'status', 'replaced_by_id', 'departure_id', 'pax']);
            $blocked = $services->first(fn (object $service): bool => $service->status === 'rechazado' && $service->replaced_by_id === null);

            if ($blocked !== null) {
                throw ApiException::conflict('RES-BR-07', "El proveedor rechazó «{$blocked->name}» y no tiene alternativa. Registra una alternativa antes de confirmar.");
            }

            $this->holdSeats($reservation, $services, $actor);

            if ($from === S::PendienteProveedor->value && $services->contains(fn (object $service): bool => in_array($service->status, ['pendiente', 'solicitado'], true))) {
                $this->audit->log('Reserva', $reservation->code, 'verificar_disponibilidad', $from, 'servicios por confirmar', actor: $actor);

                return $reservation;
            }

            $this->states->transition($reservation, S::Confirmada);
            $reservation->forceFill(['updated_by' => $actor->getKey()])->save();

            if (! $this->receivables->exist((string) $reservation->id)) {
                $this->receivables->create($reservation, $actor);
            }

            $this->payables->handle((string) $reservation->id, $actor);
            app(ConsumeAllotmentOnServiceChange::class)->syncReservation((string) $reservation->id);
            $this->audit->log('Reserva', $reservation->code, 'confirmar', $from, S::Confirmada->value, actor: $actor);
            app(ReservationConfirmation::class)->announce((string) $reservation->id, (string) $reservation->code, $reservation->quote_id, (string) $actor->getKey(), once: $from !== S::Reprogramada->value);

            return $reservation;
        });
    }

    public function confirmPreview(string $code, User $actor): array
    {
        $reservation = Reservation::query()->where('code', $code)->first()
            ?? throw Portfolio::missing($actor, 'booking_reservations', $code, 'La reserva no existe.', 'Esta reserva');
        Gate::forUser($actor)->authorize('view', $reservation);
        $held = DB::table('booking_inventory_holds')->where('reservation_id', $reservation->id)->whereIn('status', ['hold', 'confirmada'])->pluck('departure_id')->all();
        $services = DB::table('booking_reservation_services as s')->leftJoin('catalog_product_departures as d', 'd.id', '=', 's.departure_id')->leftJoin('catalog_providers as p', 'p.id', '=', 's.provider_id')
            ->where('s.reservation_id', $reservation->id)->where('s.is_required', true)->where('s.status', '<>', 'cancelado')->orderBy('s.service_date')->orderBy('s.code')
            ->get(['s.code', 's.name', 's.service_date', 's.status', 's.replaced_by_id', 's.departure_id', 's.product_id', 's.pax', 's.confirmation_code', 'd.ref as departure_ref', 'd.capacity', 'd.sold', 'p.name as provider_name']);
        $items = $services->map(fn (object $service): array => $this->availabilityOf($service, $held))->values();
        $passengers = DB::table('booking_passengers')->where('reservation_id', $reservation->id)->count();
        $blocked = $items->contains(fn (array $item): bool => ! $item['ok']) || $passengers === 0;
        $status = (string) $reservation->status;

        return [
            'code' => $reservation->code,
            'status' => $status,
            'confirmable' => in_array($status, self::CONFIRMABLE, true),
            'services' => $items,
            'passengers' => ['ok' => $passengers > 0, 'count' => $passengers],
            'blocked' => $blocked,
            'reschedule' => $blocked && $items->contains(fn (array $item): bool => ! $item['ok'] && $item['kind'] === 'cupo'),
            'waiting' => $items->contains(fn (array $item): bool => $item['ok'] && in_array($item['status'], ['pendiente', 'solicitado'], true)),
        ];
    }

    private function availabilityOf(object $service, array $held): array
    {
        $base = ['code' => $service->code, 'name' => $service->name, 'date' => $service->service_date, 'status' => $service->status, 'provider' => $service->provider_name, 'alternatives' => []];

        if ($service->status === 'rechazado' && $service->replaced_by_id === null) {
            return [...$base, 'ok' => false, 'kind' => 'rechazo', 'message' => 'El proveedor lo rechazó y no tiene alternativa.'];
        }

        if ($service->status === 'rechazado') {
            return [...$base, 'ok' => true, 'kind' => 'reemplazado', 'message' => 'Rechazado y reemplazado por una alternativa.'];
        }

        if ($service->departure_id !== null && ! in_array($service->departure_id, $held, true)) {
            $free = max(0, (int) $service->capacity - (int) $service->sold);

            if ($free < (int) $service->pax) {
                return [...$base, 'ok' => false, 'kind' => 'cupo', 'message' => "La salida {$service->departure_ref} tiene {$free} cupos y se necesitan {$service->pax}.", 'alternatives' => $this->otherDepartures((string) $service->product_id, (string) $service->departure_id, (int) $service->pax)];
            }

            return [...$base, 'ok' => true, 'kind' => 'cupo', 'message' => "Salida {$service->departure_ref}: quedan {$free} cupos; se retienen {$service->pax}."];
        }

        return [...$base, 'ok' => true, 'kind' => 'proveedor', 'message' => match ($service->status) {
            'confirmado', 'en_curso', 'completado' => 'Confirmado por el proveedor'.($service->confirmation_code ? " ({$service->confirmation_code})." : '.'),
            'solicitado' => 'Solicitado al proveedor: la reserva queda pendiente de su respuesta.',
            default => 'Pendiente de solicitar al proveedor.',
        }];
    }

    private function otherDepartures(string $productId, string $departureId, int $pax): array
    {
        return DB::table('catalog_product_departures')->where('product_id', $productId)->where('id', '<>', $departureId)
            ->where('departure_date', '>=', $this->today()->toDateString())->whereNotIn('status', ['cerrada', 'cancelada'])
            ->whereRaw('capacity - sold >= ?', [$pax])->orderBy('departure_date')->limit(3)
            ->get(['ref', 'departure_date', 'capacity', 'sold'])
            ->map(fn (object $row): array => ['ref' => $row->ref, 'date' => $row->departure_date, 'free' => (int) $row->capacity - (int) $row->sold])->all();
    }

    public function startOperation(string $code, User $actor): Reservation
    {
        return DB::transaction(function () use ($code, $actor): Reservation {
            $reservation = $this->open($code, $actor);
            $from = (string) $reservation->status;

            if (! in_array($from, self::STARTABLE, true)) {
                throw ApiException::conflict('RES-BR-08', 'Solo se inicia la operación de una reserva confirmada, reprogramada o pendiente de pago o de proveedor.');
            }

            $limit = $this->today()->addDay();
            if ($reservation->travel_from !== null && $reservation->travel_from->greaterThan($limit)) {
                throw ApiException::conflict('RES-BR-08', 'La operación se inicia desde el día anterior al viaje. Este viaje empieza el '.$reservation->travel_from->format('d/m/Y').'.');
            }

            $this->states->transition($reservation, S::EnOperacion);
            $reservation->forceFill(['updated_by' => $actor->getKey()])->save();
            $this->audit->log('Reserva', $reservation->code, 'iniciar_operacion', $from, S::EnOperacion->value, actor: $actor);

            return $reservation;
        });
    }

    public function complete(string $code, User $actor): Reservation
    {
        return DB::transaction(function () use ($code, $actor): Reservation {
            $reservation = $this->open($code, $actor);
            $from = $this->states->transition($reservation, S::Completada);
            $reservation->forceFill(['updated_by' => $actor->getKey()])->save();
            $this->audit->log('Reserva', $reservation->code, 'completar', $from, S::Completada->value, actor: $actor);

            return $reservation;
        });
    }

    public function reassign(string $code, string $ownerId, ?string $note, User $actor): Reservation
    {
        return DB::transaction(function () use ($code, $ownerId, $note, $actor): Reservation {
            $reservation = $this->open($code, $actor);

            if (! $this->advisors->has($ownerId)) {
                throw ApiException::unprocessable('VALIDATION_ERROR', 'Elige un asesor activo.', ['owner_id' => ['Elige un asesor activo.']]);
            }

            $before = (string) $reservation->owner_id;
            if ($before === $ownerId) {
                throw ApiException::conflict('RES-BR-51', 'La reserva ya está a cargo de esa persona.');
            }

            $reservation->forceFill(['owner_id' => $ownerId, 'updated_by' => $actor->getKey()])->save();
            $this->audit->log('Reserva', $reservation->code, 'reasignar', $before, $ownerId.($note ? " · {$note}" : ''), actor: $actor);
            app(ReservationNotices::class)->reassigned((string) $reservation->id, $ownerId, (string) $actor->getKey());

            return $reservation;
        });
    }

    public function generateReceivables(string $code, User $actor): array
    {
        return DB::transaction(function () use ($code, $actor): array {
            $reservation = $this->load($code, $actor);

            if ($reservation->status === S::Cancelada->value) {
                throw ApiException::conflict('RES-BR-41', 'Una reserva cancelada no genera cuotas.');
            }

            if ($this->receivables->exist((string) $reservation->id)) {
                throw ApiException::conflict('RES-BR-41', 'La reserva ya tiene cuotas. Ajusta las existentes desde Finanzas.');
            }

            return $this->receivables->create($reservation, $actor);
        });
    }

    public function operationOrderPreview(string $code, User $actor, OrderWorkflow $orders): array
    {
        $reservation = Reservation::query()->where('code', $code)->first()
            ?? throw Portfolio::missing($actor, 'booking_reservations', $code, 'La reserva no existe.', 'Esta reserva');
        Gate::forUser($actor)->authorize('view', $reservation);

        return ['code' => $reservation->code, ...$orders->preview((string) $reservation->id, (string) $reservation->status)];
    }

    public function operationOrder(string $code, ?string $coordinatorId, User $actor, OrderWorkflow $orders): string
    {
        return DB::transaction(function () use ($code, $coordinatorId, $actor, $orders): string {
            $reservation = $this->load($code, $actor);

            if (! in_array((string) $reservation->status, self::ORDERABLE, true)) {
                throw ApiException::conflict('RES-BR-42', 'Solo una reserva confirmada, pendiente de pago o de proveedor, reprogramada o en operación genera orden operativa.');
            }

            return $orders->create($reservation->code, $coordinatorId ?: (string) $actor->getKey(), $actor);
        });
    }

    private function holdSeats(Reservation $reservation, Collection $services, User $actor): void
    {
        $held = DB::table('booking_inventory_holds')->where('reservation_id', $reservation->id)->whereIn('status', ['hold', 'confirmada'])->pluck('departure_id')->all();
        $missing = $services->filter(fn (object $service): bool => $service->departure_id !== null && ! in_array($service->departure_id, $held, true) && $service->status !== 'rechazado')
            ->groupBy('departure_id');

        if ($missing->isEmpty()) {
            return;
        }

        $departures = DB::table('catalog_product_departures')->whereIn('id', $missing->keys()->all())->orderBy('id')->lock('for no key update')->get(['id', 'ref', 'capacity', 'sold'])->keyBy('id');

        foreach ($missing as $departureId => $items) {
            $pax = (int) $items->max('pax');
            $departure = $departures->get($departureId);
            $free = $departure ? (int) $departure->capacity - (int) $departure->sold : 0;

            if ($departure === null || $free < $pax) {
                throw ApiException::conflict('RES-BR-07', 'La salida '.($departure->ref ?? '').' ya no tiene cupo para '.$pax.' pasajeros (quedan '.max(0, $free).').');
            }

            DB::table('booking_inventory_holds')->insert([
                'tenant_id' => $this->context->idOrFail(),
                'departure_id' => $departureId,
                'reservation_id' => $reservation->id,
                'booking_service_id' => $items->first()->id,
                'pax' => $pax,
                'status' => 'confirmada',
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);
            DB::table('catalog_product_departures')->where('id', $departureId)->update([
                'sold' => DB::raw("sold + {$pax}"),
                'status' => DB::raw("case when sold + {$pax} >= capacity then 'completa' else status end"),
                'updated_by' => $actor->getKey(),
            ]);
            $this->audit->log('Disponibilidad', (string) $departureId, 'retener', null, "{$pax} cupos · {$reservation->code}", actor: $actor);
        }
    }
}
