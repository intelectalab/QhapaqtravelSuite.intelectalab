<?php

use Illuminate\Support\Facades\DB;

function askAccess(string $user, string $path): string
{
    actingAsSeed($user);

    return (string) test()->postJson('/api/v1/access-requests', ['path' => $path])->assertOk()->json('data.id');
}

function accessNotice(string $id, string $event): ?object
{
    return withinTenant(tenantA(), fn () => DB::table('notif_messages')->where('source_id', $id)->where('event_code', $event)->first());
}

it('el administrador ve la solicitud, le asigna un rol que abre la pantalla y la persona recibe el aviso', function () {
    $id = askAccess('U03', '/finanzas/cobros');
    actingAsSeed('U01');

    $row = collect($this->getJson('/api/v1/iam/access-requests')->assertOk()->json('data'))->firstWhere('id', $id);
    $roles = array_column($row['roles'], 'code');
    expect($row['status'])->toBe('pendiente')
        ->and($row['has_access'])->toBeFalse()
        ->and($row['user']['code'])->toBe(seedUser('U03')->code)
        ->and($roles)->toContain('finance')->not->toContain('sales')->not->toContain('guide')
        ->and(array_column($row['roles'], 'screens'))->toBe(collect($row['roles'])->pluck('screens')->sort()->values()->all());

    expect($this->postJson("/api/v1/iam/access-requests/{$id}/grant", [], critical()))->toBeApiError(422, 'ACCESS_NOT_GRANTED');
    expect($this->postJson("/api/v1/iam/access-requests/{$id}/grant", ['role' => 'sales'], critical()))->toBeApiError(422, 'ACCESS_ROLE_INVALID');
    $this->postJson("/api/v1/iam/access-requests/{$id}/grant", ['role' => 'finance'], critical())->assertOk()->assertJsonPath('data.status', 'atendida');

    expect(seedUser('U03')->fresh()->primaryRole()->name)->toBe('finance')
        ->and(accessNotice($id, 'acceso.atendida')?->recipient_user_id)->toBe((string) seedUser('U03')->getKey())
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('action', 'atender_solicitud')->where('entity_id', '/finanzas/cobros')->exists()))->toBeTrue();
    expect($this->postJson("/api/v1/iam/access-requests/{$id}/reject", ['reason' => 'Ya no hace falta'], critical()))->toBeApiError(409, 'ACCESS_REQUEST_RESOLVED');
});

it('rechazar exige un motivo, avisa a la persona y le permite volver a pedirlo', function () {
    $id = askAccess('U03', '/admin/usuarios');
    actingAsSeed('U01');

    expect($this->postJson("/api/v1/iam/access-requests/{$id}/reject", ['reason' => 'no'], critical()))->toBeApiError(422);
    $this->postJson("/api/v1/iam/access-requests/{$id}/reject", ['reason' => 'Lo gestiona solo administración'], critical())->assertOk();

    expect(accessNotice($id, 'acceso.rechazada')?->body_rendered)->toContain('Lo gestiona solo administración')
        ->and(askAccess('U03', '/admin/usuarios'))->not->toBe($id);
});

it('quien no gestiona usuarios no ve ni responde solicitudes, y otra agencia tampoco', function () {
    $id = askAccess('U03', '/admin/usuarios');

    expect($this->getJson('/api/v1/iam/access-requests'))->toBeApiError(403);
    expect($this->postJson("/api/v1/iam/access-requests/{$id}/grant", ['role' => 'tenant_admin'], critical()))->toBeApiError(403);
    expect(withinTenant(tenantB(), fn () => DB::table('iam_access_requests')->where('id', $id)->exists()))->toBeFalse();
});
