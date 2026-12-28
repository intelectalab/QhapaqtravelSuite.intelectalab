<?php

use App\Domain\Iam\Actions\ResetPassword;
use App\Domain\Platform\Models\PlatformUser;
use App\Jobs\SendPlainMail;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

const CONSOLA_CLAVE = 'RutaDeSierra2026';

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
});

function consolaPideEnlace(string $email): ?string
{
    test()->postJson('/api/v1/auth/password/forgot', ['email' => $email])->assertOk();
    $token = null;

    foreach (Queue::pushed(SendPlainMail::class) as $mail) {
        if ($mail->to === mb_strtolower($email) && preg_match('#/restablecer/(\w+)\?email=#', $mail->body, $match) === 1) {
            $token = $match[1];
        }
    }

    return $token;
}

function consolaCambia(string $email, string $token, string $password = CONSOLA_CLAVE)
{
    return test()->postJson('/api/v1/auth/password/reset', ['email' => $email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password]);
}

it('le envía el enlace al Super Admin desde la cuenta de la plataforma y lo deja en auditoría', function () {
    $user = platformUser();

    expect(consolaPideEnlace((string) $user->email))->not->toBeNull();

    Queue::assertPushed(SendPlainMail::class, fn (SendPlainMail $mail): bool => $mail->to === $user->email && $mail->agencyId === null && $mail->sender === null);
    expect(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity', 'Sesión de plataforma')->where('entity_id', $user->email)->where('action', 'solicitar_restablecimiento')->exists())->toBeTrue();
});

it('guarda la contraseña nueva, cierra las sesiones y conserva la verificación en dos pasos', function () {
    $user = platformUser();
    $secret = $user->mfa_secret;
    $user->tokens()->create(['tenant_id' => null, 'name' => 'plataforma', 'token' => hash('sha256', 'sesion-abierta'), 'abilities' => ['*'], 'experience' => 'platform', 'expires_at' => now()->addHour()]);

    consolaCambia((string) $user->email, (string) consolaPideEnlace((string) $user->email))->assertOk()->assertJsonPath('data.email', $user->email);

    $fresh = platformUser();
    expect(Hash::check(CONSOLA_CLAVE, (string) $fresh->password))->toBeTrue()
        ->and($fresh->mfa_secret)->toBe($secret)
        ->and($fresh->tokens()->count())->toBe(0);
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => CONSOLA_CLAVE])->assertOk()->assertJsonPath('data.realm', 'platform');
});

it('el enlace de la consola sirve una sola vez', function () {
    $email = (string) platformUser()->email;
    $token = (string) consolaPideEnlace($email);

    consolaCambia($email, $token)->assertOk();
    consolaCambia($email, $token)->assertStatus(422)->assertJsonPath('code', 'RESET_TOKEN_INVALID');
});

it('el enlace de la consola vence a los 60 minutos', function () {
    $email = (string) platformUser()->email;
    $token = (string) consolaPideEnlace($email);

    Carbon::setTestNow(now()->addMinutes(61));
    consolaCambia($email, $token)->assertStatus(422)->assertJsonPath('code', 'RESET_TOKEN_EXPIRED');
});

it('no envía enlace a un usuario de la consola que no está activo', function (string $status) {
    $user = platformUser();
    PlatformUser::query()->whereKey($user->getKey())->update(['status' => $status]);

    expect(consolaPideEnlace((string) $user->email))->toBeNull();
})->with(['inactivo', 'invitado']);

it('un enlace pedido antes de desactivar al usuario deja de servir', function () {
    $user = platformUser();
    $token = (string) consolaPideEnlace((string) $user->email);
    PlatformUser::query()->whereKey($user->getKey())->update(['status' => 'inactivo']);

    consolaCambia((string) $user->email, $token)->assertStatus(422)->assertJsonPath('code', 'RESET_TOKEN_INVALID');
    expect(platformUser()->password)->toBe($user->password);
});

it('con el mismo correo en la consola y en el sitio de una agencia cada enlace cambia solo su cuenta', function () {
    $console = platformUser();
    $email = (string) $console->email;
    $customer = DB::connection('pgsql_platform')->table('iam_users')->where('tenant_id', tenantA()->getKey())->whereNotNull('client_id')->whereNull('deleted_at')->where('status', 'activo')->first(['id', 'password']);
    DB::connection('pgsql_platform')->table('iam_users')->where('id', $customer->id)->update(['email' => $email]);
    $consoleToken = (string) consolaPideEnlace($email);
    app(ResetPassword::class)->forgot($email);
    $siteMail = Queue::pushed(SendPlainMail::class)->last();
    preg_match('#/restablecer/(\w+)\?email=#', $siteMail->body, $match);

    consolaCambia($email, $match[1], 'ClienteDeSierra2026')->assertOk();
    expect(platformUser()->password)->toBe($console->password)
        ->and(Hash::check('ClienteDeSierra2026', (string) DB::connection('pgsql_platform')->table('iam_users')->where('id', $customer->id)->value('password')))->toBeTrue();

    consolaCambia($email, $consoleToken)->assertOk();
    expect(Hash::check(CONSOLA_CLAVE, (string) platformUser()->password))->toBeTrue();
});
