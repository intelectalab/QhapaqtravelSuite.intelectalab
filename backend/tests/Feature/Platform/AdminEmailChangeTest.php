<?php

use App\Jobs\SendPlainMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

function aecTenant(string $code = 'TNT-0002'): object
{
    return DB::connection('pgsql_platform')->table('tenants')->where('code', $code)->first();
}

function aecAdmin(string $code = 'TNT-0002'): object
{
    return DB::connection('pgsql_platform')->table('iam_users as u')
        ->join('model_has_roles as mr', 'mr.model_id', '=', 'u.id')
        ->join('roles as r', 'r.id', '=', 'mr.role_id')
        ->where('u.tenant_id', aecTenant($code)->id)->where('r.name', 'tenant_admin')->whereNull('u.deleted_at')
        ->orderBy('u.code')->first(['u.id', 'u.code', 'u.email', 'u.status']);
}

function aecUrl(object $admin, string $tenant = 'TNT-0002'): string
{
    return "/api/v1/platform/tenants/{$tenant}/admins/{$admin->code}/change-email";
}

function aecUser(string $id): object
{
    return DB::connection('pgsql_platform')->table('iam_users')->where('id', $id)->first();
}

it('cambia el correo de un administrador que ya ingresa, cierra sus sesiones, avisa a ambos correos y lo audita', function () {
    Queue::fake();
    actingAsPlatform();
    $admin = aecAdmin();
    DB::connection('pgsql_platform')->table('iam_users')->where('id', $admin->id)->update(['status' => 'activo']);
    DB::connection('pgsql_platform')->table('tenants')->where('code', 'TNT-0002')->update(['admin_email' => $admin->email]);
    $old = strtolower($admin->email);

    $this->postJson(aecUrl($admin), ['email' => '  Nueva.Admin@Selva.PE ', 'reason' => 'La administradora cambió de dominio.'])
        ->assertOk()->assertJsonPath('meta.sent', 'aviso')->assertJsonPath('data.admin_email', 'nueva.admin@selva.pe');

    expect(aecUser($admin->id)->email)->toBe('nueva.admin@selva.pe')
        ->and(aecTenant()->admin_email)->toBe('nueva.admin@selva.pe')
        ->and(DB::connection('pgsql_platform')->table('personal_access_tokens')->where('tokenable_id', $admin->id)->count())->toBe(0);

    $event = DB::connection('pgsql_platform')->table('audit_events')->where('entity', 'Tenant')->where('entity_id', 'TNT-0002')->where('action', 'cambio_correo_admin')->latest('occurred_at')->first();
    expect($event)->not->toBeNull()
        ->and($event->is_critical)->toBeTrue()
        ->and($event->before_value)->toContain($old)
        ->and($event->after_value)->toBe('nueva.admin@selva.pe · La administradora cambió de dominio.');

    Queue::assertPushed(SendPlainMail::class, fn (SendPlainMail $job) => $job->to === 'nueva.admin@selva.pe' && str_contains($job->subject, 'Cambio del correo de acceso'));
    Queue::assertPushed(SendPlainMail::class, fn (SendPlainMail $job) => $job->to === $old);
});

it('si el administrador nunca aceptó su invitación, anula la anterior y la envía al correo nuevo', function () {
    Queue::fake();
    actingAsPlatform();
    $admin = aecAdmin();
    DB::connection('pgsql_platform')->table('iam_users')->where('id', $admin->id)->update(['status' => 'pendiente']);
    $before = DB::connection('pgsql_platform')->table('iam_user_invitations')->where('user_id', $admin->id)->whereNull('accepted_at')->where('expires_at', '>', now())->count();

    $this->postJson(aecUrl($admin), ['email' => 'invitada@selva.pe', 'reason' => 'Correo mal escrito en el alta.'])
        ->assertOk()->assertJsonPath('meta.sent', 'invitacion');

    $open = DB::connection('pgsql_platform')->table('iam_user_invitations')->where('user_id', $admin->id)->whereNull('accepted_at')->where('expires_at', '>', now())->get();
    expect($open)->toHaveCount(1)
        ->and($before)->toBeLessThanOrEqual(1);
    Queue::assertPushed(SendPlainMail::class, fn (SendPlainMail $job) => $job->to === 'invitada@selva.pe' && str_contains($job->body, '/invitacion/'));
    Queue::assertPushed(SendPlainMail::class, 1);
});

it('rechaza un correo que ya usa otro usuario de la plataforma (TEN-BR-03)', function () {
    actingAsPlatform();
    $taken = aecAdmin('TNT-0001')->email;

    $this->postJson(aecUrl(aecAdmin()), ['email' => strtoupper($taken), 'reason' => 'Prueba de correo repetido.'])->assertStatus(422)->assertJsonPath('code', 'TEN-BR-03');
});

it('rechaza el mismo correo que ya tiene (TEN-BR-13)', function () {
    actingAsPlatform();
    $admin = aecAdmin();

    $this->postJson(aecUrl($admin), ['email' => strtoupper($admin->email), 'reason' => 'Prueba de correo igual.'])->assertStatus(422)->assertJsonPath('code', 'TEN-BR-13');
});

it('exige un correo válido y un motivo', function (array $body, string $field) {
    actingAsPlatform();

    $this->postJson(aecUrl(aecAdmin()), $body)->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    'sin arroba' => [['email' => 'sin-arroba', 'reason' => 'Motivo suficiente.'], 'email'],
    'sin motivo' => [['email' => 'otro@selva.pe'], 'reason'],
    'motivo corto' => [['email' => 'otro@selva.pe', 'reason' => 'ok'], 'reason'],
]);

it('no cambia usuarios que no son administradores de esa agencia', function () {
    actingAsPlatform();
    $seller = DB::connection('pgsql_platform')->table('iam_users as u')
        ->join('model_has_roles as mr', 'mr.model_id', '=', 'u.id')
        ->join('roles as r', 'r.id', '=', 'mr.role_id')
        ->where('u.tenant_id', aecTenant('TNT-0001')->id)->where('r.name', '<>', 'tenant_admin')->whereNull('u.deleted_at')
        ->orderBy('u.code')->first(['u.code']);

    $this->postJson(aecUrl($seller, 'TNT-0001'), ['email' => 'otro@andes.pe', 'reason' => 'No es administrador.'])->assertNotFound();
    $this->postJson(aecUrl((object) ['code' => 'U999']), ['email' => 'otro@selva.pe', 'reason' => 'No existe en la agencia.'])->assertNotFound();
});
