<?php

use App\Domain\Shared\Outbox\OutboxMessagePublished;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function e2Webhook(array $events = ['reservation.confirmed']): object
{
    return withinTenant(tenantA(), function () use ($events) {
        $code = (string) DB::table('integration_webhooks')->where('status', 'active')->orderBy('code')->value('code');
        DB::table('integration_webhooks')->where('code', $code)->update([
            'url' => 'https://93.184.216.34/hooks',
            'secret_encrypted' => Crypt::encryptString('whsec_tanda_e2_secret_value_1234'),
            'previous_secret_encrypted' => null,
            'previous_secret_expires_at' => null,
            'events' => '{'.implode(',', $events).'}',
            'consecutive_failures' => 0,
        ]);

        return DB::table('integration_webhooks')->where('code', $code)->first();
    });
}

function e2Publish(string $event, array $payload): void
{
    withinTenant(tenantA(), fn () => event(new OutboxMessagePublished((string) tenantA()->id, (string) Str::uuid7(), 'Reservation', (string) Str::uuid7(), $event, $payload)));
}

function e2Deliveries(object $hook): array
{
    return withinTenant(tenantA(), fn () => DB::table('integration_webhook_deliveries')->where('webhook_id', $hook->id)->where('manual', false)->where('entity_code', 'like', 'RES-E2-%')->orderBy('entity_code')->get()->all());
}

function e2Audited(array $where): bool
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where($where)->exists()) || auditExists($where);
}

it('el chequeo de salud responde ok con base, Redis y almacenamiento disponibles', function () {
    Storage::fake('s3');

    $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database', 'ok')->assertJsonPath('checks.redis', 'ok')->assertJsonPath('checks.storage', 'ok');
});

it('el chequeo de salud responde 503 degradado si falla una dependencia', function () {
    Storage::shouldReceive('disk')->with('s3')->andThrow(new RuntimeException('almacenamiento caído'));

    $this->getJson('/api/v1/health')->assertStatus(503)->assertJsonPath('status', 'degraded')->assertJsonPath('checks.storage', 'error')->assertJsonPath('checks.database', 'ok');
});

it('un evento del outbox llega firmado a los webhooks suscritos y sin costos', function () {
    Http::fake(['93.184.216.34/*' => Http::response(['ok' => true], 200)]);
    $hook = e2Webhook();

    e2Publish('ReservationConfirmed', ['code' => 'RES-E2-0001', 'status' => 'confirmada', 'total_cost' => '120.00', 'margin_pct' => 30]);
    e2Publish('QuoteConverted', ['code' => 'COT-E2-0001']);

    $deliveries = e2Deliveries($hook);
    expect($deliveries)->toHaveCount(1)
        ->and($deliveries[0]->status)->toBe('delivered')
        ->and((int) $deliveries[0]->attempt)->toBe(1)
        ->and($deliveries[0]->event_type)->toBe('reservation.confirmed')
        ->and($deliveries[0]->entity_code)->toBe('RES-E2-0001');

    Http::assertSent(function (ClientRequest $request): bool {
        $body = $request->body();
        preg_match('/t=(\d+),v1=([a-f0-9]+)/', $request->header('KipuControl-Signature')[0], $parts);
        $data = json_decode($body, true);

        return $request->header('KipuControl-Event-Type')[0] === 'reservation.confirmed'
            && hash_equals(hash_hmac('sha256', $parts[1].'.'.$body, 'whsec_tanda_e2_secret_value_1234'), $parts[2])
            && $data['data']['code'] === 'RES-E2-0001'
            && ! array_key_exists('total_cost', $data['data']) && ! array_key_exists('margin_pct', $data['data']);
    });
});

it('una entrega fallida queda para reintento y un 410 deshabilita el webhook', function () {
    Http::fake(['93.184.216.34/*' => Http::sequence()->push('caído', 503)->push('gone', 410)]);
    $hook = e2Webhook();
    e2Publish('ReservationConfirmed', ['code' => 'RES-E2-0002']);

    $failed = e2Deliveries($hook)[0];
    expect($failed->status)->toBe('retrying')->and($failed->next_retry_at)->not->toBeNull()->and((int) $failed->http_status)->toBe(503);

    e2Publish('ReservationConfirmed', ['code' => 'RES-E2-0003']);

    $after = withinTenant(tenantA(), fn () => DB::table('integration_webhooks')->where('id', $hook->id)->first());
    expect($after->status)->toBe('disabled')->and($after->disabled_reason)->toContain('410')
        ->and(e2Audited(['entity' => 'Webhook', 'entity_id' => $hook->code, 'action' => 'deshabilitar']))->toBeTrue();
});

