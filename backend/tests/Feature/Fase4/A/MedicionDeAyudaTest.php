<?php

use Illuminate\Support\Facades\DB;

function f4aSignals(string $kind): array
{
    return withinTenant(tenantA(), fn () => DB::table('help_signals')->where('kind', $kind)->orderBy('subject')->get()->map(fn (object $row): array => (array) $row)->all());
}

it('abrir el panel de ayuda registra la pantalla y el rol, sin el usuario', function () {
    $user = actingAsSeed('U03');

    $this->postJson('/api/v1/help/signals', ['kind' => 'panel', 'path' => '/crm/leads/LEAD-2026-0001'])->assertStatus(202)->assertJsonPath('data.recorded', true);
    $this->postJson('/api/v1/help/signals', ['kind' => 'panel', 'path' => '/crm/leads'])->assertStatus(202);

    $rows = f4aSignals('panel');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['subject'])->toBe('/crm/leads')
        ->and($rows[0]['role'])->toBe('sales')
        ->and($rows[0]['hits'])->toBe(2)
        ->and(json_encode($rows))->not->toContain((string) $user->getKey())
        ->and(json_encode($rows))->not->toContain($user->email);
});

it('un artículo abierto y cerrado en pocos segundos cuenta como abandono', function () {
    actingAsSeed('U03');

    $this->postJson('/api/v1/help/signals', ['kind' => 'article', 'slug' => 'crm-leads', 'seconds' => 3])->assertStatus(202)->assertJsonPath('data.recorded', true);
    $this->postJson('/api/v1/help/signals', ['kind' => 'article', 'slug' => 'crm-leads', 'seconds' => 45])->assertStatus(202);
    $this->postJson('/api/v1/help/signals', ['kind' => 'article', 'slug' => 'finanzas-conciliacion', 'seconds' => 2])->assertStatus(202)->assertJsonPath('data.recorded', false);

    expect(f4aSignals('article_open'))->toHaveCount(1)
        ->and(f4aSignals('article_open')[0]['hits'])->toBe(2)
        ->and(f4aSignals('article_quick_exit')[0]['hits'])->toBe(1);
});

it('una búsqueda del centro de ayuda sin resultado se registra una sola vez aunque se escriba por partes', function () {
    actingAsSeed('U03');

    $this->getJson('/api/v1/help/articles?q='.urlencode('zanahoria vol'))->assertOk()->assertJsonPath('data.articles', []);
    $this->getJson('/api/v1/help/articles?q='.urlencode('zanahoria voladora'))->assertOk();
    $this->getJson('/api/v1/help/articles?q='.urlencode('Zanahoria  Voladora'))->assertOk();
    $this->getJson('/api/v1/help/articles?q=leads')->assertOk();

    $rows = f4aSignals('zero_search');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['subject'])->toBe('zanahoria voladora')
        ->and($rows[0]['hits'])->toBe(2)
        ->and($rows[0]['source'])->toBe('centro');
});

it('no registra búsquedas con correos, documentos o códigos', function () {
    actingAsSeed('U03');

    foreach (['juan@correo.pe', 'dni 45879632', 'RES-2026-000361'] as $query) {
        $this->getJson('/api/v1/help/articles?q='.urlencode($query))->assertOk();
    }

    expect(f4aSignals('zero_search'))->toBe([]);
});

it('la administración ve las búsquedas sin resultado, las pantallas y los artículos abandonados', function () {
    actingAsSeed('U03');
    $this->getJson('/api/v1/help/articles?q='.urlencode('facturar en euros'))->assertOk();
    $this->postJson('/api/v1/help/signals', ['kind' => 'panel', 'path' => '/crm/leads'])->assertStatus(202);
    $this->postJson('/api/v1/help/signals', ['kind' => 'article', 'slug' => 'crm-leads', 'seconds' => 2])->assertStatus(202);
    actingAsSeed('U07');
    $this->getJson('/api/v1/help/articles?q='.urlencode('caja en dolares rotos'))->assertOk();

    $admin = actingAsSeed('U01');
    $all = $this->getJson('/api/v1/help/insights')->assertOk()->json('data');
    $finance = $this->getJson('/api/v1/help/insights?role=finance&days=7')->assertOk()->json('data');

    expect(collect($all['searches'])->pluck('query')->all())->toContain('facturar en euros', 'caja en dolares rotos')
        ->and($all['screens'][0])->toMatchArray(['path' => '/crm/leads', 'hits' => 1])
        ->and($all['screens'][0]['title'])->toBe('Consultas')
        ->and($all['articles'][0])->toMatchArray(['slug' => 'crm-leads', 'opens' => 1, 'quick' => 1, 'rate' => 100])
        ->and($all['period']['days'])->toBe(30)
        ->and(collect($all['roles'])->pluck('value')->all())->toContain('sales', 'finance')
        ->and(collect($finance['searches'])->pluck('query')->all())->toBe(['caja en dolares rotos'])
        ->and($finance['screens'])->toBe([]);

    $body = (string) json_encode($all);
    foreach (['U03', 'U07'] as $code) {
        expect($body)->not->toContain(seedUser($code)->name)->not->toContain(seedUser($code)->email)->not->toContain((string) seedUser($code)->getKey());
    }
    expect($body)->not->toContain((string) $admin->getKey());
});

it('solo quien administra la ayuda ve la medición', function () {
    actingAsSeed('U03');

    $this->getJson('/api/v1/help/insights')->assertForbidden()->assertJsonPath('required_permissions', ['admin.settings.manage']);
    $this->postJson('/api/v1/help/insights/searches/resolve', ['query' => 'facturar en euros'])->assertForbidden();
});

it('marcar una búsqueda como atendida la quita de la lista, queda auditada y vuelve si se busca otra vez', function () {
    actingAsSeed('U03');
    $this->getJson('/api/v1/help/articles?q='.urlencode('facturar en euros'))->assertOk();

    actingAsSeed('U01');
    $this->postJson('/api/v1/help/insights/searches/resolve', ['query' => 'Facturar en euros'])->assertOk()->assertJsonPath('data.resolved', 1);
    $this->postJson('/api/v1/help/insights/searches/resolve', ['query' => 'facturar en euros'])->assertNotFound();
    $after = $this->getJson('/api/v1/help/insights')->assertOk()->json('data');

    expect(collect($after['searches'])->pluck('query')->all())->not->toContain('facturar en euros')
        ->and($after['totals']['resolved'])->toBe(1)
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Medición de ayuda')->where('action', 'atender_busqueda')->count()))->toBe(1);

    actingAsSeed('U03');
    $this->getJson('/api/v1/help/articles?q='.urlencode('facturar en euros'))->assertOk();
    actingAsSeed('U01');

    expect(collect($this->getJson('/api/v1/help/insights')->json('data.searches'))->pluck('query')->all())->toContain('facturar en euros');
});

it('valida la señal y las opciones del informe', function () {
    actingAsSeed('U01');

    $this->postJson('/api/v1/help/signals', ['kind' => 'otro'])->assertUnprocessable();
    $this->postJson('/api/v1/help/signals', ['kind' => 'article', 'slug' => 'crm-leads'])->assertUnprocessable();
    $this->getJson('/api/v1/help/insights?days=12')->assertUnprocessable();
    $this->getJson('/api/v1/help/insights?role=passenger')->assertUnprocessable();
});
