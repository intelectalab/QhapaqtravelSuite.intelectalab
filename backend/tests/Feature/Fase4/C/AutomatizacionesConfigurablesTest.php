<?php

use App\Jobs\RunAutomations;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function f4cAutomatizacion(object $test, string $key): array
{
    return collect($test->getJson('/api/v1/marketing/automations')->assertOk()->json('data.automations'))->firstWhere('key', $key);
}

function f4cVentana(bool $on, string $from = '08:00', string $until = '21:00'): void
{
    withinTenant(tenantA(), fn () => DB::table('sys_settings')->updateOrInsert(['tenant_id' => tenantA()->getKey(), 'section' => 'mkt_automations'], ['values' => json_encode(['quiet_hours' => $on, 'send_from' => $from, 'send_until' => $until]), 'updated_at' => now()]));
}

afterEach(function () {
    Carbon::setTestNow();
});

it('una agencia cambia a cinco días el aviso previo al viaje sin tocar código', function () {
    f4cVentana(false);
    actingAsSeed('U01');
    $pretrip = f4cAutomatizacion($this, 'pretrip');
    expect($pretrip['wait'])->toMatchArray(['value' => 3, 'unit' => 'days', 'direction' => 'before', 'factory' => 3])
        ->and($pretrip['delay'])->toBe('3 días antes del inicio del viaje')
        ->and($pretrip['purpose'])->toBe('servicio');

    $reservation = withinTenant(tenantA(), function () {
        $row = DB::table('booking_reservations')->whereNull('deleted_at')->whereIn('status', ['confirmada', 'pendiente_pago', 'pendiente_proveedor'])->whereNotNull('client_id')->first(['id', 'code']);
        DB::table('booking_reservations')->where('id', $row->id)->update(['travel_from' => Carbon::today()->addDays(5)->toDateString()]);

        return $row;
    });
    $before = $pretrip['queue']['total'];

    $this->putJson("/api/v1/marketing/automations/{$pretrip['code']}", ['template' => $pretrip['template']['code'], 'wait' => 5], critical($pretrip['lock_version']))->assertOk();

    $after = f4cAutomatizacion($this, 'pretrip');
    expect($after['wait']['value'])->toBe(5)
        ->and($after['delay'])->toBe('5 días antes del inicio del viaje')
        ->and($after['queue']['total'])->toBeGreaterThan($before)
        ->and((int) rowOf('mkt_automations', $pretrip['code'])->delay_minutes)->toBe(-7200)
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Automatización')->where('entity_id', $pretrip['code'])->where('action', 'configurar')->latest('occurred_at')->value('after_value')))->toContain('5 días antes');

    expect($this->putJson("/api/v1/marketing/automations/{$pretrip['code']}", ['template' => $pretrip['template']['code'], 'wait' => 45], critical($after['lock_version'])))->toBeApiError(422, 'VALIDATION_ERROR');
    expect($reservation->code)->not->toBeEmpty();
});

it('se desactiva una automatización sin tocar las demás', function () {
    actingAsSeed('U01');
    $all = collect($this->getJson('/api/v1/marketing/automations')->json('data.automations'));
    $survey = $all->firstWhere('key', 'survey');
    $others = $all->reject(fn (array $item) => $item['key'] === 'survey')->pluck('status', 'code')->all();

    if ($survey['status'] === 'pausada') {
        $this->postJson("/api/v1/marketing/automations/{$survey['code']}/activate", [], critical($survey['lock_version']))->assertOk();
        $survey = f4cAutomatizacion($this, 'survey');
    }

    $this->postJson("/api/v1/marketing/automations/{$survey['code']}/pause", [], critical($survey['lock_version']))->assertOk();

    expect(f4cAutomatizacion($this, 'survey')['status'])->toBe('pausada')
        ->and(collect($this->getJson('/api/v1/marketing/automations')->json('data.automations'))->reject(fn (array $item) => $item['key'] === 'survey')->pluck('status', 'code')->all())->toBe($others);
});

