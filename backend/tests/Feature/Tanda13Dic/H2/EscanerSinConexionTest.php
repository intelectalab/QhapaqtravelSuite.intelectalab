<?php

use App\Domain\Finance\Support\DerivedTokens;
use App\Domain\Operations\Support\CheckinPasses;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const H2_SERVICE = 'RS-3483';

beforeEach(function () {
    withinTenant(tenantA(), fn () => DB::table('ops_waiver_templates')->update(['active' => false]));
    $now = CarbonImmutable::parse(rowOf('booking_reservation_services', H2_SERVICE)->service_date.' 09:00:00', 'America/Lima');
    Carbon::setTestNow($now);
    CarbonImmutable::setTestNow($now);
});

function h2Assignment(string $status = 'en_curso'): string
{
    return withinTenant(tenantA(), function () use ($status): string {
        $service = DB::table('booking_reservation_services')->where('code', H2_SERVICE)->value('id');
        $assignments = DB::table('ops_assignments')->where('reservation_service_id', $service)->pluck('id');
        DB::table('ops_assignments')->whereIn('id', $assignments)->update(['status' => $status, 'first_checkin_at' => null]);
        DB::table('ops_assignment_checkins')->whereIn('assignment_id', $assignments)->delete();

        return (string) $assignments->first();
    });
}

function h2Passes(): array
{
    actingAsSeed('U09');
    test()->getJson('/api/v1/ops/checkin/manifest/'.H2_SERVICE)->assertOk();

    return withinTenant(tenantA(), function (): array {
        $service = DB::table('booking_reservation_services')->where('code', H2_SERVICE)->value('id');

        return DB::table('ops_checkin_passes as p')->join('booking_passengers as b', 'b.id', '=', 'p.passenger_id')->where('p.service_id', $service)->where('p.status', 'emitido')
            ->orderByDesc('b.is_lead')->orderBy('b.seq')->get(['p.id', 'p.passenger_id'])
            ->map(fn (object $pass): array => ['token' => CheckinPasses::token((string) $pass->id), 'passenger_id' => (string) $pass->passenger_id])->all();
    });
}

function h2Device(): string
{
    actingAsSeed('U09');

    return (string) test()->postJson('/api/v1/mobile/devices', ['platform' => 'android', 'app_version' => '1.0.0'])->assertCreated()->json('data.id');
}

function h2Scan(string $device, string $assignment, string $token, CarbonImmutable $at, ?string $id = null): array
{
    return ['client_action_id' => $id ?? (string) Str::uuid7(), 'device_id' => $device, 'assignment_id' => $assignment, 'type' => 'checkin_scan', 'occurred_at' => $at->toIso8601String(), 'offline' => true, 'payload' => ['token' => $token]];
}

function h2Pass(string $token): object
{
    return withinTenant(tenantA(), fn () => DB::table('ops_checkin_passes')->where('token_hash', DerivedTokens::hash($token))->first());
}

it('05 PROC-058 / 19 SC-14: el manifiesto del día trae los pases de los servicios del guía con su huella para validar sin conexión', function () {
    $assignment = h2Assignment();
    $passes = h2Passes();

    $data = $this->getJson('/api/v1/mobile/operator/scan-manifest')->assertOk()->json('data');
    $service = collect($data['services'])->firstWhere('service_code', H2_SERVICE);

    expect($data['enabled'])->toBeTrue()
        ->and($data['date'])->toBe(rowOf('booking_reservation_services', H2_SERVICE)->service_date)
        ->and($data['valid_until'])->not->toBeNull()
        ->and($service)->not->toBeNull()
        ->and($service['assignment_id'])->toBe($assignment)
        ->and(collect($service['passes'])->pluck('hash'))->toContain(DerivedTokens::hash($passes[0]['token']))
        ->and(collect($service['passes'])->firstWhere('passenger_id', $passes[0]['passenger_id'])['status'])->toBe('emitido')
        ->and(collect($service['passes'])->firstWhere('passenger_id', $passes[0]['passenger_id'])['waiver'])->toBe('no_aplica')
        ->and(json_encode($data))->not->toContain($passes[0]['token']);

    mergeTenantSetting('operations', ['qr_offline' => false]);
    $off = $this->getJson('/api/v1/mobile/operator/scan-manifest')->assertOk()->json('data');
    expect($off['enabled'])->toBeFalse()->and($off['services'])->toBe([]);
});

