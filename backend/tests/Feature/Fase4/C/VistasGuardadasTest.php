<?php

use Illuminate\Support\Facades\DB;

function f4cVistas(object $test, string $list = 'leads'): array
{
    return $test->getJson("/api/v1/crm/saved-views?list={$list}")->assertOk()->json('data');
}

it('trae vistas de fábrica en las tres listas', function () {
    actingAsSeed('U03');

    $leads = f4cVistas($this);
    expect(collect($leads['views'])->pluck('name')->all())->toContain('Mis consultas sin primer contacto', 'Consultas que entraron hoy', 'Consultas sin clasificar')
        ->and($leads['default'])->toBeNull()
        ->and(collect($leads['views'])->firstWhere('key', 'fabrica:mis-sin-contacto')['query']['filters'])->toBe(['owner' => '__me', 'status' => 'nuevo'])
        ->and(collect(f4cVistas($this, 'opportunities')['views'])->pluck('name'))->toContain('Oportunidades que cierran esta semana')
        ->and(collect(f4cVistas($this, 'activities')['views'])->pluck('name'))->toContain('Mis actividades vencidas');

    expect($this->getJson('/api/v1/crm/saved-views?list=reservas'))->toBeApiError(422);
});

it('un asesor guarda un filtro con nombre, lo marca por defecto y nadie más lo ve', function () {
    actingAsSeed('U03');
    $view = $this->postJson('/api/v1/crm/saved-views', [
        'list' => 'leads',
        'name' => 'Mis referidos de la semana',
        'query' => ['search' => 'cusco', 'filters' => ['source' => 'Referido', 'owner' => '__me'], 'sortId' => 'intent', 'sortDir' => 'desc', 'extra' => 'x'],
        'hidden_columns' => ['contact', 'received'],
        'make_default' => true,
    ], critical())->assertCreated()->json('data');

    expect($view['scope'])->toBe('private')
        ->and($view['query'])->toEqual(['search' => 'cusco', 'filters' => ['source' => 'Referido', 'owner' => '__me'], 'sortId' => 'intent', 'sortDir' => 'desc'])
        ->and($view['hidden_columns'])->toBe(['contact', 'received'])
        ->and(f4cVistas($this)['default'])->toBe($view['key']);

    expect($this->postJson('/api/v1/crm/saved-views', ['list' => 'leads', 'name' => 'mis referidos de la semana'], critical()))->toBeApiError(409, 'CRM-VIEW-NAME');
    expect($this->postJson('/api/v1/crm/saved-views', ['list' => 'leads', 'name' => 'Consultas que entraron hoy'], critical()))->toBeApiError(409, 'CRM-VIEW-NAME');

    $this->patchJson("/api/v1/crm/saved-views/{$view['id']}", ['name' => 'Referidos', 'lock_version' => 0], critical())->assertOk()->assertJsonPath('data.name', 'Referidos');
    expect($this->patchJson("/api/v1/crm/saved-views/{$view['id']}", ['name' => 'Otro', 'lock_version' => 0], critical()))->toBeApiError(409, 'VERSION_CONFLICT');

    actingAsSeed('U01');
    expect(collect(f4cVistas($this)['views'])->pluck('key'))->not->toContain($view['key']);
    expect($this->deleteJson("/api/v1/crm/saved-views/{$view['id']}", [], critical()))->toBeApiError(404);

    actingAsSeed('U03');
    $this->deleteJson("/api/v1/crm/saved-views/{$view['id']}", [], critical())->assertNoContent();
    expect(f4cVistas($this)['default'])->toBeNull()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Vista guardada')->where('entity_id', $view['id'])->pluck('action')->sort()->values()->all()))->toBe(['crear', 'editar', 'eliminar', 'predeterminar']);
});

it('solo la gerencia comparte vistas y cada usuario las usa con sus propios permisos', function () {
    actingAsSeed('U03');
    $denied = $this->postJson('/api/v1/crm/saved-views', ['list' => 'leads', 'name' => 'Del equipo', 'scope' => 'team'], critical());
    expect($denied)->toBeApiError(403, 'CRM-VIEW-SHARE');
    expect($denied->json('required_permissions'))->toBe(['crm.records.reassign']);

    actingAsSeed('U01');
    $team = $this->postJson('/api/v1/crm/saved-views', ['list' => 'leads', 'name' => 'Nuevos del equipo', 'scope' => 'team', 'query' => ['filters' => ['status' => 'nuevo']]], critical())->assertCreated()->json('data');

    actingAsSeed('U03');
    $seen = collect(f4cVistas($this)['views'])->firstWhere('key', $team['key']);
    expect($seen['scope'])->toBe('team')->and($seen['can_edit'])->toBeFalse()->and($seen['mine'])->toBeFalse();
    expect($this->patchJson("/api/v1/crm/saved-views/{$team['id']}", ['name' => 'Mío', 'lock_version' => 0], critical()))->toBeApiError(403, 'CRM-VIEW-SHARE');
    $this->putJson('/api/v1/crm/saved-views/default', ['list' => 'leads', 'view' => $team['key']], critical())->assertOk()->assertJsonPath('data.default', $team['key']);

    $codes = collect($this->getJson('/api/v1/crm/leads')->assertOk()->json('data'))->filter(fn (array $lead) => $lead['owner_id'] !== null)->pluck('owner_id')->unique()->values()->all();
    expect($codes)->toBe([(string) seedUser('U03')->id]);

    $this->putJson('/api/v1/crm/saved-views/default', ['list' => 'leads', 'view' => 'fabrica:hoy'], critical())->assertOk()->assertJsonPath('data.default', 'fabrica:hoy');
    expect($this->putJson('/api/v1/crm/saved-views/default', ['list' => 'leads', 'view' => 'fabrica:inventada'], critical()))->toBeApiError(422, 'CRM-VIEW');
    $this->putJson('/api/v1/crm/saved-views/default', ['list' => 'leads', 'view' => null], critical())->assertOk()->assertJsonPath('data.default', null);
});
