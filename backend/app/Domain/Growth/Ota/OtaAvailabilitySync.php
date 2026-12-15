<?php

declare(strict_types=1);

namespace App\Domain\Growth\Ota;

use App\Domain\Integrations\Contracts\OtaConnector;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Shared\Audit\AuditLogger;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class OtaAvailabilitySync
{
    public function __construct(
        private readonly OtaConnector $connector,
        private readonly OtaAvailability $availability,
        private readonly AuditLogger $audit,
    ) {}

    public function push(?array $productIds = null, ?string $code = null, ?string $actorId = null): array
    {
        $connections = DB::table('channel_ota_connections')->whereIn('status', ['conectado', 'error'])
            ->when($code === null, fn ($query) => $query->where('sync_availability', true))
            ->when($code !== null, fn ($query) => $query->where('code', $code))
            ->orderBy('code')->get();
        $results = [];

        foreach ($connections as $connection) {
            $listings = $this->availability->listings($connection, $productIds);

            if ($listings === [] && $productIds !== null) {
                continue;
            }

            $result = $this->connector->pushAvailability((string) $connection->ota, (string) $connection->account_ref, self::credentials($connection), $listings);
            $this->record($connection, $result, $listings, $productIds, $actorId);
            $results[$connection->code] = ['ok' => $result->ok, 'listings' => count($listings), 'message' => $result->message];
        }

        return $results;
    }

    public static function credentials(object $connection): string
    {
        try {
            return $connection->credentials_encrypted === null ? '' : Crypt::decryptString((string) $connection->credentials_encrypted);
        } catch (DecryptException) {
            return '';
        }
    }

    private function record(object $connection, AdapterResult $result, array $listings, ?array $productIds, ?string $actorId): void
    {
        DB::table('channel_ota_connections')->where('id', $connection->id)->update([
            'status' => $result->ok ? 'conectado' : ($result->errorClass === 'transitorio' ? $connection->status : 'error'),
            'last_sync_at' => $result->ok ? now() : $connection->last_sync_at,
            'last_error' => $result->ok ? null : $result->message,
            'updated_at' => now(),
            ...($actorId === null ? [] : ['updated_by' => $actorId]),
        ]);

        if ($result->ok) {
            DB::table('channel_ota_product_mappings')->where('connection_id', $connection->id)->whereIn('status', ['pendiente', 'activo', 'error'])
                ->when($productIds !== null, fn ($query) => $query->whereIn('product_id', $productIds))
                ->update(['status' => 'activo', 'last_sync_at' => now(), 'last_error' => null, 'updated_at' => now()]);
        }

        $scope = $productIds === null ? 'todo el catálogo' : count($productIds).' producto(s) con cambio de cupo';
        $this->audit->log('Conexión OTA', (string) $connection->code, 'sincronizar', (string) $connection->status, mb_substr(($result->ok ? 'conectado' : 'error').' · '.count($listings).' productos · '.$scope.($result->ok ? '' : ' · '.$result->message), 0, 500));
    }
}
