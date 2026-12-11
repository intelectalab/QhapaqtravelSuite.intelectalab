<?php

use App\Domain\Iam\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

function tandaG4Sin(string $code, array $permissions): User
{
    $user = seedUser($code);
    withinTenant(tenantA(), function () use ($user, $permissions): void {
        foreach ($user->roles as $role) {
            foreach ($permissions as $permission) {
                $role->revokePermissionTo($permission);
            }
        }
    });
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return actingAsUser(seedUser($code), tenantA());
}

function tandaG4Publicado(): object
{
    return withinTenant(tenantA(), fn () => DB::table('cms_contents')->whereNull('deleted_at')->where('status', 'publicado')->orderBy('code')->first());
}

it('los cuatro permisos del kit están en el catálogo y vienen asignados a Administración y Gerencia', function () {
    $held = withinTenant(tenantA(), fn () => DB::table('role_has_permissions as rp')
        ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
        ->join('roles as r', 'r.id', '=', 'rp.role_id')
        ->where('r.tenant_id', tenantA()->getKey())
        ->whereIn('p.name', ['quotes.reassign', 'reservations.reassign', 'reservations.approve_changes', 'channels.cms.edit'])
        ->get(['p.name', 'r.name as role'])
        ->groupBy('name')
        ->map(fn ($rows) => $rows->pluck('role')->sort()->values()->all())
        ->all());

    expect($held)->toHaveKeys(['quotes.reassign', 'reservations.reassign', 'reservations.approve_changes', 'channels.cms.edit'])
        ->and($held['quotes.reassign'])->toBe(['manager', 'tenant_admin'])
        ->and($held['reservations.reassign'])->toBe(['manager', 'tenant_admin'])
        ->and($held['reservations.approve_changes'])->toBe(['manager', 'tenant_admin'])
        ->and($held['channels.cms.edit'])->toBe(['manager', 'tenant_admin']);
});

it('reasignar una cotización pide quotes.reassign aunque el rol conserve crm.records.reassign', function () {
    $target = seedUser('U04')->id;
    tandaG4Sin('U02', ['quotes.reassign']);

    $response = $this->postJson('/api/v1/quotes/COT-2026-00189/reassign', ['owner_id' => $target], critical((int) rowOf('quote_quotes', 'COT-2026-00189')->lock_version));

    expect($response)->toBeApiError(403)
        ->and($response->json('required_permissions'))->toBe(['quotes.reassign']);
    $this->getJson('/api/v1/quotes/COT-2026-00189')->assertOk()->assertJsonPath('data.can.reassign', false);
});

it('reasignar una reserva pide reservations.reassign', function () {
    $target = seedUser('U04')->id;
    tandaG4Sin('U01', ['reservations.reassign']);

    $response = $this->postJson('/api/v1/reservations/RES-2026-000347/reassign', ['owner_id' => $target], critical(reservationLock('RES-2026-000347')));

    expect($response)->toBeApiError(403)
        ->and($response->json('required_permissions'))->toBe(['reservations.reassign']);
});

it('aprobar o rechazar una modificación de reserva pide reservations.approve_changes aunque tenga quotes.approve_internal', function () {
    tandaG4Sin('U02', ['reservations.approve_changes']);
    $change = (string) Str::uuid();

    $approve = $this->postJson("/api/v1/reservations/RES-2026-000349/changes/{$change}/approve", [], critical(reservationLock('RES-2026-000349')));
    $reject = $this->postJson("/api/v1/reservations/RES-2026-000349/changes/{$change}/reject", ['note' => 'No procede'], critical(reservationLock('RES-2026-000349')));

    expect($approve)->toBeApiError(403)
        ->and($approve->json('required_permissions'))->toBe(['reservations.approve_changes'])
        ->and($reject)->toBeApiError(403)
        ->and($reject->json('required_permissions'))->toBe(['reservations.approve_changes']);
    $this->getJson('/api/v1/reservations/RES-2026-000349')->assertOk()->assertJsonPath('data.can.approve_changes', false);
});

