<?php

use App\Domain\Documents\Support\AgencyLetterhead;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
});

function f4sGeneral(): array
{
    return test()->getJson('/api/v1/settings')->assertOk()->json('data.sections.general');
}

function f4sEmergencyShown(): array
{
    return [
        'sitio' => test()->getJson('/api/v1/public/site', siteOf())->assertOk()->json('data.agency.emergency_phone'),
        'bandeja' => test()->getJson('/api/v1/inbox/conversations')->assertOk()->json('data.agency.emergency_phone'),
        'voucher' => withinTenant(tenantA(), fn () => app(AgencyLetterhead::class)->emergency()),
    ];
}

it('sin teléfono de emergencias se sigue mostrando el teléfono general de la agencia', function () {
    actingAsSeed('U01');
    mergeTenantSetting('general', ['phone' => '+51 84 222 333', 'emergency_phone' => null]);

    expect(array_values(f4sEmergencyShown()))->each->toBe('+51 84 222 333');
});

it('el administrador fija un teléfono de emergencias distinto, se guarda en E.164, se audita y sale en sitio, bandeja y voucher', function () {
    actingAsSeed('U01');
    mergeTenantSetting('general', ['phone' => '+51 84 222 333']);
    $general = f4sGeneral();

    $this->patchJson('/api/v1/settings/general', [...$general['values'], 'emergency_phone' => '987 654 321', 'lock_version' => $general['lock_version']])
        ->assertOk()->assertJsonPath('data.changed', ['emergency_phone']);

    expect(f4sGeneral()['values']['emergency_phone'])->toBe('+51987654321')
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Configuración', 'entity_id' => 'general.emergency_phone', 'action' => 'actualizar'])->exists()))->toBeTrue()
        ->and(array_values(f4sEmergencyShown()))->each->toBe('+51987654321');
});

it('vaciar el teléfono de emergencias vuelve al teléfono general', function () {
    actingAsSeed('U01');
    mergeTenantSetting('general', ['phone' => '+51 84 222 333', 'emergency_phone' => '+51987654321']);
    $general = f4sGeneral();

    $this->patchJson('/api/v1/settings/general', [...$general['values'], 'emergency_phone' => '', 'lock_version' => $general['lock_version']])->assertOk();

    expect(f4sGeneral()['values']['emergency_phone'])->toBeNull()
        ->and(f4sEmergencyShown()['sitio'])->toBe('+51 84 222 333');
});

it('rechaza un teléfono de emergencias con letras o con pocos dígitos', function (string $phone) {
    actingAsSeed('U01');
    $general = f4sGeneral();

    expect($this->patchJson('/api/v1/settings/general', [...$general['values'], 'emergency_phone' => $phone, 'lock_version' => $general['lock_version']]))->toBeApiError(422);
})->with(['coordinador', '12345', '+51 9876 abc']);

it('solo quien administra la configuración cambia el teléfono de emergencias', function () {
    actingAsSeed('U03');
    $general = withinTenant(tenantA(), fn () => (array) json_decode((string) DB::table('sys_settings')->where('section', 'general')->value('values'), true));

    expect($this->patchJson('/api/v1/settings/general', [...$general, 'emergency_phone' => '+51987654321']))->toBeApiError(403);
});