it('el propósito queda fijado por el tipo y una comercial nunca llega a quien se dio de baja', function () {
    actingAsSeed('U01');
    expect(fn () => withinTenant(tenantA(), fn () => DB::table('mkt_automations')->where('key', 'birthday')->update(['purpose' => 'servicio'])))->toThrow(QueryException::class);

    $welcome = f4cAutomatizacion($this, 'welcome');
    expect($welcome['purpose'])->toBe('comercial');

    $subscriber = withinTenant(tenantA(), function () {
        $id = (string) Str::uuid7();
        DB::table('mkt_contacts_subscribers')->insert(['id' => $id, 'tenant_id' => tenantA()->getKey(), 'code' => 'SUB-F4C'.random_int(100, 999), 'full_name' => 'Baja Comercial', 'email' => 'baja.f4c@correo.pe', 'source' => 'Newsletter web', 'created_at' => now()->subHour(), 'updated_at' => now()]);
        DB::table('mkt_consents')->insert(['tenant_id' => tenantA()->getKey(), 'code' => 'CON-F4C'.random_int(100, 999), 'subject_type' => 'subscriber', 'subject_id' => $id, 'channel' => 'email', 'status' => 'revocado', 'granted_at' => now()->subDay(), 'source' => 'Newsletter web', 'evidence' => 'Formulario', 'policy_version' => 'v1', 'revoked_at' => now()]);

        return $id;
    });

    $item = collect(f4cAutomatizacion($this, 'welcome')['queue']['items'])->firstWhere('name', 'Baja Comercial');
    expect($item)->not->toBeNull()->and($item['block'])->toBe('Baja registrada');
    expect($subscriber)->not->toBeEmpty();
});

it('ningún mensaje sale fuera de la ventana horaria y se retiene hasta la mañana', function () {
    actingAsSeed('U01');
    $this->getJson('/api/v1/marketing/automation-settings')->assertOk()->assertJsonPath('data.values', ['quiet_hours' => true, 'send_from' => '08:00', 'send_until' => '21:00']);
    $version = $this->getJson('/api/v1/marketing/automation-settings')->json('data.lock_version');
    $this->putJson('/api/v1/marketing/automation-settings', ['send_from' => '09:00', 'send_until' => '20:00', 'lock_version' => $version], critical())->assertOk()->assertJsonPath('data.values.send_from', '09:00');
    expect($this->putJson('/api/v1/marketing/automation-settings', ['send_from' => '20:00'], critical()))->toBeApiError(422, 'MKT-AUT-WINDOW');
    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Configuración')->where('entity_id', 'mkt_automations.send_from')->exists()))->toBeTrue();

    $welcome = f4cAutomatizacion($this, 'welcome');
    $settings = $this->getJson('/api/v1/marketing/automation-settings')->json('data');
    $local = Carbon::now($settings['timezone']);
    $from = $local->copy()->addHour()->startOfHour();
    $this->putJson('/api/v1/marketing/automation-settings', ['send_from' => $from->format('H:i'), 'send_until' => $from->copy()->addMinutes(30)->format('H:i'), 'lock_version' => $settings['lock_version']], critical())->assertOk();
    $data = $this->getJson('/api/v1/marketing/automations')->assertOk()->json('data');
    expect($data['window']['open_now'])->toBeFalse()
        ->and(Carbon::parse($data['window']['next_opening'])->setTimezone($settings['timezone'])->format('Y-m-d H:i'))->toBe($from->format('Y-m-d H:i'));

    $sent = (int) rowOf('mkt_automations', $welcome['code'])->sent_total;
    expect($this->postJson("/api/v1/marketing/automations/{$welcome['code']}/run", [], critical()))->toBeApiError(409, 'MKT-AUT-WINDOW');
    dispatch_sync((new RunAutomations)->forTenant((string) tenantA()->getKey()));
    expect((int) rowOf('mkt_automations', $welcome['code'])->sent_total)->toBe($sent);

    $this->putJson('/api/v1/marketing/automation-settings', ['send_from' => '00:00', 'send_until' => '23:59'], critical())->assertOk();
    expect($this->getJson('/api/v1/marketing/automations')->json('data.window.open_now'))->toBeTrue();
});

it('ventas no ve la ventana horaria', function () {
    actingAsSeed('U03');
    expect($this->getJson('/api/v1/marketing/automation-settings'))->toBeApiError(403);
    expect($this->putJson('/api/v1/marketing/automation-settings', ['quiet_hours' => false], critical()))->toBeApiError(403);
});
