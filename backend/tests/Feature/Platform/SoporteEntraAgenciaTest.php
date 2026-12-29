<?php

use App\Domain\Iam\Models\AccessToken;
use App\Domain\Iam\Models\User;
use App\Domain\Platform\Actions\ConsoleUsers;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\SupportAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const SEA_REASON = 'La agencia pidió revisar una reserva que no cierra.';

function seaAdmin(): object
{
    return withinTenant(tenantA(), fn () => DB::table('iam_users as u')
        ->join('model_has_roles as mr', 'mr.model_id', '=', 'u.id')
        ->join('roles as r', 'r.id', '=', 'mr.role_id')
        ->where('r.name', 'tenant_admin')->where('u.status', 'activo')->whereNull('u.deleted_at')
        ->orderBy('u.code')->first(['u.id', 'u.code', 'u.name', 'u.last_login_at']));
}

function seaStart(): array
{
    actingAsPlatform();

    return test()->postJson('/api/v1/platform/tenants/TNT-0001/support-session', ['reason' => SEA_REASON])->assertCreated()->json('data');
}

function seaEnter(): array
{
    $data = seaStart();
    useToken($data['token']);

    return $data;
}

function seaSessions(): object
{
    return DB::connection('pgsql_platform')->table('platform_support_sessions')->where('tenant_id', tenantA()->getKey())->orderByDesc('started_at')->get();
}

function seaConsoleEvent(string $action): ?object
{
    return DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity', 'Tenant')->where('entity_id', 'TNT-0001')->where('action', $action)->latest('occurred_at')->first();
}

function seaAgencyEvent(string $action): ?object
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where('action', $action)->latest('occurred_at')->first());
}

it('entrega una sesión de 2 horas como administrador de la agencia y guarda el motivo', function () {
    $admin = seaAdmin();
    $data = seaStart();

    expect($data['tenant'])->toMatchArray(['code' => 'TNT-0001'])
        ->and($data['user']['code'])->toBe($admin->code)
        ->and($data['home'])->toBe('/dashboard')
        ->and(AccessToken::expiresAfter(0)->diffInMinutes($data['expires_at']))->toBeGreaterThan(118.0)->toBeLessThan(121.0);

    $row = seaSessions()->first();
    expect($row->reason)->toBe(SEA_REASON)
        ->and($row->platform_user_id)->toBe(platformUser()->getKey())
        ->and($row->as_user_id)->toBe($admin->id)
        ->and($row->ended_at)->toBeNull();
});

it('deja ver y modificar la agencia, sin pedir el código, y avisa en la sesión que es soporte', function () {
    $data = seaEnter();

    $this->getJson('/api/v1/me')->assertOk()
        ->assertJsonPath('data.tenant.code', 'TNT-0001')
        ->assertJsonPath('data.support.by', platformUser()->name)
        ->assertJsonPath('data.support.reason', SEA_REASON)
        ->assertJsonPath('data.support.expires_at', $data['expires_at']);
    $this->getJson('/api/v1/iam/users')->assertOk();
    $this->patchJson('/api/v1/me/preferences', ['theme' => 'dark'])->assertOk();
});

it('una sesión normal no se marca como soporte', function () {
    actingAsSeed(seaAdmin()->code);

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.support', null);
});

it('audita el ingreso en la consola y en la agencia', function () {
    $admin = seaAdmin();
    seaStart();

    $console = seaConsoleEvent('soporte_entro');
    expect($console->after_value)->toBe("{$admin->name} · ".SEA_REASON)
        ->and($console->is_critical)->toBeTrue()
        ->and($console->actor_id)->toBe(platformUser()->getKey());

    $agency = seaAgencyEvent('soporte_entro');
    expect($agency->after_value)->toBe("{$admin->name} · ".SEA_REASON)
        ->and($agency->actor_type)->toBe('platform_user');
});

it('lo que hace soporte queda a nombre de soporte y no del administrador', function () {
    $admin = seaAdmin();
    seaEnter();
    $this->deleteJson('/api/v1/me/support-session')->assertOk();

    $event = seaAgencyEvent('soporte_salio');
    expect($event->actor_type)->toBe('platform_user')
        ->and($event->actor_id)->toBe(platformUser()->getKey())
        ->and($event->actor_role)->toBe('Soporte ('.platformUser()->name.')')
        ->and(json_decode((string) $event->evidence, true)['support_as'])->toBe($admin->code);

    actingAsSeed($admin->code);
    $rows = collect($this->getJson('/api/v1/audit-events')->assertOk()->json('data'));
    expect($rows->firstWhere('action', 'soporte_salio')['actor'])->toBe('Soporte ('.platformUser()->name.')');
});

it('avisa en la campana a los administradores activos', function () {
    $admin = seaAdmin();
    seaStart();

    $notice = withinTenant(tenantA(), fn () => DB::table('notif_messages')->where('event_code', 'soporte.ingreso')->where('recipient_user_id', $admin->id)->first());
    expect($notice)->not->toBeNull()
        ->and($notice->body_rendered)->toContain(platformUser()->name)->toContain(SEA_REASON);
});

it('soporte no marca como leídos los avisos de la persona', function () {
    $admin = seaAdmin();
    seaEnter();

    $this->postJson('/api/v1/me/notifications/read-all')->assertOk()->assertJsonPath('data.marked', 0);

    $read = withinTenant(tenantA(), fn () => DB::table('notif_messages')->where('event_code', 'soporte.ingreso')->where('recipient_user_id', $admin->id)->value('read_at'));
    expect($read)->toBeNull();
});

