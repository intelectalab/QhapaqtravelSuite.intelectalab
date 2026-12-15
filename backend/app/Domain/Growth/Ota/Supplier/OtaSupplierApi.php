<?php

declare(strict_types=1);

namespace App\Domain\Growth\Ota\Supplier;

use App\Domain\Crm\Support\CodeSequence;
use App\Domain\Growth\Ota\OtaAvailability;
use App\Domain\Growth\Ota\OtaBookingConversion;
use App\Domain\Growth\Ota\OtaChannel;
use App\Domain\Growth\Ota\OtaRoutes;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Concurrency\InventoryLock;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class OtaSupplierApi
{
    public const HOLD_MINUTES = 60;

    public function __construct(
        private readonly OtaRoutes $routes,
        private readonly TenantDatabase $tenantDb,
        private readonly TenantContext $context,
        private readonly OtaAvailability $availability,
        private readonly OtaBookingConversion $conversion,
        private readonly InventoryLock $inventory,
        private readonly CodeSequence $codes,
        private readonly AuditLogger $audit,
    ) {}

    public function enter(string $ota, string $routeKey, ?string $secret): array
    {
        $route = $routeKey === '' ? null : $this->routes->resolve($ota, $routeKey);

        if ($route === null || ($route->secret_hash !== null && ($secret === null || ! hash_equals((string) $route->secret_hash, OtaRoutes::hash($secret))))) {
            throw OtaRefusal::of('AUTHORIZATION_FAILURE', 'Las credenciales no corresponden a ninguna conexión activa.');
        }

        $connection = $this->tenantDb->run((string) $route->tenant_id, function () use ($route, $ota): ?object {
            $connection = DB::table('channel_ota_connections')->where('code', $route->connection_code)->where('ota', $ota)->whereNotIn('status', ['borrador', 'desconectado'])->first(['id', 'code']);

            if ($connection !== null) {
                DB::table('channel_ota_connections')->where('id', $connection->id)->update(['last_inbound_at' => now()]);
            }

            return $connection;
        });

        if ($connection === null) {
            throw OtaRefusal::of('AUTHORIZATION_FAILURE', 'La conexión de la agencia está desconectada.');
        }

        return [(string) $route->tenant_id, (string) $route->connection_code];
    }

    public function products(string $tenantId, string $code): array
    {
        return $this->tenantDb->run($tenantId, fn (): array => DB::table('channel_ota_product_mappings as m')->join('catalog_products as p', 'p.id', '=', 'm.product_id')
            ->join('channel_ota_connections as c', 'c.id', '=', 'm.connection_id')->where('c.code', $code)->where('m.status', 'activo')->orderBy('p.name')
            ->get(['m.ota_product_ref', 'm.ota_option_ref', 'p.code', 'p.name', 'p.maximum_passengers'])
            ->map(fn (object $row): array => ['ref' => $row->ota_product_ref, 'option' => $row->ota_option_ref, 'code' => $row->code, 'name' => $row->name, 'max_pax' => $row->maximum_passengers === null ? null : (int) $row->maximum_passengers])
            ->all());
    }

    public function availability(string $tenantId, string $code, string $productRef, ?string $optionRef, string $from, string $to): array
    {
        return $this->tenantDb->run($tenantId, function () use ($code, $productRef, $optionRef, $from, $to): array {
            [$connection, $mapping] = $this->mapping($code, $productRef, $optionRef);

            return $this->availability->slots($connection, $mapping, $from, $to);
        });
    }

    public function reserve(string $tenantId, string $code, array $request, string $eventKey): array
    {
        return $this->remember($tenantId, $code, $eventKey, 'bloqueo', $request, function () use ($tenantId, $code, $request): array {
            $departure = $this->tenantDb->run($tenantId, fn (): ?string => $this->slotFor($code, $request, null)['departure_id']);

            return $this->locked($departure, fn (): array => $this->tenantDb->run($tenantId, function () use ($code, $request): array {
                $slot = $this->slotFor($code, $request, null);
                $this->ensureRoom($slot, (int) $request['pax']);

                if ($slot['departure_id'] === null) {
                    return ['reference' => 'LIBRE-'.str_replace('-', '', $slot['date']), 'expires_at' => now()->addMinutes(self::HOLD_MINUTES)->utc()->toIso8601String(), 'price' => $slot['price'], 'currency' => $slot['currency'], 'request' => $request];
                }

                $hold = $this->hold($code, $slot['departure_id'], (int) $request['pax'], (string) ($request['ota_ref'] ?? ''), (int) ($request['minutes'] ?? self::HOLD_MINUTES));

                return ['reference' => $hold['ref'], 'expires_at' => $hold['expires_at'], 'price' => $slot['price'], 'currency' => $slot['currency'], 'request' => $request];
            }));
        });
    }

    public function release(string $tenantId, string $code, string $holdRef, string $eventKey): array
    {
        return $this->remember($tenantId, $code, $eventKey, 'liberar', ['hold' => $holdRef], fn (): array => $this->tenantDb->run($tenantId, function () use ($code, $holdRef): array {
            $hold = DB::table('catalog_availability_holds')->where('ref', $holdRef)->where('reference_type', 'ota')->where('reference', 'like', "OTA {$code} %")->lock('for no key update')->first(['id', 'status']);

            if ($hold === null && ! str_starts_with($holdRef, 'LIBRE-')) {
                throw OtaRefusal::of('INVALID_RESERVATION', 'El bloqueo no existe.');
            }

            if ($hold !== null && $hold->status === 'hold') {
                DB::table('catalog_availability_holds')->where('id', $hold->id)->update(['status' => 'liberada', 'released_reason' => 'La OTA liberó el bloqueo.', 'updated_at' => now()]);
                $this->audit->log('Hold', $holdRef, 'liberar_ota', 'hold', 'liberada');
            }

            return ['released' => true];
        }));
    }

    public function book(string $tenantId, string $code, array $request, string $eventKey): array
    {
        return $this->remember($tenantId, $code, $eventKey, 'reserva', $request, function () use ($tenantId, $code, $request): array {
            $existing = $this->tenantDb->run($tenantId, fn (): ?object => $this->existing($code, (string) $request['ota_ref']));

            if ($existing !== null) {
                return $this->settle($tenantId, (string) $existing->id);
            }

            $departure = $this->tenantDb->run($tenantId, fn (): ?string => $this->slotFor($code, $request, $this->validHold($code, $request))['departure_id']);

            try {
                $bookingId = $this->locked($departure, fn (): string => $this->tenantDb->run($tenantId, fn (): string => $this->receive($code, $request)));
            } catch (UniqueConstraintViolationException) {
                $bookingId = (string) $this->tenantDb->run($tenantId, fn (): ?object => $this->existing($code, (string) $request['ota_ref']))?->id;
            }

            $this->conversion->automatic($bookingId);

            return $this->settle($tenantId, $bookingId);
        });
    }

    public function cancel(string $tenantId, string $code, string $otaRef, string $reason, string $eventKey): array
    {
        return $this->remember($tenantId, $code, $eventKey, 'cancelacion', ['ref' => $otaRef, 'reason' => $reason], function () use ($tenantId, $code, $otaRef, $reason): array {
            $bookingId = $this->tenantDb->run($tenantId, function () use ($code, $otaRef, $reason): string {
                $booking = $this->existing($code, $otaRef, true) ?? throw OtaRefusal::of('INVALID_BOOKING', 'La reserva no existe en el sistema del proveedor.');

                if ($booking->status === 'cancelada') {
                    throw OtaRefusal::of('BOOKING_ALREADY_CANCELED', 'La reserva ya estaba cancelada.');
                }

                if (! in_array($booking->status, ['recibida', 'confirmada'], true)) {
                    throw OtaRefusal::of('INVALID_BOOKING', 'La reserva fue rechazada y no se puede cancelar.');
                }

                if ($booking->travel_date !== null && (string) $booking->travel_date < CarbonImmutable::now($this->context->timezone())->toDateString()) {
                    throw OtaRefusal::of('BOOKING_IN_PAST', 'La fecha del servicio ya pasó.');
                }

                DB::table('channel_ota_bookings')->where('id', $booking->id)->update([
                    'status' => 'cancelada',
                    'processed_at' => now(),
                    'ota_cancel_status' => $booking->ota_cancel_status === null ? null : 'confirmada',
                    'updated_at' => now(),
                ]);

                if ($booking->hold_id !== null) {
                    DB::table('catalog_availability_holds')->where('id', $booking->hold_id)->where('status', 'hold')->update(['status' => 'liberada', 'released_reason' => 'La OTA canceló la reserva.', 'updated_at' => now()]);
                }

                $this->audit->log('Reserva OTA', "{$code}/{$booking->ota_booking_ref}", 'cancelar', $booking->status, mb_substr('cancelada · '.($reason !== '' ? $reason : 'sin motivo'), 0, 500));

                return (string) $booking->id;
            });

            $this->conversion->cancelled($bookingId);

            return ['cancelled' => true, ...$this->outcome($tenantId, $bookingId)];
        });
    }

    public function find(string $tenantId, string $code, string $otaRef): ?array
    {
        $booking = $this->tenantDb->run($tenantId, fn (): ?object => $this->existing($code, $otaRef, true));

        return $booking === null ? null : $this->outcome($tenantId, (string) $booking->id);
    }

    public function deactivate(string $tenantId, string $code, string $productRef, string $message): void
    {
        $this->tenantDb->run($tenantId, function () use ($code, $productRef, $message): void {
            $mapping = DB::table('channel_ota_product_mappings as m')->join('channel_ota_connections as c', 'c.id', '=', 'm.connection_id')
                ->where('c.code', $code)->where('m.ota_product_ref', $productRef)->first(['m.id', 'm.status']);

            if ($mapping !== null) {
                DB::table('channel_ota_product_mappings')->where('id', $mapping->id)->update(['status' => 'error', 'last_error' => mb_substr($message, 0, 500), 'updated_at' => now()]);
                $this->audit->log('Mapeo OTA', "{$code}:{$productRef}", 'desactivar_ota', (string) $mapping->status, 'error');
            }
        });
    }

    public function recall(string $tenantId, string $code, string $eventKey): ?array
    {
        return $this->tenantDb->run($tenantId, function () use ($code, $eventKey): ?array {
            $response = DB::table('channel_ota_events as e')->join('channel_ota_connections as c', 'c.id', '=', 'e.connection_id')
                ->where('c.code', $code)->where('e.event_key', $eventKey)->value('e.response');

            return $response === null ? null : (array) json_decode((string) $response, true);
        });
    }

    public static function reference(string $bookingId): string
    {
        return 'OTA-'.strtoupper(substr(str_replace('-', '', $bookingId), -10));
    }

    private function remember(string $tenantId, string $code, string $eventKey, string $kind, array $request, Closure $produce): array
    {
        $stored = $this->recall($tenantId, $code, $eventKey);

        if ($stored !== null) {
            if (isset($stored['refusal'])) {
                throw OtaRefusal::of((string) $stored['refusal'], (string) $stored['message']);
            }

            return $stored;
        }

        try {
            $response = $produce();
        } catch (OtaRefusal $refusal) {
            $this->store($tenantId, $code, $eventKey, $kind, $request, ['refusal' => $refusal->reason, 'message' => $refusal->getMessage()]);

            throw $refusal;
        }

        $this->store($tenantId, $code, $eventKey, $kind, $request, $response);

        return $response;
    }

    private function store(string $tenantId, string $code, string $eventKey, string $kind, array $request, array $response): void
    {
        $this->tenantDb->run($tenantId, function () use ($code, $eventKey, $kind, $request, $response): void {
            $connectionId = DB::table('channel_ota_connections')->where('code', $code)->value('id');
            DB::table('channel_ota_events')->insertOrIgnore([
                'tenant_id' => $this->context->idOrFail(),
                'connection_id' => $connectionId,
                'event_key' => mb_substr($eventKey, 0, 200),
                'kind' => $kind,
                'request' => json_encode($request, JSON_UNESCAPED_UNICODE),
                'response' => json_encode($response, JSON_UNESCAPED_UNICODE),
            ]);
        });
    }

    private function mapping(string $code, string $productRef, ?string $optionRef): array
    {
        $connection = DB::table('channel_ota_connections')->where('code', $code)->first() ?? throw OtaRefusal::of('AUTHORIZATION_FAILURE', 'La conexión no existe.');
        $mapping = DB::table('channel_ota_product_mappings')->where('connection_id', $connection->id)->where('ota_product_ref', $productRef)
            ->when($optionRef !== null && $optionRef !== '', fn ($query) => $query->where(fn ($scope) => $scope->whereNull('ota_option_ref')->orWhere('ota_option_ref', $optionRef)))
            ->whereIn('status', ['activo', 'pausado'])->orderByRaw('ota_option_ref is null')->first()
            ?? ($optionRef === null || $optionRef === '' ? DB::table('channel_ota_product_mappings')->where('connection_id', $connection->id)->where('ota_option_ref', $productRef)->whereIn('status', ['activo', 'pausado'])->first() : null);

        if ($mapping === null) {
            throw OtaRefusal::of('INVALID_PRODUCT', 'El producto no está publicado en este canal.');
        }

        return [$connection, $mapping];
    }

    private function slotFor(string $code, array $request, ?object $hold): array
    {
        [$connection, $mapping] = $this->mapping($code, (string) $request['product_ref'], $request['option_ref'] ?? null);

        if ($connection->status !== 'conectado' && $connection->status !== 'error') {
            throw OtaRefusal::of('NO_AVAILABILITY', 'La agencia pausó las ventas en este canal.');
        }

        $date = (string) $request['date'];

        if ($date < CarbonImmutable::now($this->context->timezone())->toDateString()) {
            throw OtaRefusal::of('BOOKING_IN_PAST', 'La fecha pedida ya pasó.');
        }

        $slot = $this->availability->slot($connection, $mapping, $date, $request['time'] ?? null, $hold?->id);

        if ($slot === null) {
            throw OtaRefusal::of('NO_AVAILABILITY', 'No hay salida para esa fecha y hora.');
        }

        return [...$slot, 'connection' => $connection, 'mapping' => $mapping];
    }

    private function ensureRoom(array $slot, int $pax): void
    {
        if ($pax < 1) {
            throw OtaRefusal::of('VALIDATION_FAILURE', 'La reserva no trae pasajeros.');
        }

        if ($slot['vacancies'] < $pax) {
            throw OtaRefusal::of('NO_AVAILABILITY', $slot['vacancies'] > 0 ? "Solo quedan {$slot['vacancies']} cupos." : 'Ya no hay cupos.');
        }
    }

    private function locked(?string $departureId, Closure $fn): mixed
    {
        return $departureId === null ? $fn() : $this->inventory->withLocks('departure', [$departureId], $fn);
    }

    private function hold(string $code, string $departureId, int $pax, string $otaRef, int $minutes): array
    {
        $ref = $this->codes->next('catalog_availability_holds', 'HLD-', 4, 'ref');
        $expires = now()->addMinutes(max(15, min(24 * 60, $minutes)));
        $id = (string) DB::table('catalog_availability_holds')->insertGetId([
            'ref' => $ref,
            'departure_id' => $departureId,
            'quantity' => $pax,
            'reference' => mb_substr("OTA {$code} ".($otaRef !== '' ? $otaRef : 'bloqueo'), 0, 60),
            'reference_type' => 'ota',
            'status' => 'hold',
            'expires_at' => $expires,
            'notes' => 'Bloqueo pedido por la OTA',
        ]);
        $this->audit->log('Hold', $ref, 'crear_ota', after: "{$pax} cupos · {$code} · ".($otaRef !== '' ? $otaRef : 'sin referencia'));

        return ['id' => $id, 'ref' => $ref, 'expires_at' => $expires->utc()->toIso8601String()];
    }

    private function validHold(string $code, array $request): ?object
    {
        $ref = trim((string) ($request['hold_ref'] ?? ''));

        if ($ref === '' || str_starts_with($ref, 'LIBRE-')) {
            return null;
        }

        return DB::table('catalog_availability_holds')->where('ref', $ref)->where('reference_type', 'ota')->where('reference', 'like', "OTA {$code} %")
            ->where('status', 'hold')->where('expires_at', '>', now())->where('quantity', '>=', (int) $request['pax'])->first(['id', 'ref', 'departure_id', 'quantity']);
    }

    private function receive(string $code, array $request): string
    {
        $hold = $this->validHold($code, $request);
        $slot = $this->slotFor($code, $request, $hold);
        $pax = (int) $request['pax'];

        if ($hold === null) {
            $this->ensureRoom($slot, $pax);
        }

        if ($hold !== null && $slot['departure_id'] !== null && (string) $hold->departure_id !== $slot['departure_id']) {
            throw OtaRefusal::of('INVALID_RESERVATION', 'El bloqueo corresponde a otra salida.');
        }

        $holdId = $hold?->id;

        if ($holdId === null && $slot['departure_id'] !== null) {
            $holdId = $this->hold($code, $slot['departure_id'], $pax, (string) $request['ota_ref'], 30)['id'];
        }

        $gross = isset($request['gross'])
            ? (string) Decimal::money((string) $request['gross'])
            : ($slot['price'] === null ? null : (string) Decimal::round2(BigDecimal::of((string) $slot['price'])->multipliedBy($pax)));
        $travelers = array_values(array_filter((array) ($request['travelers'] ?? []), 'is_array'));
        $lead = $travelers[0] ?? [];
        $currency = strtoupper((string) ($request['currency'] ?? '')) ?: $slot['currency'];

        $id = (string) DB::table('channel_ota_bookings')->insertGetId([
            'tenant_id' => $this->context->idOrFail(),
            'connection_id' => $slot['connection']->id,
            'ota_booking_ref' => mb_substr((string) $request['ota_ref'], 0, 120),
            'ota_alt_ref' => isset($request['alt_ref']) ? mb_substr((string) $request['alt_ref'], 0, 120) : null,
            'mapping_id' => $slot['mapping']->id,
            'hold_id' => $holdId,
            'source' => 'api',
            'payload' => json_encode(['event' => 'booking.created', 'booking' => [
                'ref' => (string) $request['ota_ref'],
                'product_ref' => (string) $request['product_ref'],
                'option_ref' => $request['option_ref'] ?? null,
                'travel_date' => $slot['date'],
                'start' => $slot['start'],
                'pax' => $pax,
                'gross_amount' => $gross,
                'currency' => $currency,
                'customer' => array_filter(['name' => $lead['name'] ?? null, 'email' => $lead['email'] ?? null, 'phone' => $lead['phone'] ?? null, 'country' => $lead['country'] ?? null]),
                'travelers' => $travelers,
                'comment' => $request['comment'] ?? null,
            ]], JSON_UNESCAPED_UNICODE),
            'gross_amount' => $gross,
            'currency' => $currency,
            'travel_date' => $slot['date'],
            'pax' => $pax,
            'status' => 'recibida',
        ]);
        $this->audit->log('Reserva OTA', "{$code}/{$request['ota_ref']}", 'recibir', after: "recibida · {$slot['date']} · {$pax} pax · API de proveedor");

        return $id;
    }

    private function settle(string $tenantId, string $bookingId): array
    {
        $outcome = $this->tenantDb->run($tenantId, function () use ($bookingId): array {
            $booking = DB::table('channel_ota_bookings')->where('id', $bookingId)->first(['id', 'status', 'hold_id', 'travel_date', 'error']);

            if ($booking->hold_id !== null) {
                match ($booking->status) {
                    'confirmada' => DB::table('catalog_availability_holds')->where('id', $booking->hold_id)->where('status', 'hold')->update(['status' => 'consumida', 'updated_at' => now()]),
                    'recibida' => DB::table('catalog_availability_holds')->where('id', $booking->hold_id)->where('status', 'hold')->update(['expires_at' => CarbonImmutable::parse((string) $booking->travel_date)->addDay(), 'notes' => 'Cupo de una reserva de OTA por convertir', 'updated_at' => now()]),
                    default => DB::table('catalog_availability_holds')->where('id', $booking->hold_id)->where('status', 'hold')->update(['status' => 'liberada', 'released_reason' => mb_substr('La reserva de la OTA no se confirmó: '.($booking->error ?? 'sin motivo'), 0, 500), 'updated_at' => now()]),
                };
            }

            return ['status' => (string) $booking->status, 'error' => $booking->error];
        });

        if (in_array($outcome['status'], ['rechazada', 'error'], true)) {
            throw OtaRefusal::of($outcome['status'] === 'rechazada' ? 'NO_AVAILABILITY' : 'INVALID_BOOKING', (string) ($outcome['error'] ?? 'La reserva no se pudo confirmar.'));
        }

        return $this->outcome($tenantId, $bookingId);
    }

    private function outcome(string $tenantId, string $bookingId): array
    {
        return $this->tenantDb->run($tenantId, function () use ($bookingId): array {
            $row = DB::table('channel_ota_bookings as b')->leftJoin('booking_reservations as r', 'r.id', '=', 'b.reservation_id')
                ->where('b.id', $bookingId)->first(['b.id', 'b.ota_booking_ref', 'b.ota_alt_ref', 'b.status', 'b.travel_date', 'b.pax', 'b.error', 'r.code as reservation']);

            return [
                'booking_id' => (string) $row->id,
                'reference' => self::reference((string) $row->id),
                'ota_ref' => $row->ota_booking_ref,
                'alt_ref' => $row->ota_alt_ref,
                'status' => $row->status,
                'status_label' => OtaChannel::BOOKING_STATUSES[$row->status] ?? $row->status,
                'travel_date' => $row->travel_date,
                'pax' => $row->pax === null ? null : (int) $row->pax,
                'reservation' => $row->reservation,
                'note' => $row->error,
            ];
        });
    }

    private function existing(string $code, string $otaRef, bool $lock = false): ?object
    {
        $query = DB::table('channel_ota_bookings as b')->join('channel_ota_connections as c', 'c.id', '=', 'b.connection_id')
            ->where('c.code', $code)->where(fn ($scope) => $scope->where('b.ota_booking_ref', $otaRef)->orWhere('b.ota_alt_ref', $otaRef));

        return ($lock ? $query->lock('for no key update of b') : $query)->first(['b.id', 'b.status', 'b.hold_id', 'b.travel_date', 'b.ota_booking_ref', 'b.ota_cancel_status']);
    }
}
