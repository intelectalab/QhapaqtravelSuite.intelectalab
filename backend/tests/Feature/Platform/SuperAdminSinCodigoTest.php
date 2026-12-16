<?php

use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

function sinCodigoPassword(): string
{
    preg_match('/\|\s+\S+@\S+\s+\|\s+(\S+)\s+\|/', Artisan::output(), $match);

    return $match[1] ?? '';
}

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Cache::setDefaultDriver('array');
});

it('crea un Super Admin sin código que entra solo con correo y contraseña', function () {
    $email = 'sincodigo-'.bin2hex(random_bytes(3)).'@kipucontrol.com';

    expect(Artisan::call('consola:super-admin', ['correo' => $email, 'nombre' => 'Super Admin sin código', '--sin-codigo' => true]))->toBe(0);
    $password = sinCodigoPassword();
    $user = PlatformUser::query()->where('email', $email)->firstOrFail();
    expect($user->roleName())->toBe(PlatformUser::SUPER_ADMIN)->and($user->isMfaExempt())->toBeTrue()->and($user->status)->toBe('activo');

    $token = $this->postJson('/api/v1/platform/auth/login', ['email' => $email, 'password' => $password])
        ->assertOk()->assertJsonPath('data.mfa_required', false)->json('data.token');
    app('auth')->forgetGuards();
    useToken($token);
    $this->getJson('/api/v1/platform/tenants')->assertOk();

    expect(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity_id', $email)->where('action', 'login')->value('after_value'))->toBe('Sin código (cuenta exenta)');
});

it('los demás Super Admin siguen pidiendo código y la excepción se puede quitar', function () {
    $this->postJson('/api/v1/platform/auth/login', ['email' => platformUser()->email, 'password' => (string) config('demo.password')])
        ->assertOk()->assertJsonPath('data.mfa_required', true);

    $email = 'quitar-'.bin2hex(random_bytes(3)).'@kipucontrol.com';
    Artisan::call('consola:super-admin', ['correo' => $email, 'nombre' => 'Temporal', '--sin-codigo' => true]);
    $password = sinCodigoPassword();

    expect(Artisan::call('consola:super-admin', ['correo' => $email, 'nombre' => 'Temporal', '--con-codigo' => true]))->toBe(0);
    $this->postJson('/api/v1/platform/auth/login', ['email' => $email, 'password' => $password])
        ->assertOk()->assertJsonPath('data.mfa_required', true);
    expect(Artisan::call('consola:super-admin', ['correo' => $email, 'nombre' => 'Temporal']))->toBe(1);
});

it('la lista de usuarios de la consola muestra la excepción', function () {
    $email = 'lista-'.bin2hex(random_bytes(3)).'@kipucontrol.com';
    Artisan::call('consola:super-admin', ['correo' => $email, 'nombre' => 'Visible', '--sin-codigo' => true]);
    actingAsPlatform();

    $row = collect($this->getJson('/api/v1/platform/console-users')->assertOk()->json('data.users'))->firstWhere('email', $email);
    expect($row['mfa_exempt'])->toBeTrue();
});

it('crea un usuario activo en una agencia sin enviar invitación', function () {
    $email = 'agencia-'.bin2hex(random_bytes(3)).'@kipucontrol.com';

    expect(Artisan::call('agencia:usuario', ['subdominio' => 'andes', 'correo' => $email, 'nombre' => 'Usuario de servidor', 'rol' => 'tenant_admin']))->toBe(0);
    $password = sinCodigoPassword();
    $andes = (string) DB::connection('pgsql_platform')->table('tenants')->where('subdomain', 'andes')->value('id');
    $row = app(TenantDatabase::class)->run($andes, fn () => DB::table('iam_users')->where('email', $email)->first(['id', 'status', 'password', 'mfa_required']));
    expect($row->status)->toBe('activo')->and(Hash::check($password, (string) $row->password))->toBeTrue()->and($row->mfa_required)->toBeFalse();
    expect(app(TenantDatabase::class)->run($andes, fn () => DB::table('iam_user_invitations')->where('user_id', $row->id)->exists()))->toBeFalse();
    expect(app(TenantDatabase::class)->run($andes, fn () => DB::table('model_has_roles as m')->join('roles as r', 'r.id', '=', 'm.role_id')->where('m.model_id', $row->id)->value('r.name')))->toBe('tenant_admin');

    expect(Artisan::call('agencia:usuario', ['subdominio' => 'andes', 'correo' => $email, 'nombre' => 'Repetido']))->toBe(1);
    expect(Artisan::call('agencia:usuario', ['subdominio' => 'no-existe', 'correo' => 'x-'.$email, 'nombre' => 'Nadie']))->toBe(1);
});
