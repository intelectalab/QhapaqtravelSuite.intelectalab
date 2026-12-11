<?php

use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

function sesionConsoleUser(string $role): PlatformUser
{
    $user = platformUser()->replicate();
    $user->forceFill(['email' => $role.'-'.bin2hex(random_bytes(3)).'@kipucontrol.com', 'name' => 'Consola '.$role, 'role' => $role])->save();

    return $user;
}

function sesionLogin(PlatformUser $user): TestResponse
{
    return test()->postJson('/api/v1/platform/auth/login', ['email' => $user->email, 'password' => (string) config('demo.password')]);
}

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Cache::setDefaultDriver('array');
});

it('por defecto el equipo de la consola entra con código', function () {
    $soporte = sesionConsoleUser('soporte');

    sesionLogin($soporte)->assertOk()->assertJsonPath('data.mfa_required', true);
});

it('con el código solo para el Super Admin, Soporte entra sin código y el Super Admin sigue pidiéndolo', function () {
    actingAsPlatform();
    $this->putJson('/api/v1/platform/settings/mfa-policy', ['off' => false, 'mode' => 'obligatoria', 'roles' => ['tenant_admin'], 'console' => false])->assertOk()->assertJsonPath('data.console', false);
    expect(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity_id', 'Código para el equipo de la consola')->value('after_value'))->toBe('solo el Super Admin');
    app('auth')->forgetGuards();

    $soporte = sesionConsoleUser('soporte');
    $token = sesionLogin($soporte)->assertOk()->assertJsonPath('data.mfa_required', false)->json('data.token');
    app('auth')->forgetGuards();
    useToken($token);
    $this->getJson('/api/v1/platform/tenants')->assertOk();
    app('auth')->forgetGuards();

    sesionLogin(platformUser())->assertOk()->assertJsonPath('data.mfa_required', true);
});

it('guardar la política sin el campo del equipo conserva su valor', function () {
    actingAsPlatform();
    $this->putJson('/api/v1/platform/settings/mfa-policy', ['off' => false, 'mode' => 'obligatoria', 'roles' => ['tenant_admin'], 'console' => false])->assertOk();
    $this->putJson('/api/v1/platform/settings/mfa-policy', ['off' => true, 'mode' => 'obligatoria', 'roles' => ['tenant_admin']])->assertOk()->assertJsonPath('data.console', false)->assertJsonPath('data.off', true);
});
