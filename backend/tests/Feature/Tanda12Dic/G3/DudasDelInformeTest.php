<?php

use App\Domain\Integrations\Contracts\DnsResolver;
use App\Domain\Integrations\Fake\FakeDnsResolver;
use App\Domain\Operations\Support\CheckinPasses;
use App\Domain\Platform\Support\PlatformSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

function g3PlatformVersion(): string
{
    return (string) (DB::connection('pgsql_platform')->table('platform_settings')->where('key', 'billing')->value('lock_version') ?? 0);
}

function g3ScanPass(string $serviceCode): string
{
    actingAsSeed('U09');
    test()->getJson("/api/v1/ops/checkin/manifest/{$serviceCode}")->assertOk();

    return withinTenant(tenantA(), function () use ($serviceCode) {
        $service = DB::table('booking_reservation_services')->where('code', $serviceCode)->value('id');
        DB::table('ops_assignment_checkins')->whereIn('assignment_id', DB::table('ops_assignments')->where('reservation_service_id', $service)->pluck('id'))->delete();
        DB::table('ops_assignments')->where('reservation_service_id', $service)->update(['status' => 'confirmada', 'first_checkin_at' => null]);
        $now = CarbonImmutable::parse(DB::table('booking_reservation_services')->where('id', $service)->value('service_date').' 09:00:00', 'America/Lima');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);

        return CheckinPasses::token((string) DB::table('ops_checkin_passes')->where('service_id', $service)->where('status', 'emitido')->value('id'));
    });
}

function g3StartService(string $serviceCode): void
{
    withinTenant(tenantA(), fn () => DB::table('ops_assignments')->where('reservation_service_id', DB::table('booking_reservation_services')->where('code', $serviceCode)->value('id'))->update(['status' => 'en_curso']));
}

beforeEach(function () {
    withinTenant(tenantA(), fn () => DB::table('ops_waiver_templates')->update(['active' => false]));
});

it('con «Escáner QR solo con el servicio en curso» el guía no escanea hasta iniciar el servicio', function () {
    $token = g3ScanPass('RS-3483');
    mergeTenantSetting('operations', ['qr_requires_in_progress' => true]);

    expect($this->postJson('/api/v1/ops/checkin/scan', ['token' => $token, 'service_id' => 'RS-3483'], critical()))->toBeApiError(409, 'OPS-BR-50');

    g3StartService('RS-3483');
    $this->postJson('/api/v1/ops/checkin/scan', ['token' => $token, 'service_id' => 'RS-3483'], critical())->assertOk()->assertJsonPath('data.result', 'ingreso');
});

it('por defecto el escáner solo exige estar asignado y el ajuste se guarda desde Configuración', function () {
    $token = g3ScanPass('RS-3483');
    actingAsSeed('U01');

    expect($this->getJson('/api/v1/settings')->assertOk()->json('data.sections.operations.values.qr_requires_in_progress'))->toBeFalse();

    $values = $this->getJson('/api/v1/settings')->json('data.sections.operations.values');
    $version = (int) withinTenant(tenantA(), fn () => DB::table('sys_settings')->where('section', 'operations')->value('lock_version'));
    $this->patchJson('/api/v1/settings/operations', [...$values, 'qr_requires_in_progress' => true], ['If-Match' => (string) $version])->assertOk();

    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity_id', 'operations.qr_requires_in_progress')->exists()))->toBeTrue();

    mergeTenantSetting('operations', ['qr_requires_in_progress' => false]);
    actingAsSeed('U09');
    $this->postJson('/api/v1/ops/checkin/scan', ['token' => $token, 'service_id' => 'RS-3483'], critical())->assertOk();
});

it('SC-01: con R-QR-CHECKIN apagada por la agencia el escáner y el manifiesto responden 403 RULE_NOT_IN_PLAN', function () {
    $token = g3ScanPass('RS-3483');
    actingAsSeed('U01');
    $rule = withinTenant(tenantA(), fn () => DB::table('sys_booking_rules')->where('code', CheckinPasses::RULE)->first(['lock_version']));
    $this->patchJson('/api/v1/admin/booking-rules/'.CheckinPasses::RULE, ['enabled' => false], critical((int) $rule->lock_version))->assertSuccessful();
    actingAsSeed('U09');

    $manifest = $this->getJson('/api/v1/ops/checkin/manifest/RS-3483');
    expect($manifest)->toBeApiError(403, 'RULE_NOT_IN_PLAN');
    expect($manifest->json('required_permissions'))->toBe(['admin.settings.manage']);
    expect($this->postJson('/api/v1/ops/checkin/scan', ['token' => $token, 'service_id' => 'RS-3483'], critical()))->toBeApiError(403, 'RULE_NOT_IN_PLAN');
});

it('la consola fija la vigencia de los permisos OAuth, la valida y la audita', function () {
    actingAsPlatform();

    expect($this->getJson('/api/v1/platform/settings')->assertOk()->json('data.sections.oauth'))->toBe(['code_minutes' => 10, 'access_minutes' => 60, 'refresh_days' => 30]);

    $this->patchJson('/api/v1/platform/settings/oauth', ['code_minutes' => 15, 'access_minutes' => 60, 'refresh_days' => 30], ['If-Match' => g3PlatformVersion()])->assertStatus(422)->assertJsonValidationErrors('code_minutes');
    $this->patchJson('/api/v1/platform/settings/oauth', ['code_minutes' => 5, 'access_minutes' => 120, 'refresh_days' => 14], ['If-Match' => g3PlatformVersion()])->assertOk();

    expect(app(PlatformSettings::class)->oauth())->toBe(['code_minutes' => 5, 'access_minutes' => 120, 'refresh_days' => 14])
        ->and(collect($this->getJson('/api/v1/platform/settings')->json('data.history'))->firstWhere('entity_id', 'Vigencia del token de acceso OAuth'))->not->toBeNull();
});

it('la verificación del dominio del widget acepta el TXT en _kipucontrol del dominio', function () {
    actingAsSeed('U01');
    $this->postJson('/api/v1/channels/widget/domains', ['domain' => 'reservas.wayraviajes.pe', 'cms' => 'WordPress'])->assertCreated();
    $row = withinTenant(tenantA(), fn () => DB::table('channel_widget_domains')->where('domain', 'reservas.wayraviajes.pe')->first());

    $pending = $this->postJson("/api/v1/channels/widget/domains/{$row->id}/verify")->assertOk()->json('data');
    expect($pending['message'])->toContain('_kipucontrol.reservas.wayraviajes.pe');

    $dns = app(DnsResolver::class);
    assert($dns instanceof FakeDnsResolver);
    $dns->put('_kipucontrol.reservas.wayraviajes.pe', $row->verify_token);

    $this->postJson("/api/v1/channels/widget/domains/{$row->id}/verify")->assertOk()->assertJsonPath('data.status', 'verificado');
});
