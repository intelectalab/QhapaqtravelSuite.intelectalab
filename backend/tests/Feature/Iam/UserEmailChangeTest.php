<?php

use App\Jobs\SendPlainMail;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => $this->withoutMiddleware(ThrottleRequests::class));

function uecUser(string $code): object
{
    return DB::connection('pgsql_platform')->table('iam_users')->where('tenant_id', tenantA()->getKey())->where('code', $code)->first();
}

function uecAudit(string $code): ?object
{
    return DB::connection('pgsql_platform')->table('audit_events')->where('tenant_id', tenantA()->getKey())->where('entity', 'Usuario')->where('entity_id', $code)->where('action', 'cambio_correo')->latest('occurred_at')->first();
}

it('el administrador cambia el correo de alguien de su equipo, cierra sus sesiones, avisa a ambos correos y lo audita', function () {
    Queue::fake();
    actingAsSeed('U01');
    $before = uecUser('U03');
    $old = strtolower($before->email);

    $this->postJson('/api/v1/iam/users/U03/change-email', ['email' => ' Nuevo.Correo@AndesHorizonte.pe ', 'reason' => 'Cambió de dominio de correo.'])
        ->assertOk()->assertJsonPath('meta.sent', 'aviso');

    $audit = uecAudit('U03');
    expect(uecUser('U03')->email)->toBe('nuevo.correo@andeshorizonte.pe')
        ->and(DB::connection('pgsql_platform')->table('personal_access_tokens')->where('tokenable_id', $before->id)->count())->toBe(0)
        ->and($audit)->not->toBeNull()
        ->and($audit->is_critical)->toBeTrue()
        ->and($audit->before_value)->toBe($old)
        ->and($audit->after_value)->toBe('nuevo.correo@andeshorizonte.pe · Cambió de dominio de correo.');
    Queue::assertPushed(SendPlainMail::class, fn (SendPlainMail $job) => $job->to === 'nuevo.correo@andeshorizonte.pe');
    Queue::assertPushed(SendPlainMail::class, fn (SendPlainMail $job) => $job->to === $old);
});

it('a un invitado que no aceptó le anula la invitación y le manda una nueva al correo nuevo', function () {
    Queue::fake();
    actingAsSeed('U01');
    DB::connection('pgsql_platform')->table('iam_users')->where('id', uecUser('U03')->id)->update(['status' => 'pendiente']);

    $this->postJson('/api/v1/iam/users/U03/change-email', ['email' => 'invitado@andeshorizonte.pe', 'reason' => 'Correo mal escrito al invitar.'])
        ->assertOk()->assertJsonPath('meta.sent', 'invitacion');

    $open = DB::connection('pgsql_platform')->table('iam_user_invitations')->where('user_id', uecUser('U03')->id)->whereNull('accepted_at')->where('expires_at', '>', now())->count();
    expect($open)->toBe(1);
    Queue::assertPushed(SendPlainMail::class, fn (SendPlainMail $job) => $job->to === 'invitado@andeshorizonte.pe' && str_contains($job->body, '/invitacion/'));
    Queue::assertPushed(SendPlainMail::class, 1);
});

it('si el correo era el de la agencia o el de facturación, también se actualizan', function () {
    Queue::fake();
    actingAsSeed('U01');
    $old = uecUser('U03')->email;
    DB::connection('pgsql_platform')->table('tenants')->where('id', tenantA()->getKey())->update(['admin_email' => $old]);
    DB::connection('pgsql_platform')->table('subscriptions')->where('tenant_id', tenantA()->getKey())->update(['billing_email' => strtoupper($old)]);

    $this->postJson('/api/v1/iam/users/U03/change-email', ['email' => 'direccion@andeshorizonte.pe', 'reason' => 'Nuevo correo de la dirección.'])->assertOk();

    expect(DB::connection('pgsql_platform')->table('tenants')->where('id', tenantA()->getKey())->value('admin_email'))->toBe('direccion@andeshorizonte.pe')
        ->and(DB::connection('pgsql_platform')->table('subscriptions')->where('tenant_id', tenantA()->getKey())->pluck('billing_email')->unique()->all())->toBe(['direccion@andeshorizonte.pe']);
});

it('nadie cambia su propio correo (USR-BR-12)', function () {
    actingAsSeed('U01');

    expect($this->postJson('/api/v1/iam/users/U01/change-email', ['email' => 'yo@andeshorizonte.pe', 'reason' => 'Quiero otro correo.']))->toBeApiError(403, 'USR-BR-12');
});

it('rechaza el mismo correo y uno que ya usa otro usuario de la plataforma', function () {
    actingAsSeed('U01');
    $same = uecUser('U03')->email;
    $taken = uecUser('U04')->email;

    expect($this->postJson('/api/v1/iam/users/U03/change-email', ['email' => strtoupper($same), 'reason' => 'Mismo correo.']))->toBeApiError(422, 'USR-BR-12')
        ->and($this->postJson('/api/v1/iam/users/U03/change-email', ['email' => $taken, 'reason' => 'Correo de otro.']))->toBeApiError(422, 'USR-BR-01');
});

it('editar sigue sin aceptar el correo', function () {
    actingAsSeed('U01');

    $this->patchJson('/api/v1/iam/users/U03', ['name' => 'X', 'role' => 'sales', 'sede_id' => uecUser('U03')->sede_id, 'email' => 'otro@andeshorizonte.pe'], critical())
        ->assertStatus(422)->assertJsonValidationErrors('email');
});

it('solo quien administra usuarios cambia correos y no alcanza a otra agencia', function () {
    actingAsSeed('U02');
    expect($this->postJson('/api/v1/iam/users/U03/change-email', ['email' => 'x@andeshorizonte.pe', 'reason' => 'Sin permiso.']))->toBeApiError(403);

    actingAsSeed('U01');
    expect($this->postJson('/api/v1/iam/users/U999/change-email', ['email' => 'x@andeshorizonte.pe', 'reason' => 'No existe.']))->toBeApiError(404);
});
