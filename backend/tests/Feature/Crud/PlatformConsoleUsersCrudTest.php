<?php

use App\Domain\Platform\Models\PlatformUser;
use App\Jobs\SendPlainMail;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Cache::setDefaultDriver('array');
});

function consoleInvite(string $email = 'blog@kipucontrol.com', string $role = 'contenidos'): array
{
    Queue::fake();
    actingAsPlatform();
    $user = test()->postJson('/api/v1/platform/console-users', ['name' => 'Valeria Quispe', 'email' => $email, 'role' => $role])->assertCreated()->json('data');
    $token = null;
    Queue::assertPushed(SendPlainMail::class, function (SendPlainMail $mail) use ($email, &$token): bool {
        if ($mail->to !== $email || preg_match('#/invitacion/consola/([A-Za-z0-9]+)#', $mail->body, $match) !== 1) {
            return false;
        }
        $token = $match[1];

        return true;
    });

    return [$user, (string) $token];
}

function consoleInvitationBody(string $email): string
{
    $body = '';
    Queue::assertPushed(SendPlainMail::class, function (SendPlainMail $mail) use ($email, &$body): bool {
        $body = $mail->body;

        return $mail->to === $email;
    });

    return $body;
}

it('el correo de invitación solo menciona la aplicación de autenticación si a esa persona se le pedirá el código', function () {
    consoleInvite('con-codigo@kipucontrol.com');
    expect(consoleInvitationBody('con-codigo@kipucontrol.com'))->toContain('Google Authenticator')->not->toContain('solo necesitarás tu correo');

    test()->putJson('/api/v1/platform/settings/mfa-policy', ['off' => false, 'mode' => 'obligatoria', 'roles' => ['tenant_admin'], 'console' => false])->assertOk();
    consoleInvite('sin-codigo@kipucontrol.com');
    expect(consoleInvitationBody('sin-codigo@kipucontrol.com'))->toContain('solo necesitarás tu correo y la contraseña que crees')->not->toContain('Authenticator');

    consoleInvite('jefe@kipucontrol.com', 'super_admin');
    expect(consoleInvitationBody('jefe@kipucontrol.com'))->toContain('Google Authenticator');
});

it('invita a un Super Admin con «Entrar sin código», entra solo con su contraseña y luego se le vuelve a pedir el código', function () {
    Queue::fake();
    actingAsPlatform();
    $user = $this->postJson('/api/v1/platform/console-users', ['name' => 'Jefe Quispe', 'email' => 'jefe@kipucontrol.com', 'role' => 'super_admin', 'mfa_exempt' => true])->assertCreated()->assertJsonPath('data.mfa_exempt', true)->json('data');
    $body = consoleInvitationBody('jefe@kipucontrol.com');
    expect($body)->toContain('solo necesitarás tu correo')->not->toContain('Authenticator');
    preg_match('#/invitacion/consola/([A-Za-z0-9]+)#', $body, $match);

    app('auth')->forgetGuards();
    $this->flushHeaders();
    $this->postJson("/api/v1/platform/auth/invitations/{$match[1]}/accept", ['password' => 'ClaveJefe2026', 'password_confirmation' => 'ClaveJefe2026'])->assertOk();
    $this->postJson('/api/v1/auth/login', ['email' => 'jefe@kipucontrol.com', 'password' => 'ClaveJefe2026'])->assertOk()->assertJsonPath('data.mfa_required', false);

    app('auth')->forgetGuards();
    actingAsPlatform();
    $this->patchJson("/api/v1/platform/console-users/{$user['id']}", ['mfa_exempt' => false])->assertOk()->assertJsonPath('data.mfa_exempt', false);
    expect(consoleAudit('jefe@kipucontrol.com', 'exigir_codigo'))->toBeTrue()->and(consoleAudit('jefe@kipucontrol.com', 'editar'))->toBeFalse();
    expect($this->patchJson("/api/v1/platform/console-users/{$user['id']}", ['mfa_exempt' => false]))->toBeApiError(422, 'CFG-BR-01');

    app('auth')->forgetGuards();
    $this->flushHeaders();
    $this->postJson('/api/v1/auth/login', ['email' => 'jefe@kipucontrol.com', 'password' => 'ClaveJefe2026'])->assertOk()->assertJsonPath('data.mfa_required', true);
});