it('la bitácora se exporta en la cola y quien la pidió la descarga desde Reportes', function () {
    Storage::fake('local');
    actingAsSeed('U01');

    $data = $this->postJson('/api/v1/audit-events/exports', ['filters' => ['days' => 7], 'format' => 'CSV'], critical())->assertStatus(202)->json('data');
    $export = withinTenant(tenantA(), fn () => DB::table('report_exports')->where('id', $data['export_id'])->first());

    expect($data['status'])->toBeIn(['en_cola', 'disponible'])->and($export->status)->toBe('disponible')->and($export->report_key)->toBe('auditoria')
        ->and(e2Audited(['entity' => 'Exportación', 'entity_id' => $data['code'], 'action' => 'solicitar']))->toBeTrue();
    $this->get("/api/v1/reports/exports/{$data['export_id']}/download")->assertOk();
    expect(collect($this->getJson('/api/v1/reports/exports')->assertOk()->json('data'))->pluck('code'))->toContain($data['code']);
});

it('el 403 de cartera trae el permiso que habilita la reasignación', function () {
    $seller = actingAsSeed('U03');
    $foreign = withinTenant(tenantA(), fn () => DB::table('booking_reservations')->whereNull('deleted_at')->whereNotNull('owner_id')->where('owner_id', '<>', $seller->getKey())->orderBy('code')->value('code'));

    $response = $this->getJson("/api/v1/reservations/{$foreign}");
    expect($response)->toBeApiError(403, 'SEC-BR-09');
    expect($response->json('required_permissions'))->toBe(['crm.records.reassign']);
});

it('todo 403 trae required_permissions, aunque la regla no nombre un permiso', function () {
    actingAsSeed('U01');

    $response = $this->getJson('/api/v1/portal/client/quotes');
    expect($response->status())->toBe(403)->and($response->json())->toHaveKey('required_permissions');
    expect($response->json('required_permissions'))->toBeArray();
});

it('el enrolamiento de dos pasos devuelve el QR listo para mostrar', function () {
    withinTenant(tenantA(), function () {
        $id = DB::table('iam_users')->where('email', 'rsalazar@andeshorizonte.pe')->value('id');
        DB::table('iam_mfa_factors')->where('user_id', $id)->delete();
        DB::table('iam_users')->where('id', $id)->update(['mfa_enabled' => false]);
    });
    $login = loginAs('rsalazar@andeshorizonte.pe')->assertOk();
    useToken($login->json('data.token'));

    $data = $this->postJson('/api/v1/me/mfa/enroll')->assertOk()->json('data');

    expect($data['qr_data_uri'])->toStartWith('data:image/png;base64,')
        ->and(base64_decode(substr($data['qr_data_uri'], 22), true))->toStartWith("\x89PNG");
});

it('la campana en tiempo real autoriza solo el canal propio del usuario', function () {
    config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb' => ['driver' => 'reverb', 'key' => 'kipu-test-key', 'secret' => 'kipu-test-secret', 'app_id' => 'kipu-test', 'options' => ['host' => 'reverb', 'port' => 8080, 'scheme' => 'http', 'useTLS' => false]]]);
    app(BroadcastManager::class)->forgetDrivers();
    require base_path('routes/channels.php');
    $user = actingAsSeed('U01');
    $channel = 'private-tenant.'.tenantA()->id.'.user.'.$user->getKey();

    $config = $this->getJson('/api/v1/me/realtime')->assertOk()->json('data');
    expect($config)->toMatchArray(['enabled' => true, 'channel' => $channel, 'event' => 'notification.created']);

    $auth = $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel])->assertOk()->json('auth');
    expect($auth)->toBe('kipu-test-key:'.hash_hmac('sha256', '1234.5678:'.$channel, 'kipu-test-secret'));

    $other = 'private-tenant.'.tenantA()->id.'.user.'.seedUser('U03')->getKey();
    expect($this->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $other]))->toBeApiError(403);
    $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => 'x', 'channel_name' => $channel])->assertStatus(422);
});

it('la rooming list se descarga en PDF y queda auditada', function () {
    $list = withinTenant(tenantA(), fn () => DB::table('ops_rooming_lists as l')->join('booking_reservations as r', 'r.id', '=', 'l.reservation_id')->whereNull('l.deleted_at')->orderBy('l.created_at')->first(['l.id', 'r.code']));
    actingAsSeed('U05');

    $response = $this->get("/api/v1/ops/rooming-lists/{$list->id}/document?format=pdf")->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(substr((string) $response->getContent(), 0, 4))->toBe('%PDF')
        ->and(e2Audited(['entity' => 'Rooming list', 'entity_id' => $list->code, 'action' => 'descargar_pdf']))->toBeTrue();
});
