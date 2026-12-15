<?php

declare(strict_types=1);

namespace App\Domain\Growth\Ota;

use App\Domain\Crm\Support\Portfolio;
use App\Domain\Growth\Shared\GrowthRules;
use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Contracts\OtaConnector;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Http\CursorPage;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Sequences\SequenceService;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OtaChannel
{
    public const OTAS = ['viator' => 'Viator', 'getyourguide' => 'GetYourGuide', 'expedia' => 'Expedia', 'google_ttd' => 'Google Things to Do', 'civitatis' => 'Civitatis', 'otro' => 'Otra OTA'];

    public const STATUSES = ['borrador' => 'Por verificar', 'conectado' => 'Conectado', 'pausado' => 'Pausado', 'error' => 'Con error', 'desconectado' => 'Desconectado'];

    public const PRICE_MODES = ['markup' => 'Margen sobre la tarifa pública', 'fijo' => 'Precio fijo', 'neto' => 'Tarifa neta'];

    public const MAPPING_STATUSES = ['pendiente' => 'Pendiente', 'activo' => 'Activo', 'pausado' => 'Pausado', 'error' => 'Con error'];

    public const BOOKING_STATUSES = ['recibida' => 'Recibida', 'confirmada' => 'Confirmada', 'rechazada' => 'Rechazada', 'cancelada' => 'Cancelada', 'error' => 'Con error'];

    public const CANCEL_STATUSES = ['pendiente' => 'Cancelar en la OTA', 'hecha' => 'Cancelada en la OTA', 'confirmada' => 'La OTA confirmó la cancelación'];

    public const PERMISSION = 'channels.ota.manage';

    private const EDITABLE = ['name', 'account_ref', 'commission_pct', 'markup_pct', 'sync_availability', 'settlement_tolerance'];

    public function __construct(
        private readonly GrowthRules $rules,
        private readonly OtaConnector $connector,
        private readonly SequenceService $sequences,
        private readonly AuditLogger $audit,
        private readonly OtaBookingConversion $conversion,
        private readonly OtaAvailabilitySync $sync,
        private readonly OtaPlatformSettings $platform,
        private readonly OtaRoutes $routes,
        private readonly TenantContext $context,
    ) {}

    public static function inboundBase(): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1';
    }

    public function connections(?User $viewer = null): array
    {
        $mappings = DB::table('channel_ota_product_mappings')->groupBy('connection_id')->selectRaw("connection_id, count(*) as total, count(*) filter (where status = 'activo') as active")->get()->keyBy('connection_id');
        $bookings = DB::table('channel_ota_bookings')->groupBy('connection_id')->selectRaw("connection_id, count(*) as total, count(*) filter (where status in ('rechazada','error')) as failed")->get()->keyBy('connection_id');
        $clients = DB::table('crm_clients')->whereIn('id', DB::table('channel_ota_connections')->whereNotNull('client_id')->select('client_id'))->get(['id', 'code', 'name'])->keyBy('id');
        $rows = DB::table('channel_ota_connections')->orderBy('code')->get()->map(fn (object $row): array => [
            ...$this->present($row, $clients->get($row->client_id)),
            'mappings' => ['total' => (int) ($mappings->get($row->id)->total ?? 0), 'active' => (int) ($mappings->get($row->id)->active ?? 0)],
            'bookings' => ['total' => (int) ($bookings->get($row->id)->total ?? 0), 'failed' => (int) ($bookings->get($row->id)->failed ?? 0)],
        ])->values();

        return [
            'enabled' => $this->rules->enabled('R-OTA-CHANNEL'),
            'kpis' => [
                'connected' => $rows->where('status', 'conectado')->count(),
                'mapped' => (int) $rows->sum('mappings.active'),
                'bookings_30' => DB::table('channel_ota_bookings')->where('received_at', '>=', now()->subDays(30))->count(),
                'errors' => $rows->where('status', 'error')->count() + DB::table('channel_ota_bookings')->whereIn('status', ['rechazada', 'error'])->where('received_at', '>=', now()->subDays(30))->count(),
                'pending_cancellations' => DB::table('channel_ota_bookings')->where('ota_cancel_status', 'pendiente')->count(),
            ],
            'connections' => $rows->all(),
            'otas' => $this->availableOtas(),
            'clients' => $viewer === null ? [] : Portfolio::clients(DB::table('crm_clients')->whereNull('deleted_at'), $viewer)->orderBy('name')->limit(500)->get(['code', 'name'])
                ->map(fn (object $row): array => ['value' => $row->code, 'label' => $row->name, 'hint' => $row->code])->all(),
            'catalogs' => ['otas' => self::OTAS, 'statuses' => self::STATUSES, 'price_modes' => self::PRICE_MODES, 'mapping_statuses' => self::MAPPING_STATUSES, 'booking_statuses' => self::BOOKING_STATUSES, 'cancel_statuses' => self::CANCEL_STATUSES],
        ];
    }

    public function create(array $data, User $actor): array
    {
        $this->rules->ensure('R-OTA-CHANNEL', self::PERMISSION);
        $ota = (string) $data['ota'];
        $this->ensureReady($ota);
        $key = $this->secret($ota, $data['api_key'] ?? null);
        $token = OtaCatalog::issuesToken($ota) ? Str::random(40) : null;
        $check = $this->connector->verify($ota, (string) ($data['account_ref'] ?? ''), $token ?? $key ?? "plataforma-{$ota}");
        $clientId = $this->client($data['client_id'] ?? null);

        $result = DB::transaction(function () use ($data, $ota, $key, $token, $check, $clientId, $actor): array {
            $code = $this->sequences->next('ota_connection');
            $secret = $token ?? $key;
            DB::table('channel_ota_connections')->insert([
                'id' => (string) Str::uuid7(),
                'code' => $code,
                'ota' => $ota,
                'name' => $data['name'],
                'account_ref' => $data['account_ref'] ?? null,
                'credentials_encrypted' => $secret === null ? null : Crypt::encryptString($secret),
                'webhook_secret_encrypted' => Crypt::encryptString(Str::random(40)),
                'public_token' => strtolower(Str::random(12)),
                'client_id' => $clientId,
                'commission_pct' => (string) ($data['commission_pct'] ?? 0),
                'markup_pct' => (string) ($data['markup_pct'] ?? 0),
                'settlement_tolerance' => (string) ($data['settlement_tolerance'] ?? '0.50'),
                'sync_availability' => (bool) ($data['sync_availability'] ?? true),
                'status' => $check->ok ? 'conectado' : 'borrador',
                'last_error' => $check->ok ? null : $check->message,
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);
            $this->routes->sync($this->context->idOrFail(), $this->row($code), $secret);
            $this->audit->log('Conexión OTA', $code, 'crear', null, self::OTAS[$ota].' · '.($check->ok ? 'conectado' : 'credenciales rechazadas'));

            return $this->find($code);
        });

        return $token === null ? $result : [...$result, 'issued_token' => $token];
    }

    public function update(string $code, array $data, User $actor): array
    {
        $this->rules->ensure('R-OTA-CHANNEL', self::PERMISSION);
        $issued = null;

        $result = DB::transaction(function () use ($code, $data, $actor, &$issued): array {
            $connection = $this->row($code, true);

            if ($connection->status === 'desconectado') {
                throw ApiException::conflict('OTA-STATUS', 'Una conexión desconectada ya no se edita. Crea una nueva.');
            }

            $values = array_intersect_key($data, array_flip(self::EDITABLE));
            $status = $connection->status;
            $error = $connection->last_error;
            $secret = null;

            if (array_key_exists('client_id', $data)) {
                $values['client_id'] = $this->client($data['client_id']);
            }

            $key = isset($data['api_key']) && OtaCatalog::needsKey((string) $connection->ota) ? (string) $data['api_key'] : null;

            if ($key !== null || ($data['action'] ?? null) === 'regenerar_token') {
                if (($data['action'] ?? null) === 'regenerar_token' && ! OtaCatalog::issuesToken((string) $connection->ota)) {
                    throw ApiException::conflict('OTA-STATUS', 'Esta OTA no usa un token emitido por la agencia.');
                }

                $secret = $key ?? ($issued = Str::random(40));
                $check = $this->connector->verify((string) $connection->ota, (string) ($values['account_ref'] ?? $connection->account_ref ?? ''), $secret);
                $values['credentials_encrypted'] = Crypt::encryptString($secret);
                $status = $check->ok ? ($status === 'pausado' ? 'pausado' : 'conectado') : 'borrador';
                $error = $check->ok ? null : $check->message;
            }

            if (isset($data['action']) && $data['action'] !== 'regenerar_token') {
                $status = match ([$data['action'], $status]) {
                    ['pausar', 'conectado'] => 'pausado',
                    ['reanudar', 'pausado'] => 'conectado',
                    ['desconectar', $status] => 'desconectado',
                    default => throw ApiException::conflict('OTA-STATUS', match ($data['action']) {
                        'pausar' => 'Solo se pausa una conexión activa.',
                        default => 'Solo se reanuda una conexión pausada.',
                    }),
                };
            }

            DB::table('channel_ota_connections')->where('id', $connection->id)->update([...$values, 'status' => $status, 'last_error' => $error, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);

            if ($status === 'desconectado') {
                DB::table('channel_ota_product_mappings')->where('connection_id', $connection->id)->where('status', 'activo')->update(['status' => 'pausado', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            }

            $this->routes->sync($this->context->idOrFail(), $this->row($code), $secret);
            $changes = collect(array_diff_key($values, ['credentials_encrypted' => true]))->filter(fn ($value, string $field): bool => (string) $value !== (string) $connection->{$field})->keys()->all();
            $action = $data['action'] ?? ($key !== null ? 'cambiar_credenciales' : 'editar');
            $this->audit->log('Conexión OTA', $code, $action, (string) $connection->status, $status.($changes !== [] ? ' · '.implode(', ', $changes) : ''));

            return $this->find($code);
        });

        return $issued === null ? $result : [...$result, 'issued_token' => $issued];
    }

    public function sync(string $code, User $actor): array
    {
        $this->rules->ensure('R-OTA-CHANNEL', self::PERMISSION);
        $connection = $this->row($code);

        if (! in_array($connection->status, ['conectado', 'error'], true)) {
            throw ApiException::conflict('OTA-STATUS', 'Solo se sincroniza una conexión conectada o con error.');
        }

        $result = DB::transaction(fn (): array => $this->sync->push(null, $code, (string) $actor->getKey())[$code] ?? ['ok' => true, 'listings' => 0, 'message' => null]);

        return [...$this->find($code), 'synced' => $result['ok'], 'listings' => $result['listings'], 'message' => $result['ok'] ? 'Disponibilidad y precios publicados en la OTA.' : $result['message']];
    }

    public function mappings(string $code): array
    {
        $connection = $this->row($code);
        $mapped = DB::table('channel_ota_product_mappings as m')->join('catalog_products as p', 'p.id', '=', 'm.product_id')
            ->where('m.connection_id', $connection->id)->orderBy('p.name')
            ->get(['m.*', 'p.code as product_code', 'p.name as product_name']);

        return [
            'connection' => $this->present($connection),
            'mappings' => $mapped->map(fn (object $row): array => $this->mapping($row))->values()->all(),
            'products' => DB::table('catalog_products')->whereNull('deleted_at')->where('status', 'ACTIVE')->orderBy('name')->limit(500)->get(['code', 'name'])
                ->map(fn (object $row): array => ['value' => $row->code, 'label' => $row->name, 'mapped' => $mapped->contains('product_code', $row->code)])->all(),
        ];
    }

    public function map(string $code, string $product, array $data, User $actor): array
    {
        $this->rules->ensure('R-OTA-CHANNEL', self::PERMISSION);

        return DB::transaction(function () use ($code, $product, $data, $actor): array {
            $connection = $this->row($code);
            $target = DB::table('catalog_products')->whereNull('deleted_at')->where(Str::isUuid($product) ? 'id' : 'code', $product)->first(['id', 'code']) ?? throw ApiException::notFound('El producto no existe.');
            $productId = (string) $target->id;

            if (($data['price_mode'] ?? 'markup') === 'fijo' && empty($data['fixed_price'])) {
                throw ApiException::unprocessable('SC-10', 'El precio fijo necesita el monto que verá la OTA.', ['field' => 'fixed_price']);
            }

            if (! OtaCatalog::real((string) $connection->ota) && trim((string) ($data['ota_product_ref'] ?? '')) === '') {
                throw ApiException::unprocessable('VALIDATION_ERROR', 'Escribe el código del producto en la OTA.', ['ota_product_ref' => ['Escribe el código del producto en la OTA.']]);
            }

            $existing = DB::table('channel_ota_product_mappings')->where('connection_id', $connection->id)->where('product_id', $productId)->first();
            $values = [
                'ota_product_ref' => mb_substr(OtaCatalog::productRef((string) $connection->ota, (string) $connection->public_token, (string) $target->code, $data['ota_product_ref'] ?? null), 0, 120),
                'ota_option_ref' => $data['ota_option_ref'] ?? null,
                'price_mode' => $data['price_mode'] ?? 'markup',
                'fixed_price' => ($data['price_mode'] ?? 'markup') === 'fijo' ? (string) Decimal::money((string) $data['fixed_price']) : null,
                'allotment' => isset($data['allotment']) && $data['allotment'] !== '' ? (int) $data['allotment'] : null,
                'stop_sale' => (bool) ($data['stop_sale'] ?? ($existing->stop_sale ?? false)),
                'status' => $data['status'] ?? ($existing->status ?? 'pendiente'),
                'updated_by' => $actor->getKey(),
                'updated_at' => now(),
            ];

            if ($existing === null) {
                DB::table('channel_ota_product_mappings')->insert([...$values, 'id' => (string) Str::uuid7(), 'connection_id' => $connection->id, 'product_id' => $productId, 'created_by' => $actor->getKey()]);
            } else {
                DB::table('channel_ota_product_mappings')->where('id', $existing->id)->update($values);
            }

            $rules = ($values['stop_sale'] ? 'cierre de ventas' : 'abierto').($values['allotment'] === null ? '' : " · cupo {$values['allotment']}");
            $this->audit->log('Mapeo OTA', "{$code}:{$target->code}", $existing === null ? 'crear' : 'editar', $existing->status ?? null, "{$values['ota_product_ref']} · {$values['price_mode']} · {$values['status']} · {$rules}");

            $row = DB::table('channel_ota_product_mappings as m')->join('catalog_products as p', 'p.id', '=', 'm.product_id')->where('m.connection_id', $connection->id)->where('m.product_id', $productId)
                ->first(['m.*', 'p.code as product_code', 'p.name as product_name']);

            return $this->mapping($row);
        });
    }

    public function bookings(Request $request): array
    {
        $filters = CursorPage::filters($request);
        $query = DB::table('channel_ota_bookings as b')->join('channel_ota_connections as c', 'c.id', '=', 'b.connection_id')
            ->leftJoin('channel_ota_product_mappings as m', 'm.id', '=', 'b.mapping_id')
            ->leftJoin('catalog_products as p', 'p.id', '=', 'm.product_id')
            ->leftJoin('booking_reservations as r', 'r.id', '=', 'b.reservation_id')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('b.status', $status))
            ->when($filters['connection'] ?? null, fn ($query, $connection) => $query->where('c.code', $connection))
            ->when($filters['ota_cancel_status'] ?? null, fn ($query, $status) => $query->where('b.ota_cancel_status', $status))
            ->select(['b.*', 'c.code as connection_code', 'c.name as connection_name', 'c.ota', 'c.commission_pct', 'm.price_mode', 'm.fixed_price', 'p.code as product_code', 'p.name as product_name', 'r.code as reservation_code']);
        $counts = DB::table('channel_ota_bookings')->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->map(fn ($total): int => (int) $total)->all();

        return CursorPage::respond($request, $query, ['received_at' => 'b.received_at', 'travel_date' => 'b.travel_date'], '-received_at', function (object $row): array {
            $amounts = OtaBookingConversion::amounts($row, $row->price_mode === null ? null : $row, (string) $row->commission_pct);

            return [
                'id' => (string) $row->id,
                'ota_booking_ref' => $row->ota_booking_ref,
                'ota_alt_ref' => $row->ota_alt_ref,
                'connection' => ['code' => $row->connection_code, 'name' => $row->connection_name, 'ota' => $row->ota, 'ota_label' => self::OTAS[$row->ota] ?? $row->ota],
                'product' => $row->product_code === null ? null : ['code' => $row->product_code, 'name' => $row->product_name],
                'reservation' => $row->reservation_code,
                'travel_date' => $row->travel_date,
                'pax' => $row->pax === null ? null : (int) $row->pax,
                'gross_amount' => Decimal::toApi($row->gross_amount),
                'net_amount' => Decimal::toApi($row->net_amount),
                'sale_amount' => Decimal::toApi($amounts['gross']),
                'payout_amount' => Decimal::toApi($amounts['net']),
                'commission_amount' => Decimal::toApi($amounts['commission']),
                'commission_pct' => (string) $row->commission_pct,
                'currency' => $row->currency,
                'customer' => $row->status === 'recibida' ? $this->conversion->suggestion($row) : null,
                'convertible' => $row->status === 'recibida',
                'source' => $row->source,
                'status' => $row->status,
                'status_label' => self::BOOKING_STATUSES[$row->status] ?? $row->status,
                'ota_cancel_status' => $row->ota_cancel_status,
                'ota_cancel_label' => $row->ota_cancel_status === null ? null : self::CANCEL_STATUSES[$row->ota_cancel_status],
                'ota_cancel_note' => $row->ota_cancel_note,
                'error' => $row->error,
                'received_at' => $row->received_at,
            ];
        }, ['counts' => $counts, 'statuses' => self::BOOKING_STATUSES]);
    }

    public function cancelledInOta(string $bookingId, User $actor): array
    {
        $this->rules->ensure('R-OTA-CHANNEL', self::PERMISSION);

        return DB::transaction(function () use ($bookingId, $actor): array {
            $booking = (Str::isUuid($bookingId) ? DB::table('channel_ota_bookings as b')->join('channel_ota_connections as c', 'c.id', '=', 'b.connection_id')
                ->where('b.id', $bookingId)->lock('for no key update of b')->first(['b.id', 'b.ota_booking_ref', 'b.ota_cancel_status', 'b.status', 'c.code', 'c.ota']) : null)
                ?? throw ApiException::notFound('La reserva de la OTA no existe.');

            if ($booking->ota_cancel_status !== 'pendiente') {
                throw ApiException::conflict('OTA_CANCEL_STATUS', 'Esta reserva no tiene una cancelación pendiente en la OTA.');
            }

            DB::table('channel_ota_bookings')->where('id', $booking->id)->update(['status' => 'cancelada', 'ota_cancel_status' => 'hecha', 'ota_cancel_at' => now(), 'ota_cancel_by' => $actor->getKey(), 'processed_at' => now(), 'updated_at' => now()]);
            $this->audit->log('Reserva OTA', "{$booking->code}/{$booking->ota_booking_ref}", 'cancelar_en_ota', 'pendiente', 'hecha · '.(self::OTAS[$booking->ota] ?? $booking->ota), actor: $actor);

            return ['id' => (string) $booking->id, 'ota_cancel_status' => 'hecha', 'ota_cancel_label' => self::CANCEL_STATUSES['hecha'], 'status' => 'cancelada'];
        });
    }

    public function find(string $code): array
    {
        $row = $this->row($code);
        $client = $row->client_id === null ? null : DB::table('crm_clients')->where('id', $row->client_id)->first(['id', 'code', 'name']);

        return $this->present($row, $client);
    }

    private function availableOtas(): array
    {
        return collect(self::OTAS)->map(function (string $label, string $ota): array {
            $definition = OtaCatalog::protocol($ota);

            return [
                'value' => $ota,
                'label' => $label,
                'real' => $definition !== null,
                'ready' => $this->platform->ready($ota),
                'state_label' => $this->platform->ready($ota) ? 'Disponible' : 'Sin configurar',
                'protocol' => $definition['protocol'] ?? null,
                'needs_key' => OtaCatalog::needsKey($ota),
                'needs_account' => OtaCatalog::needsAccount($ota),
                'issues_token' => OtaCatalog::issuesToken($ota),
                'account_label' => $definition['account_label'] ?? 'Cuenta de proveedor',
                'key_label' => $definition['key_label'] ?? 'Clave de la API',
                'activation' => $definition['activation'] ?? null,
            ];
        })->values()->all();
    }

    private function ensureReady(string $ota): void
    {
        if (! $this->platform->ready($ota)) {
            throw ApiException::conflict('OTA-NOT-CONFIGURED', 'La plataforma todavía no activa la conexión con '.(self::OTAS[$ota] ?? $ota).'. Aparecerá disponible cuando esté certificada.', ['ota' => $ota]);
        }
    }

    private function secret(string $ota, mixed $key): ?string
    {
        $key = trim((string) $key);

        if (OtaCatalog::needsKey($ota) && $key === '') {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'Escribe la clave que te dio la OTA.', ['api_key' => ['Escribe la clave que te dio la OTA (8 a 500 caracteres).']]);
        }

        return OtaCatalog::needsKey($ota) ? $key : null;
    }

    private function client(mixed $code): ?string
    {
        $code = trim((string) $code);

        if ($code === '') {
            return null;
        }

        return DB::table('crm_clients')->whereNull('deleted_at')->where(Str::isUuid($code) ? 'id' : 'code', $code)->value('id')
            ?? throw ApiException::unprocessable('VALIDATION_ERROR', 'Elige un cliente de tu cartera.', ['client_id' => ['Elige un cliente de tu cartera.']]);
    }

    private function row(string $code, bool $lock = false): object
    {
        $query = DB::table('channel_ota_connections')->where('code', $code);

        return ($lock ? $query->lock('for no key update') : $query)->first() ?? throw ApiException::notFound('La conexión con la OTA no existe.');
    }

    private function mapping(object $row): array
    {
        return [
            'product' => ['code' => $row->product_code, 'name' => $row->product_name],
            'ota_product_ref' => $row->ota_product_ref,
            'ota_option_ref' => $row->ota_option_ref,
            'price_mode' => $row->price_mode,
            'price_mode_label' => self::PRICE_MODES[$row->price_mode] ?? $row->price_mode,
            'fixed_price' => Decimal::toApi($row->fixed_price),
            'allotment' => $row->allotment === null ? null : (int) $row->allotment,
            'stop_sale' => (bool) $row->stop_sale,
            'status' => $row->status,
            'status_label' => self::MAPPING_STATUSES[$row->status] ?? $row->status,
            'last_sync_at' => $row->last_sync_at,
            'last_error' => $row->last_error,
        ];
    }

    private function present(object $row, ?object $client = null): array
    {
        $guide = OtaCatalog::guide((string) $row->ota, (string) $row->public_token, self::inboundBase());

        return [
            'code' => $row->code,
            'ota' => $row->ota,
            'ota_label' => self::OTAS[$row->ota] ?? $row->ota,
            'name' => $row->name,
            'account_ref' => $row->account_ref,
            'has_credentials' => $row->credentials_encrypted !== null,
            'public_token' => $row->public_token,
            'client' => $client === null ? null : ['code' => $client->code, 'name' => $client->name],
            'commission_pct' => (string) $row->commission_pct,
            'markup_pct' => (string) $row->markup_pct,
            'settlement_tolerance' => (string) $row->settlement_tolerance,
            'sync_availability' => (bool) $row->sync_availability,
            'status' => $row->status,
            'status_label' => self::STATUSES[$row->status] ?? $row->status,
            'ready' => $this->platform->ready((string) $row->ota),
            'guide' => $guide,
            'last_sync_at' => $row->last_sync_at,
            'last_inbound_at' => $row->last_inbound_at,
            'last_error' => $row->last_error,
            'lock_version' => (int) $row->lock_version,
        ];
    }
}
