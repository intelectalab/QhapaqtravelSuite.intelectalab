<?php

use App\Jobs\SendPlainMail;
use Illuminate\Cache\RateLimiter as Limiter;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Cache::setDefaultDriver('array');
    $this->app->instance(Limiter::class, new Limiter(Cache::store('array')));
    RateLimiter::clearResolvedInstance(Limiter::class);
    actingAsPlatform();
    $this->putJson('/api/v1/platform/settings/login-lockout', ['attempts' => 5, 'minutes' => 15, 'notify' => true])->assertOk();
});

function tandaDFailLogin(string $email)
{
    app('auth')->forgetGuards();
    test()->flushHeaders();

    return test()->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'ClaveEquivocada1']);
}

it('la agencia endurece el bloqueo, nunca lo afloja, y el cambio queda en su historial', function () {
    actingAsSeed('U01');

    $this->getJson('/api/v1/settings/security/lockout')->assertOk()->assertJsonPath('data.effective.attempts', 5)->assertJsonPath('data.agency', null);
    $this->putJson('/api/v1/settings/security/lockout', ['attempts' => 3, 'minutes' => 30])->assertOk()
        ->assertJsonPath('data.effective.attempts', 3)->assertJsonPath('data.effective.minutes', 30);

    expect($this->putJson('/api/v1/settings/security/lockout', ['attempts' => 8, 'minutes' => 30]))->toBeApiError(422, 'CFG-LOCK-01')
        ->and($this->putJson('/api/v1/settings/security/lockout', ['attempts' => 3, 'minutes' => 10]))->toBeApiError(422, 'CFG-LOCK-02')
        ->and(tandaDAudit(['entity' => 'Configuración', 'entity_id' => 'security.lockout_attempts']))->toBeTrue();

    $this->putJson('/api/v1/settings/security/lockout', ['attempts' => null, 'minutes' => null])->assertOk()->assertJsonPath('data.agency', null)->assertJsonPath('data.effective.attempts', 5);
});

it('con el bloqueo de la agencia la cuenta se bloquea antes y al dueño le llega un aviso por correo', function () {
    actingAsSeed('U01');
    $this->putJson('/api/v1/settings/security/lockout', ['attempts' => 3, 'minutes' => 30])->assertOk();
    Queue::fake();

    expect(tandaDFailLogin('lparedes@andeshorizonte.pe'))->toBeApiError(401)
        ->and(tandaDFailLogin('lparedes@andeshorizonte.pe'))->toBeApiError(401);
    $third = tandaDFailLogin('lparedes@andeshorizonte.pe');

    expect($third)->toBeApiError(429, 'ACCOUNT_LOCKED')->and($third->json('message'))->toContain('30 min');
    Queue::assertPushed(SendPlainMail::class, fn (SendPlainMail $mail): bool => $mail->to === 'lparedes@andeshorizonte.pe' && str_contains($mail->subject, 'bloqueada') && str_contains($mail->body, '30 minutos'));
    Queue::assertPushed(SendPlainMail::class, 1);
});

it('con el aviso apagado en la consola no se envía correo al bloquearse', function () {
    actingAsPlatform();
    $this->putJson('/api/v1/platform/settings/login-lockout', ['attempts' => 3, 'minutes' => 15, 'notify' => false])->assertOk();
    Queue::fake();

    foreach (range(1, 3) as $ignored) {
        tandaDFailLogin('lparedes@andeshorizonte.pe');
    }

    expect(tandaDFailLogin('lparedes@andeshorizonte.pe'))->toBeApiError(429, 'ACCOUNT_LOCKED');
    Queue::assertNotPushed(SendPlainMail::class);
    expect(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity_id', 'Aviso por correo al bloquearse')->exists())->toBeTrue();
});
