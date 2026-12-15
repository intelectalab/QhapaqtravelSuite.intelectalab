<?php

use App\Domain\Admin\Listeners\QueueWebhookDeliveries;
use App\Domain\Admin\Support\PgArray;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Shared\Outbox\OutboxMessagePublished;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

function w3Hook(array $events, array $extra = []): string
{
    $code = 'WH-W3'.Str::upper(Str::random(4));
    withinTenant(tenantA(), fn () => DB::table('integration_webhooks')->insert([
        'code' => $code,
        'url' => 'https://93.184.216.34/hooks/'.Str::lower(Str::random(6)),
        'events' => PgArray::from($events),
        'secret_encrypted' => Crypt::encryptString('whsec_prueba_w3_'.Str::random(16)),
        'secret_prefix' => 'whsec_prue',
        'api_version' => '2026-09-01',
        'status' => 'active',
        ...$extra,
    ]));

    return $code;
}

function w3Outbox(string $event): Collection
{
    return withinTenant(tenantA(), fn () => DB::table('sys_outbox')->where('event', $event)->orderBy('created_at')->orderBy('id')->pluck('payload')
        ->map(fn (string $payload): array => (array) json_decode($payload, true)));
}

function w3Relay(): void
{
    withinTenant(tenantA(), function (): void {
        foreach (DB::table('sys_outbox')->where('status', 'pending')->orderBy('created_at')->orderBy('id')->get() as $row) {
            app(QueueWebhookDeliveries::class)->handle(new OutboxMessagePublished((string) tenantA()->getKey(), (string) $row->id, (string) $row->aggregate_type, (string) $row->aggregate_id, (string) $row->event, (array) json_decode((string) $row->payload, true)));
            DB::table('sys_outbox')->where('id', $row->id)->update(['status' => 'dispatched', 'dispatched_at' => now()]);
        }
    });
}

function w3Deliveries(string $hook): Collection
{
    return withinTenant(tenantA(), fn () => DB::table('integration_webhook_deliveries as d')->join('integration_webhooks as w', 'w.id', '=', 'd.webhook_id')
        ->where('w.code', $hook)->orderBy('d.code')->get(['d.event_type', 'd.entity_code', 'd.payload', 'd.status'])
        ->map(fn (object $row): array => ['type' => $row->event_type, 'entity' => $row->entity_code, 'status' => $row->status, 'payload' => (array) json_decode((string) $row->payload, true)]));
}

function w3Key(array $scopes, array $overrides = [], ?Tenant $tenant = null): array
{
    $token = 'qts_live_'.Str::random(32);
    $id = (string) Str::uuid7();
    $code = 'KEY-W'.Str::upper(Str::random(4));
    DB::connection('pgsql_platform')->table('integration_api_keys')->insert([
        'id' => $id,
        'tenant_id' => ($tenant ?? tenantA())->getKey(),
        'code' => $code,
        'name' => 'Zapier de la agencia',
        'environment' => 'live',
        'prefix' => substr($token, 0, 13),
        'last4' => substr($token, -4),
        'token_hash' => hash('sha256', $token),
        'scopes' => PgArray::from($scopes),
        'status' => 'active',
        ...$overrides,
    ]);
    RateLimiter::clear("api-key:{$id}");

    return ['token' => $token, 'id' => $id, 'code' => $code];
}

function w3Call(string $method, string $uri, string $token, array $body = [], array $headers = []): TestResponse
{
    app('auth')->forgetGuards();

    return test()->json($method, $uri, $body, ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json', ...$headers]);
}

function w3Audited(string $entityId, string $action): bool
{
    return (bool) withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Webhook')->where('entity_id', $entityId)->where('action', $action)->exists());
}

function w3PauseSeeded(): void
{
    withinTenant(tenantA(), fn () => DB::table('integration_webhooks')->where('status', '<>', 'deleted')->update(['status' => 'paused']));
}

function w3Lead(array $extra = []): array
{
    return [
        'name' => 'Prospecto Zapier '.Str::random(4),
        'email' => 'zap.'.Str::lower(Str::random(10)).'@prueba.pe',
        'channel' => 'web',
        'source' => 'formulario_web',
        'interest' => 'paquete',
        'destination' => 'Cusco',
        'pax' => 2,
        ...$extra,
    ];
}