it('05 PROC-058: el escaneo hecho sin conexión se aplica al sincronizar con la hora del teléfono, idempotente y auditado', function () {
    $assignment = h2Assignment();
    $passes = h2Passes();
    $device = h2Device();
    $at = CarbonImmutable::now()->subMinutes(20);
    $action = h2Scan($device, $assignment, $passes[0]['token'], $at);

    $first = $this->postJson('/api/v1/mobile/operator/sync', ['actions' => [$action]])->assertOk()->json('data.results.0');
    expect($first['result'])->toBe('applied')
        ->and($first['data']['passenger_id'])->toBe($passes[0]['passenger_id']);

    $pass = h2Pass($passes[0]['token']);
    expect($pass->status)->toBe('usado')
        ->and(CarbonImmutable::parse($pass->scanned_at)->equalTo($at))->toBeTrue()
        ->and($pass->scan_device_id)->toBe($device);

    $checkin = withinTenant(tenantA(), fn () => DB::table('ops_assignment_checkins')->where('assignment_id', $assignment)->where('passenger_id', $passes[0]['passenger_id'])->whereNull('undone_at')->first());
    expect($checkin)->not->toBeNull()->and(CarbonImmutable::parse($checkin->checked_at)->equalTo($at))->toBeTrue();

    $stored = withinTenant(tenantA(), fn () => DB::table('ops_sync_actions')->where('id', $action['client_action_id'])->first());
    expect($stored->action_type)->toBe('checkin_scan')
        ->and((bool) $stored->captured_offline)->toBeTrue()
        ->and($stored->payload)->not->toContain($passes[0]['token'])
        ->and(json_decode((string) $stored->payload, true)['token_hash'])->toBe(DerivedTokens::hash($passes[0]['token']));

    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity_id', H2_SERVICE)->where('action', 'checkin')->where('after_value', 'like', '%offline%')->exists()))->toBeTrue();

    $again = $this->postJson('/api/v1/mobile/operator/sync', ['actions' => [$action]])->assertOk()->json('data.results.0');
    expect($again['result'])->toBe('duplicate')
        ->and(withinTenant(tenantA(), fn () => DB::table('ops_assignment_checkins')->where('assignment_id', $assignment)->whereNull('undone_at')->count()))->toBe(1);
});

it('T-18: el mismo pase escaneado en dos teléfonos sin conexión conserva la hora más temprana', function () {
    $assignment = h2Assignment();
    $passes = h2Passes();
    $device = h2Device();
    $late = CarbonImmutable::now()->subMinutes(5);
    $early = CarbonImmutable::now()->subMinutes(30);

    expect($this->postJson('/api/v1/mobile/operator/sync', ['actions' => [h2Scan($device, $assignment, $passes[1]['token'], $late)]])->assertOk()->json('data.results.0.result'))->toBe('applied');

    $second = $this->postJson('/api/v1/mobile/operator/sync', ['actions' => [h2Scan($device, $assignment, $passes[1]['token'], $early)]])->assertOk()->json('data.results.0');
    expect($second['result'])->toBe('conflict_resolved')
        ->and($second['conflict_rule'])->toBe('MOB-BR-06')
        ->and(CarbonImmutable::parse(h2Pass($passes[1]['token'])->scanned_at)->equalTo($early))->toBeTrue();

    $third = $this->postJson('/api/v1/mobile/operator/sync', ['actions' => [h2Scan($device, $assignment, $passes[1]['token'], $late->addMinutes(2))]])->assertOk()->json('data.results.0');
    expect($third['result'])->toBe('conflict_resolved')
        ->and(CarbonImmutable::parse(h2Pass($passes[1]['token'])->scanned_at)->equalTo($early))->toBeTrue();

    $checkin = withinTenant(tenantA(), fn () => DB::table('ops_assignment_checkins')->where('assignment_id', $assignment)->where('passenger_id', $passes[1]['passenger_id'])->whereNull('undone_at')->get());
    expect($checkin)->toHaveCount(1)
        ->and(CarbonImmutable::parse($checkin->first()->checked_at)->equalTo($early))->toBeTrue();
    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity_id', H2_SERVICE)->where('action', 'checkin_duplicado')->count()))->toBeGreaterThanOrEqual(2);
});