it('con solo channels.cms.edit se crea y se envía a revisión, pero aprobar, archivar o tocar lo publicado pide channels.cms.publish', function () {
    tandaG4Sin('U02', ['channels.cms.publish']);

    $this->getJson('/api/v1/cms/contents')->assertOk()->assertJsonPath('data.can_publish', false)->assertJsonPath('data.can_edit', true);
    $code = $this->postJson('/api/v1/cms/contents', [
        'title' => 'Guía de aclimatación en Cusco',
        'type' => 'Artículo',
        'channel' => 'Web',
        'body' => 'Recomendaciones para los primeros días de viaje en altura.',
        'seo_title' => 'Aclimatación en Cusco',
        'seo_description' => 'Consejos prácticos para disfrutar Cusco sin mal de altura.',
    ])->assertCreated()->json('data.code');
    $this->postJson("/api/v1/cms/contents/{$code}/submit", [], critical((int) rowOf('cms_contents', $code)->lock_version))->assertOk();

    $approve = $this->postJson("/api/v1/cms/contents/{$code}/approve", [], critical((int) rowOf('cms_contents', $code)->lock_version));
    $destroy = $this->deleteJson("/api/v1/cms/contents/{$code}", [], critical((int) rowOf('cms_contents', $code)->lock_version));

    foreach ([$approve, $destroy] as $response) {
        expect($response)->toBeApiError(403)
            ->and($response->json('required_permissions'))->toBe(['channels.cms.publish']);
    }

    $published = tandaG4Publicado();
    expect($published)->not->toBeNull();
    $edit = $this->patchJson("/api/v1/cms/contents/{$published->code}", [
        'title' => $published->title,
        'type' => $published->type,
        'channel' => $published->channel,
        'slug' => $published->slug,
        'body' => $published->body,
        'seo_title' => $published->seo_title ?: 'Título SEO',
        'seo_description' => $published->seo_description,
        'placement' => $published->placement,
        'valid_from' => $published->valid_from,
        'valid_to' => $published->valid_to,
    ], critical((int) $published->lock_version));

    expect($edit)->toBeApiError(403)
        ->and($edit->json('required_permissions'))->toBe(['channels.cms.publish']);
});

it('sin ninguno de los dos permisos del CMS el listado responde 403 con ambos', function () {
    tandaG4Sin('U02', ['channels.cms.publish', 'channels.cms.edit']);

    $response = $this->getJson('/api/v1/cms/contents');

    expect($response)->toBeApiError(403)
        ->and($response->json('required_permissions'))->toEqualCanonicalizing(['channels.cms.publish', 'channels.cms.edit']);
});

it('la migración entrega el permiso nuevo a todo rol que hoy hace la acción, sin quitar nada', function () {
    $owner = DB::connection('pgsql_owner');
    $roleId = (string) $owner->table('roles')->where('tenant_id', tenantA()->getKey())->where('name', 'manager')->value('id');
    $owner->table('role_has_permissions')->where('role_id', $roleId)
        ->whereIn('permission_id', $owner->table('permissions')->whereIn('name', ['quotes.reassign', 'channels.cms.edit'])->pluck('id'))
        ->delete();

    $default = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_owner');
    try {
        (require base_path('database/migrations/2026_12_12_tanda_g4_01_permisos_propuestos_del_kit.php'))->up();
        (require base_path('database/migrations/2026_12_12_tanda_g4_01_permisos_propuestos_del_kit.php'))->up();
    } finally {
        DB::setDefaultConnection($default);
    }

    $names = $owner->table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')->where('rp.role_id', $roleId)->pluck('p.name')->all();
    expect($names)->toContain('quotes.reassign', 'channels.cms.edit', 'crm.records.reassign', 'channels.cms.publish')
        ->and(array_count_values($names)['quotes.reassign'])->toBe(1);
});
