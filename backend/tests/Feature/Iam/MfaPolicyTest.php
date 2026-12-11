<?php

use App\Domain\Iam\Support\MfaPolicy;
use App\Domain\Platform\Support\PlatformSettings;
use Illuminate\Support\Facades\DB;

function mfaPlatform(bool $off, string $mode = 'obligatoria', ?array $roles = null): void
{
    PlatformSettings::write(MfaPolicy::PLATFORM_KEY, ['off' => $off, 'mode' => $mode, 'roles' => $roles ?? ['tenant_admin', 'manager', 'finance', 'accounting']], null);
}

function mfaAsks(string $email): bool
{
    return (bool) loginAs($email)->assertOk()->json('data.mfa_required');
}

function mfaAgencyAudit(string $field): ?object
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Configuración')->where('entity_id', $field)->orderByDesc('occurred_at')->first(['before_value', 'after_value']));
}

it('sin configurar pide código a los roles de siempre y a quien lo activó por su cuenta', function () {
    expect(mfaAsks('mquispe@andeshorizonte.pe'))->toBeTrue()
        ->and(mfaAsks('lparedes@andeshorizonte.pe'))->toBeFalse()
        ->and(mfaAsks('dfernandez@andeshorizonte.pe'))->toBeTrue();
});

it('con «No pedir código a nadie» en la consola nadie de la agencia lo ingresa, ni quien lo activó', function () {
    mfaPlatform(true);

    $login = loginAs('mquispe@andeshorizonte.pe')->assertOk();

    expect($login->json('data.mfa_required'))->toBeFalse()
        ->and(mfaAsks('dfernandez@andeshorizonte.pe'))->toBeFalse();
    $this->withToken((string) $login->json('data.token'))->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.mfa_required', false);
});

it('la consola elige los roles que piden código para todas las agencias', function () {
    mfaPlatform(false, 'obligatoria', ['sales']);

    expect(mfaAsks('lparedes@andeshorizonte.pe'))->toBeTrue()
        ->and(mfaAsks('jmamani@andeshorizonte.pe'))->toBeFalse();

    actingAsSeed('U01');
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.mfa_required', false);
    $this->deleteJson('/api/v1/me/mfa')->assertNoContent();
});

it('el super admin guarda la política, la audita y rechaza guardar sin cambios', function () {
    actingAsPlatform();

    $saved = $this->putJson('/api/v1/platform/settings/mfa-policy', ['off' => false, 'mode' => 'agencia', 'roles' => ['tenant_admin', 'finance']])->assertOk();

    expect($saved->json('data.mode'))->toBe('agencia')
        ->and(collect($saved->json('data.roles'))->where('required', true)->pluck('code')->all())->toBe(['tenant_admin', 'finance'])
        ->and(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity_id', 'Roles que piden código')->value('after_value'))->toBe('Administración, Finanzas');
    expect($this->putJson('/api/v1/platform/settings/mfa-policy', ['off' => false, 'mode' => 'agencia', 'roles' => ['tenant_admin', 'finance']]))->toBeApiError(422, 'CFG-BR-01');
    $this->putJson('/api/v1/platform/settings/mfa-policy', ['off' => false, 'mode' => 'otra', 'roles' => ['customer']])->assertUnprocessable()->assertJsonValidationErrors(['mode', 'roles.0']);
    $this->getJson('/api/v1/platform/settings')->assertOk()->assertJsonPath('data.sections.mfa_policy.mode', 'agencia');
});

it('la agencia solo edita sus roles cuando la consola deja que cada agencia decida', function () {
    actingAsSeed('U01');

    $this->getJson('/api/v1/settings/security')->assertOk()->assertJsonPath('data.editable', false);
    expect($this->putJson('/api/v1/settings/security', ['off' => false, 'roles' => ['sales']]))->toBeApiError(409, 'CFG-MFA-01');

    mfaPlatform(true, 'agencia');
    expect($this->putJson('/api/v1/settings/security', ['off' => false, 'roles' => ['sales']]))->toBeApiError(409, 'CFG-MFA-01');
});

it('cada agencia decide qué roles piden código y queda en la auditoría', function () {
    mfaPlatform(false, 'agencia');
    actingAsSeed('U01');

    $view = $this->getJson('/api/v1/settings/security')->assertOk();
    $roles = collect($view->json('data.roles'))->keyBy('code');
    expect($view->json('data.editable'))->toBeTrue()
        ->and($view->json('data.configured'))->toBeFalse()
        ->and($roles['tenant_admin']['required'])->toBeTrue()
        ->and($roles['sales']['required'])->toBeFalse()
        ->and($roles['sales']['users'])->toBeGreaterThan(0)
        ->and($roles->keys())->not->toContain('customer');

    $saved = $this->putJson('/api/v1/settings/security', ['off' => false, 'roles' => ['sales', 'finance'], 'lock_version' => 0])->assertOk();
    expect(collect($saved->json('data.roles'))->where('required', true)->pluck('code')->sort()->values()->all())->toBe(['finance', 'sales'])
        ->and(mfaAgencyAudit('security.mfa_roles')->after_value)->toContain('Ventas');

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.mfa_required', false);
    expect(mfaAsks('lparedes@andeshorizonte.pe'))->toBeTrue()
        ->and(mfaAsks('jmamani@andeshorizonte.pe'))->toBeFalse();

    actingAsSeed('U01');
    expect($this->putJson('/api/v1/settings/security', ['off' => false, 'roles' => ['finance', 'sales']]))->toBeApiError(422, 'CFG-BR-01');
    expect($this->putJson('/api/v1/settings/security', ['off' => false, 'roles' => ['customer']]))->toBeApiError(422, 'CFG-MFA-02');
    $this->putJson('/api/v1/settings/security', ['off' => false, 'roles' => ['sales'], 'lock_version' => 99])->assertStatus(409);
});

it('la agencia puede no pedir código a nadie y volver a su lista de roles', function () {
    mfaPlatform(false, 'agencia');
    actingAsSeed('U01');
    $this->putJson('/api/v1/settings/security', ['off' => false, 'roles' => ['sales']])->assertOk();

    $off = $this->putJson('/api/v1/settings/security', ['off' => true, 'roles' => []])->assertOk();
    expect($off->json('data.off'))->toBeTrue()
        ->and(mfaAgencyAudit('security.mfa_off')->after_value)->toBe('no se pide a nadie')
        ->and(mfaAsks('mquispe@andeshorizonte.pe'))->toBeFalse()
        ->and(mfaAsks('lparedes@andeshorizonte.pe'))->toBeFalse();

    actingAsSeed('U01');
    $back = $this->putJson('/api/v1/settings/security', ['off' => false, 'roles' => ['sales']])->assertOk();
    expect($back->json('data.off'))->toBeFalse()
        ->and(mfaAsks('lparedes@andeshorizonte.pe'))->toBeTrue();
});

it('un usuario marcado «Exigir código» al invitarlo lo sigue usando aunque su rol no lo pida', function () {
    mfaPlatform(false, 'obligatoria', []);
    withinTenant(tenantA(), fn () => DB::table('iam_users')->where('email', 'jmamani@andeshorizonte.pe')->update(['mfa_required' => true]));

    expect(mfaAsks('jmamani@andeshorizonte.pe'))->toBeTrue()
        ->and(mfaAsks('mquispe@andeshorizonte.pe'))->toBeTrue()
        ->and(mfaAsks('rsalazar@andeshorizonte.pe'))->toBeTrue();

    mfaPlatform(true);
    expect(mfaAsks('jmamani@andeshorizonte.pe'))->toBeFalse();
});
