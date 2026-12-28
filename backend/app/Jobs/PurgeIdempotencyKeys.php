<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Support\Facades\DB;

final class PurgeIdempotencyKeys extends PlatformJob
{
    public const QUEUE = 'low';

    private const BATCH = 5000;

    protected function run(): string
    {
        $limit = now();
        $deleted = 0;

        do {
            $removed = DB::connection('pgsql_platform')->delete(
                'delete from sys_idempotency_keys where id in (select id from sys_idempotency_keys where expires_at < ? limit '.self::BATCH.')',
                [$limit],
            );
            $deleted += $removed;
        } while ($removed === self::BATCH);

        return $deleted === 0 ? 'Sin claves vencidas por borrar' : self::plural($deleted, 'clave vencida borrada', 'claves vencidas borradas');
    }
}