it('05 PROC-058: al sincronizar se rechaza el pase desconocido, el de otro servicio y el de otro día sin tocar el pase', function () {
    $assignment = h2Assignment();
    $passes = h2Passes();
    $device = h2Device();
    $foreign = withinTenant(tenantA(), function (): string {
        $service = DB::table('booking_reservation_services')->where('code', 'RS-3476')->value('id');
        $reservation = DB::table('booking_reservation_services')->where('id', $service)->value('reservation_id');
        app(CheckinPasses::class)->ensure((string) $reservation);

        return CheckinPasses::token((string) DB::table('ops_checkin_passes')->where('service_id', $service)->where('status', 'emitido')->value('id'));
    });

    $results = $this->postJson('/api/v1/mobile/operator/sync', ['actions' => [
        h2Scan($device, $assignment, 'KPQ'.Str::random(40), CarbonImmutable::now()->subMinutes(3)),
        h2Scan($device, $assignment, $foreign, CarbonImmutable::now()->subMinutes(2)),
        h2Scan($device, $assignment, $passes[2]['token'] ?? $passes[0]['token'], CarbonImmutable::now()->subDay()),
    ]])->assertOk()->json('data.results');

    expect(collect($results)->pluck('result')->all())->toBe(['rejected', 'rejected', 'rejected'])
        ->and(collect($results)->pluck('conflict_rule')->all())->toBe(['SERVICE_NOT_TODAY', 'PASS_UNKNOWN', 'PASS_OTHER_SERVICE'])
        ->and(h2Pass($foreign)->status)->toBe('emitido')
        ->and(h2Pass($passes[2]['token'] ?? $passes[0]['token'])->status)->toBe('emitido');
});

it('OPS-BR-50 y SC-01: con el servicio en curso exigido o R-QR-CHECKIN apagada, el escaneo sin conexión se rechaza al sincronizar', function () {
    $assignment = h2Assignment('confirmada');
    $passes = h2Passes();
    $device = h2Device();
    mergeTenantSetting('operations', ['qr_requires_in_progress' => true]);

    $blocked = $this->postJson('/api/v1/mobile/operator/sync', ['actions' => [h2Scan($device, $assignment, $passes[0]['token'], CarbonImmutable::now()->subMinute())]])->assertOk()->json('data.results.0');
    expect($blocked['result'])->toBe('rejected')->and($blocked['conflict_rule'])->toBe('OPS-BR-50');

    mergeTenantSetting('operations', ['qr_requires_in_progress' => false]);
    actingAsSeed('U01');
    $rule = withinTenant(tenantA(), fn () => DB::table('sys_booking_rules')->where('code', CheckinPasses::RULE)->first(['lock_version']));
    $this->patchJson('/api/v1/admin/booking-rules/'.CheckinPasses::RULE, ['enabled' => false], critical((int) $rule->lock_version))->assertSuccessful();
    actingAsSeed('U09');

    expect($this->getJson('/api/v1/mobile/operator/scan-manifest'))->toBeApiError(403, 'RULE_NOT_IN_PLAN');
    $off = $this->postJson('/api/v1/mobile/operator/sync', ['actions' => [h2Scan($device, $assignment, $passes[0]['token'], CarbonImmutable::now()->subMinute())]])->assertOk()->json('data.results.0');
    expect($off['result'])->toBe('rejected')->and($off['conflict_rule'])->toBe('RULE_NOT_IN_PLAN')
        ->and(h2Pass($passes[0]['token'])->status)->toBe('emitido');
});

it('el manifiesto sin conexión es solo para la app del guía o conductor', function () {
    actingAsSeed('U01');
    expect($this->getJson('/api/v1/mobile/operator/scan-manifest'))->toBeApiError(403, 'EXPERIENCE_MISMATCH');
});