function consoleActivate(string $token, string $email): string
{
    app('auth')->forgetGuards();
    test()->flushHeaders();
    test()->postJson("/api/v1/platform/auth/invitations/{$token}/accept", ['password' => 'ClaveBlog2026', 'password_confirmation' => 'ClaveBlog2026'])->assertOk();
    $login = test()->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'ClaveBlog2026'])->assertOk();
    expect($login->json('data.mfa_enrolled'))->toBeFalse()->and($login->json('data.home'))->toBe('/plataforma/blog');
    useToken($login->json('data.token'));
    $secret = test()->postJson('/api/v1/platform/me/mfa/enroll')->assertOk()->json('data.secret');
    test()->postJson('/api/v1/platform/me/mfa/confirm', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertOk()->assertJsonPath('data.home', '/plataforma/blog');

    return (string) $login->json('data.token');
}

function consoleAudit(string $email, string $action): bool
{
    return DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity', 'Usuario de la consola')->where('entity_id', $email)->where('action', $action)->exists();
}

it('invita a un usuario de contenidos, que activa su cuenta, configura el código y entra solo al blog', function () {
    [$user, $token] = consoleInvite();
    expect($user['status'])->toBe('invitado')->and($user['role_label'])->toBe('Contenidos del blog')->and($user['invitation_expires_at'])->not->toBeNull()
        ->and(consoleAudit('blog@kipucontrol.com', 'invitar'))->toBeTrue();

    $this->getJson("/api/v1/platform/auth/invitations/{$token}")->assertOk()->assertJsonPath('data.role_label', 'Contenidos del blog');
    consoleActivate($token, 'blog@kipucontrol.com');

    $me = $this->getJson('/api/v1/platform/me')->assertOk()->json('data');
    expect($me['role'])->toBe('contenidos')->and($me['permissions'])->toBe(['platform.blog.manage'])
        ->and($me['console_access']['screens']['/plataforma'])->toBeFalse()
        ->and($me['console_access']['screens']['/plataforma/blog'])->toBeTrue();

    $this->getJson('/api/v1/platform/landing/posts')->assertOk();
    $this->getJson('/api/v1/platform/showcase/posts')->assertOk();
    expect($this->getJson('/api/v1/platform/showcase/moderation'))->toBeApiError(403);
    $this->getJson('/api/v1/platform/landing/comments')->assertOk();
    $this->getJson('/api/v1/platform/notifications')->assertOk()->assertJsonPath('meta.unread_count', 0);

    expect($this->getJson('/api/v1/platform/tenants'))->toBeApiError(403)
        ->and($this->getJson('/api/v1/platform/settings'))->toBeApiError(403)
        ->and($this->putJson('/api/v1/platform/branding', ['brand' => '#000000', 'accent' => '#000000', 'menu' => '#000000', 'tile_variant' => 'plana']))->toBeApiError(403)
        ->and($this->getJson('/api/v1/platform/landing/popups'))->toBeApiError(403)
        ->and($this->getJson('/api/v1/platform/console-users'))->toBeApiError(403);
    expect($this->getJson('/api/v1/platform/invoices')->json('required_permissions'))->toBe(['admin.tenant.manage', 'platform.billing']);
});

it('la invitación no se reutiliza ni sirve para un correo que ya entra a una agencia o a la consola', function () {
    [, $token] = consoleInvite();
    expect($this->postJson('/api/v1/platform/console-users', ['name' => 'Otra persona', 'email' => 'BLOG@kipucontrol.com', 'role' => 'contenidos']))->toBeApiError(409, 'EMAIL_TAKEN');
    $agencyEmail = DB::connection('pgsql_platform')->table('iam_users')->value('email');
    expect($this->postJson('/api/v1/platform/console-users', ['name' => 'Otra persona', 'email' => $agencyEmail, 'role' => 'contenidos']))->toBeApiError(409, 'EMAIL_IN_AGENCY')
        ->and($this->postJson('/api/v1/platform/console-users', ['name' => 'Otra persona', 'email' => 'nuevo@kipucontrol.com', 'role' => 'auditor']))->toBeApiError(422);

    consoleActivate($token, 'blog@kipucontrol.com');
    expect($this->postJson("/api/v1/platform/auth/invitations/{$token}/accept", ['password' => 'OtraClave2026', 'password_confirmation' => 'OtraClave2026']))->toBeApiError(409, 'INVITATION_USED')
        ->and($this->postJson('/api/v1/platform/me/mfa/enroll'))->toBeApiError(409, 'MFA_ALREADY_ENROLLED');
});

