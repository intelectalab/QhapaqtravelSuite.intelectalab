<?php

use App\Domain\Help\Support\HelpArticleShape;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function f4aHelpHits(array $items): array
{
    return array_values(array_filter($items, fn (array $item): bool => $item['type'] === 'help'));
}

it('buscar una palabra del contenido de un artículo lo devuelve en el buscador global', function () {
    actingAsSeed('U03');

    $items = $this->getJson('/api/v1/search?q='.urlencode('presupuesto necesidad plazo'))->assertOk()->json('data');
    $help = f4aHelpHits($items);

    expect($help)->not->toBeEmpty()
        ->and(collect($help)->pluck('href')->all())->toContain('/ayuda/crm-leads')
        ->and($help[0])->toHaveKeys(['type', 'type_label', 'code', 'title', 'subtitle', 'href', 'here'])
        ->and($help[0]['type_label'])->toBe('Ayuda');
});

it('los registros siempre aparecen antes que los artículos de ayuda', function () {
    actingAsSeed('U03');
    $this->postJson('/api/v1/crm/leads', [
        'name' => 'Leads Ayuda '.Str::random(5),
        'email' => 'f4a.'.Str::lower(Str::random(10)).'@prueba.pe',
        'channel' => 'web',
        'source' => 'formulario_web',
        'interest' => 'paquete',
        'destination' => 'Cusco',
        'travel_date' => '2026-10-20',
        'pax' => 2,
    ])->assertCreated();

    $types = collect($this->getJson('/api/v1/search?q=leads')->assertOk()->json('data'))->pluck('type');
    $firstHelp = $types->search('help');
    $lastRecord = $types->reject(fn (string $type): bool => $type === 'help')->keys()->last();

    expect($firstHelp)->not->toBeFalse()
        ->and($lastRecord)->not->toBeNull()
        ->and($lastRecord)->toBeLessThan($firstHelp);
});

it('un usuario no ve en el buscador artículos fuera de su rol', function () {
    actingAsSeed('U03');
    $sales = collect(f4aHelpHits($this->getJson('/api/v1/search?q=conciliacion')->assertOk()->json('data')))->pluck('href');

    actingAsSeed('U07');
    $finance = collect(f4aHelpHits($this->getJson('/api/v1/search?q=conciliacion')->assertOk()->json('data')))->pluck('href');

    expect($finance->all())->toContain('/ayuda/finanzas-conciliacion')
        ->and($sales->all())->not->toContain('/ayuda/finanzas-conciliacion');
});

it('el artículo de la pantalla actual va primero y se marca', function () {
    actingAsSeed('U07');

    $fromLeads = f4aHelpHits($this->getJson('/api/v1/search?q=cobrar&path=/finanzas/cobros/CXC-2026-0001')->assertOk()->json('data'));

    expect($fromLeads[0]['href'])->toBe('/ayuda/finanzas-cobros')
        ->and($fromLeads[0]['here'])->toBeTrue()
        ->and(collect($fromLeads)->skip(1)->every(fn (array $item): bool => $item['here'] === false || str_starts_with($item['href'], '/ayuda/finanzas-cobros')))->toBeTrue();
});

it('un artículo archivado por la agencia deja de salir en el buscador al instante', function () {
    actingAsSeed('U03');
    expect(collect(f4aHelpHits($this->getJson('/api/v1/search?q='.urlencode('presupuesto necesidad plazo'))->json('data')))->pluck('href')->all())->toContain('/ayuda/crm-leads');

    withinTenant(tenantA(), function () {
        $global = DB::table('help_articles')->whereNull('tenant_id')->where('slug', 'crm-leads')->first(HelpArticleShape::COLUMNS);
        DB::table('help_articles')->insert([...HelpArticleShape::copy($global), 'tenant_id' => tenantA()->getKey(), 'status' => 'archived']);
    });

    expect(collect(f4aHelpHits($this->getJson('/api/v1/search?q='.urlencode('presupuesto necesidad plazo'))->json('data')))->pluck('href')->all())->not->toContain('/ayuda/crm-leads');
});

it('el buscador no registra sus búsquedas sin resultado porque mezcla nombres de personas', function () {
    actingAsSeed('U03');

    $this->getJson('/api/v1/search?q='.urlencode('zanahoria voladora'))->assertOk()->assertJsonPath('data', []);

    expect(withinTenant(tenantA(), fn () => DB::table('help_signals')->where('kind', 'zero_search')->count()))->toBe(0);
});
