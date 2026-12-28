<?php

use App\Jobs\PurgeIdempotencyKeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('borra solo las claves de repetición vencidas, de las agencias y de la plataforma', function () {
    $db = DB::connection('pgsql_platform');
    $row = fn (string $key, ?string $tenant, int $hours): array => ['tenant_id' => $tenant, 'key' => $key, 'method' => 'POST', 'path' => 'prueba', 'request_hash' => str_repeat('a', 64), 'status' => 'completed', 'expires_at' => now()->addHours($hours)];
    $prefix = 'purga-'.Str::random(8);
    $tenant = (string) tenantA()->getKey();
    $db->table('sys_idempotency_keys')->insert([$row("{$prefix}-1", $tenant, -1), $row("{$prefix}-2", null, -30), $row("{$prefix}-3", $tenant, 2), $row("{$prefix}-4", null, 23)]);

    app()->call([new PurgeIdempotencyKeys, 'handle']);

    expect($db->table('sys_idempotency_keys')->where('key', 'like', "{$prefix}-%")->orderBy('key')->pluck('key')->all())->toBe(["{$prefix}-3", "{$prefix}-4"]);
});