it('edita el rol, desactiva, reactiva, reenvía la invitación y reinicia el código, con sus límites', function () {
    [$user] = consoleInvite('editora@kipucontrol.com');
    $me = platformUser();

    $this->postJson("/api/v1/platform/console-users/{$user['id']}/resend-invitation")->assertOk();
    expect(DB::connection('pgsql_platform')->table('platform_user_invitations')->where('user_id', $user['id'])->where('expires_at', '>', now())->count())->toBe(1)
        ->and(consoleAudit('editora@kipucontrol.com', 'reenviar_invitacion'))->toBeTrue();

    $this->patchJson("/api/v1/platform/console-users/{$user['id']}", ['role' => 'super_admin'])->assertOk()->assertJsonPath('data.role', 'super_admin');
    expect($this->patchJson("/api/v1/platform/console-users/{$user['id']}", ['role' => 'super_admin']))->toBeApiError(422, 'CFG-BR-01')
        ->and($this->patchJson("/api/v1/platform/console-users/{$me->getKey()}", ['role' => 'contenidos']))->toBeApiError(409, 'SELF_CHANGE')
        ->and($this->postJson("/api/v1/platform/console-users/{$me->getKey()}/deactivate"))->toBeApiError(409, 'SELF_CHANGE');

    $this->postJson("/api/v1/platform/console-users/{$user['id']}/deactivate")->assertOk()->assertJsonPath('data.status', 'inactivo');
    expect($this->postJson("/api/v1/platform/console-users/{$user['id']}/resend-invitation"))->toBeApiError(409, 'INVALID_TRANSITION');
    $this->postJson("/api/v1/platform/console-users/{$user['id']}/reactivate")->assertOk()->assertJsonPath('data.status', 'invitado');

    PlatformUser::query()->whereKey($user['id'])->update(['status' => 'activo', 'mfa_secret' => encrypt('JBSWY3DPEHPK3PXP', false)]);
    $this->postJson("/api/v1/platform/console-users/{$user['id']}/reset-mfa")->assertOk()->assertJsonPath('data.has_mfa', false);
    expect(consoleAudit('editora@kipucontrol.com', 'reiniciar_mfa'))->toBeTrue()
        ->and($this->postJson("/api/v1/platform/console-users/{$user['id']}/reset-mfa"))->toBeApiError(409, 'MFA_NOT_ENROLLED');

    $list = $this->getJson('/api/v1/platform/console-users')->assertOk()->json('data');
    expect(collect($list['users'])->firstWhere('is_me', true)['email'])->toBe($me->email)->and(collect($list['roles'])->pluck('code')->all())->toBe(['super_admin', 'contenidos', 'soporte', 'facturacion']);
});

it('un Super Admin puede quitarle el rol a otro, pero nunca a sí mismo, así que siempre queda uno', function () {
    actingAsPlatform();
    $second = PlatformUser::query()->forceCreate(['name' => 'Segunda Superadmin', 'email' => 'segunda@kipucontrol.com', 'password' => 'Clave-Segura-2026', 'mfa_secret' => 'JBSWY3DPEHPK3PXP', 'status' => 'activo', 'role' => 'super_admin']);

    $this->patchJson("/api/v1/platform/console-users/{$second->getKey()}", ['role' => 'contenidos'])->assertOk()->assertJsonPath('data.role_label', 'Contenidos del blog');
    $this->postJson("/api/v1/platform/console-users/{$second->getKey()}/deactivate")->assertOk();
    expect($second->fresh()?->tokens()->count())->toBe(0)
        ->and(platformUser()->fresh()?->hasPlatformPermission('admin.tenant.manage'))->toBeTrue()
        ->and($second->fresh()?->hasPlatformPermission('platform.blog.manage'))->toBeFalse();
});
