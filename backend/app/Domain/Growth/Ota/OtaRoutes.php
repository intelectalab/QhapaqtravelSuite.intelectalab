<?php

declare(strict_types=1);

namespace App\Domain\Growth\Ota;

use App\Domain\Shared\Errors\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class OtaRoutes
{
    private const CONNECTION = 'pgsql_platform';

    public static function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    public function sync(string $tenantId, object $connection, ?string $secret): void
    {
        $db = DB::connection(self::CONNECTION);
        $key = $this->key($tenantId, $connection, $secret);
        $active = ! in_array($connection->status, ['borrador', 'desconectado'], true);

        if ($key === null) {
            $db->table('platform_ota_routes')->where('tenant_id', $tenantId)->where('connection_code', $connection->code)->update(['active' => false, 'updated_at' => now()]);

            return;
        }

        $values = [
            'ota' => $connection->ota,
            'route_key' => $key,
            'secret_hash' => $secret === null || $secret === '' ? null : self::hash($secret),
            'active' => $active,
            'updated_at' => now(),
        ];

        try {
            $taken = $db->table('platform_ota_routes')->where('ota', $connection->ota)->where('route_key', $key)->first(['id', 'tenant_id', 'connection_code', 'active']);

            if ($taken !== null && ((string) $taken->tenant_id !== $tenantId || $taken->connection_code !== $connection->code)) {
                if ((bool) $taken->active && $active) {
                    throw self::taken();
                }

                if ((bool) $taken->active) {
                    return;
                }

                $db->table('platform_ota_routes')->where('id', $taken->id)->delete();
            }

            $existing = $db->table('platform_ota_routes')->where('tenant_id', $tenantId)->where('connection_code', $connection->code)->first(['id', 'secret_hash']);

            if ($existing === null) {
                $db->table('platform_ota_routes')->insert([...$values, 'tenant_id' => $tenantId, 'connection_code' => $connection->code]);
            } else {
                $db->table('platform_ota_routes')->where('id', $existing->id)->update($secret === null ? array_diff_key($values, ['secret_hash' => true]) : $values);
            }
        } catch (UniqueConstraintViolationException) {
            throw self::taken();
        }
    }

    public function resolve(string $ota, string $routeKey): ?object
    {
        return DB::connection(self::CONNECTION)->table('platform_ota_routes')->where('ota', $ota)->where('route_key', $routeKey)->where('active', true)
            ->first(['tenant_id', 'connection_code', 'secret_hash']);
    }

    private static function taken(): ApiException
    {
        return ApiException::conflict('OTA-ROUTE', 'Otra conexión activa ya usa ese identificador de la OTA. Revisa el código de proveedor o desconecta la anterior.');
    }

    public static function token(string $productRef): ?string
    {
        $dot = strpos($productRef, '.');

        return $dot === false || $dot === 0 ? null : substr($productRef, 0, $dot);
    }

    private function key(string $tenantId, object $connection, ?string $secret): ?string
    {
        return match ($connection->ota) {
            'viator' => trim((string) $connection->account_ref) === '' ? null : trim((string) $connection->account_ref),
            'getyourguide' => (string) $connection->public_token,
            'civitatis' => $secret === null ? DB::connection(self::CONNECTION)->table('platform_ota_routes')->where('tenant_id', $tenantId)->where('connection_code', $connection->code)->value('route_key') : self::hash($secret),
            default => null,
        };
    }
}