it('no cambia el último ingreso ni permite quitar la verificación en dos pasos de la persona', function () {
    $admin = seaAdmin();
    seaEnter();

    $this->deleteJson('/api/v1/me/mfa')->assertForbidden()->assertJsonPath('code', 'SUPPORT_SESSION');
    expect(seaAdmin()->last_login_at)->toBe($admin->last_login_at);
});

it('al salir cierra el acceso, anota la hora y el token deja de servir', function () {
    $data = seaEnter();

    $this->deleteJson('/api/v1/me/support-session')->assertOk()->assertJsonPath('data.tenant_code', 'TNT-0001');

    expect(seaSessions()->first()->ended_at)->not->toBeNull()
        ->and(seaConsoleEvent('soporte_salio'))->not->toBeNull();
    useToken($data['token']);
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('cerrar sesión desde la agencia también cierra el acceso de soporte', function () {
    seaEnter();

    $this->postJson('/api/v1/auth/logout')->assertOk();

    expect(seaSessions()->first()->ended_at)->not->toBeNull();
});

it('una sesión normal no puede usar la salida de soporte', function () {
    actingAsSeed(seaAdmin()->code);

    $this->deleteJson('/api/v1/me/support-session')->assertNotFound();
});

function seaOpenAccess(): string
{
    $db = DB::connection('pgsql_platform');
    $operator = platformUser();
    $token = (string) Str::uuid7();
    $db->table('personal_access_tokens')->insert([
        'id' => $token, 'tenant_id' => tenantA()->getKey(), 'tokenable_type' => (new User)->getMorphClass(), 'tokenable_id' => seaAdmin()->id,
        'name' => SupportAccess::tokenName((string) $operator->getKey()), 'token' => hash('sha256', $token), 'abilities' => json_encode(['*', SupportAccess::ABILITY]),
        'experience' => 'backoffice', 'expires_at' => AccessToken::expiresAfter(60),
    ]);
    $db->table('platform_support_sessions')->insert([
        'tenant_id' => tenantA()->getKey(), 'platform_user_id' => $operator->getKey(), 'as_user_id' => seaAdmin()->id,
        'token_id' => $token, 'reason' => SEA_REASON, 'started_at' => AccessToken::expiresAfter(-60), 'expires_at' => AccessToken::expiresAfter(60),
    ]);

    return $token;
}

function seaIsClosed(string $token): bool
{
    $db = DB::connection('pgsql_platform');

    return ! $db->table('personal_access_tokens')->where('id', $token)->exists()
        && $db->table('platform_support_sessions')->where('token_id', $token)->value('ended_at') !== null;
}

it('volver a entrar cierra el acceso anterior de la misma persona', function () {
    $token = seaOpenAccess();
    seaStart();

    expect(seaIsClosed($token))->toBeTrue();
});

it('cerrar la sesión de la consola cierra sus accesos a las agencias', function () {
    $token = seaOpenAccess();
    actingAsPlatform();

    $this->postJson('/api/v1/platform/auth/logout')->assertOk();

    expect(seaIsClosed($token))->toBeTrue();
});

it('quitar el rol o desactivar a la persona cierra sus accesos a las agencias', function (string $change) {
    $token = seaOpenAccess();
    $operator = platformUser();
    $other = PlatformUser::query()->forceCreate(['name' => 'Otra Super Admin', 'email' => 'otra.sa@kipucontrol.com', 'password' => 'x', 'role' => 'super_admin', 'status' => 'activo']);

    $users = app(ConsoleUsers::class);
    $change === 'desactivar'
        ? $users->changeStatus((string) $operator->getKey(), false, $other)
        : $users->update((string) $operator->getKey(), ['role' => 'soporte'], $other);

    expect(seaIsClosed($token))->toBeTrue();
})->with(['desactivar', 'cambiar de rol']);

it('exige un motivo', function (?string $reason) {
    actingAsPlatform();

    $this->postJson('/api/v1/platform/tenants/TNT-0001/support-session', ['reason' => $reason])->assertUnprocessable();
    expect(seaSessions())->toHaveCount(0);
})->with([null, 'ver']);

it('no entra a una agencia suspendida', function () {
    DB::connection('pgsql_platform')->table('tenants')->where('code', 'TNT-0001')->update(['status' => 'suspendido', 'suspend_reason' => 'Prueba']);
    actingAsPlatform();

    $this->postJson('/api/v1/platform/tenants/TNT-0001/support-session', ['reason' => SEA_REASON])->assertConflict()->assertJsonPath('code', 'TEN-BR-14');
});

it('no entra si la agencia no tiene un administrador activo', function () {
    DB::connection('pgsql_platform')->table('iam_users')->where('tenant_id', tenantA()->getKey())->update(['status' => 'inactivo']);
    actingAsPlatform();

    $this->postJson('/api/v1/platform/tenants/TNT-0001/support-session', ['reason' => SEA_REASON])->assertUnprocessable()->assertJsonPath('code', 'TEN-BR-14');
});

it('responde 404 si la agencia no existe', function () {
    actingAsPlatform();

    $this->postJson('/api/v1/platform/tenants/TNT-9999/support-session', ['reason' => SEA_REASON])->assertNotFound();
});

it('solo entra el Super Admin', function (string $role) {
    actingAsPlatform();
    DB::connection('pgsql_platform')->table('platform_users')->where('id', platformUser()->getKey())->update(['role' => $role]);

    $this->postJson('/api/v1/platform/tenants/TNT-0001/support-session', ['reason' => SEA_REASON])->assertForbidden();
    expect(seaSessions())->toHaveCount(0);
})->with(['soporte', 'facturacion', 'contenidos']);

it('un administrador de agencia no puede abrir accesos de soporte', function () {
    actingAsSeed(seaAdmin()->code);

    $this->postJson('/api/v1/platform/tenants/TNT-0001/support-session', ['reason' => SEA_REASON])->assertStatus(403);
});
