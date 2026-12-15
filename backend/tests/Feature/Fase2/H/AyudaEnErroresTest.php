<?php

use App\Domain\Help\Support\HelpArticleShape;
use App\Domain\Help\Support\RuleHelp;
use App\Domain\Shared\Errors\ApiException;
use App\Exceptions\ApiExceptionRenderer;
use Database\Seeders\HelpArticleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function fhRender(ApiException $exception, mixed $user): array
{
    $request = Request::create('/api/v1/prueba-ayuda', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $request->setUserResolver(fn () => $user);

    return json_decode((string) (new ApiExceptionRenderer)($exception, $request)->getContent(), true);
}

function fhSeedArticle(string $slug): array
{
    return collect(HelpArticleSeeder::articles())->firstWhere('slug', $slug);
}

function fhArchiveForTenant(string $slug): void
{
    withinTenant(tenantA(), function () use ($slug) {
        $global = DB::table('help_articles')->whereNull('tenant_id')->where('slug', $slug)->first(HelpArticleShape::COLUMNS);
        DB::table('help_articles')->insert([...HelpArticleShape::copy($global), 'tenant_id' => tenantA()->getKey(), 'status' => 'archived']);
    });
}

it('un error de regla con artículo trae el enlace a la ayuda y su sección', function () {
    actingAsSeed('U02');
    $code = (string) $this->postJson('/api/v1/crm/leads', [
        'name' => 'Lead de ayuda '.Str::random(5),
        'email' => 'ayuda.'.Str::lower(Str::random(10)).'@prueba.pe',
        'channel' => 'web',
        'source' => 'formulario_web',
        'interest' => 'paquete',
        'destination' => 'Cusco',
        'travel_date' => '2026-10-20',
        'pax' => 2,
    ])->assertCreated()->json('data.code');
    $this->postJson("/api/v1/crm/leads/{$code}/assign", ['owner_id' => seedUser('U03')->id], critical((int) rowOf('crm_leads', $code)->lock_version))->assertOk();

    $response = $this->postJson("/api/v1/crm/leads/{$code}/status", ['status' => 'calificado'], critical((int) rowOf('crm_leads', $code)->lock_version));

    expect($response)->toBeApiError(409, 'CRM-BR-10')
        ->and($response->json('message'))->toContain('50')
        ->and($response->json('help.slug'))->toBe('crm-leads')
        ->and($response->json('help.title'))->toBe(fhSeedArticle('crm-leads')['title'])
        ->and($response->json('help.audience'))->toBe('agency')
        ->and($response->json('help.label'))->toBe('Por qué ocurre esto')
        ->and($response->json('help.section.kind'))->toBe('faq')
        ->and($response->json('help.section.title'))->toBe(fhSeedArticle('crm-leads')['faqs'][$response->json('help.section.index')]['question'])
        ->and($response->json('help.section.title'))->toContain('calificado');
});

it('un error sin artículo se ve exactamente como hoy', function () {
    $user = actingAsSeed('U01');

    $conflict = fhRender(ApiException::conflict('ZZZ-BR-01', 'Regla sin artículo.', ['campo' => 'valor']), $user);
    $rule = fhRender(ApiException::unprocessable('ZZZ-BR-02', 'Otra regla sin artículo.'), $user);
    $plain = fhRender(ApiException::conflict('VERSION_CONFLICT', 'Otra persona cambió el registro.'), $user);

    expect(array_keys($conflict))->toBe(['error', 'code', 'message', 'correlation_id', 'details'])
        ->and($conflict['details'])->toBe(['campo' => 'valor'])
        ->and(array_keys($rule))->toBe(['message', 'code', 'errors', 'correlation_id'])
        ->and(array_keys($plain))->toBe(['error', 'code', 'message', 'correlation_id']);
});

it('un artículo que el rol no puede ver no genera enlace', function () {
    $admin = actingAsSeed('U01');
    $withAccess = fhRender(ApiException::conflict('USR-BR-04', 'No puedes cambiar tu propio rol.'), $admin);

    $sales = actingAsSeed('U03');
    $withoutAccess = fhRender(ApiException::conflict('USR-BR-04', 'No puedes cambiar tu propio rol.'), $sales);
    $ownScreen = fhRender(ApiException::conflict('CRM-BR-10', 'Puntaje insuficiente.'), $sales);

    expect($withAccess['help']['slug'])->toBe('admin-usuarios')
        ->and($withAccess['help']['section']['title'])->toContain('propio rol')
        ->and($withoutAccess)->not->toHaveKey('help')
        ->and($withoutAccess['code'])->toBe('USR-BR-04')
        ->and($ownScreen['help']['slug'])->toBe('crm-leads');
});

it('un artículo archivado o un error sin sesión no genera enlace', function () {
    $user = actingAsSeed('U01');
    expect(fhRender(ApiException::conflict('CUP-BR-003', 'Contrato solapado.'), $user)['help']['slug'])->toBe('catalogo-cupos');

    fhArchiveForTenant('catalogo-cupos');

    expect(fhRender(ApiException::conflict('CUP-BR-003', 'Contrato solapado.'), $user))->not->toHaveKey('help')
        ->and(fhRender(ApiException::conflict('CRM-BR-10', 'Puntaje insuficiente.'), null))->not->toHaveKey('help')
        ->and(fhRender(ApiException::forbidden('SEC-BR-08', 'Tu rol exige la verificación en dos pasos.'), $user)['help']['slug'])->toBe('cuenta');
});

it('el error 422 de regla conserva su forma y suma la ayuda', function () {
    $user = actingAsSeed('U01');
    $request = Request::create('/api/v1/prueba-ayuda', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $request->setUserResolver(fn () => $user);

    $raw = (string) (new ApiExceptionRenderer)(ApiException::unprocessable('PRD-BR-002', '«Tour Cusco» no está activo para reservar.'), $request)->getContent();
    $body = json_decode($raw, true);

    expect($raw)->toContain('"errors":{}')
        ->and($body['code'])->toBe('PRD-BR-002')
        ->and($body['help']['slug'])->toBe('catalogo-productos')
        ->and($body['help']['section']['title'])->toContain('Para venderlo falta');
});

it('el código lanzado puede elegir su artículo y su sección, y gana al mapeo', function () {
    $user = actingAsSeed('U01');
    $steps = fhSeedArticle('reservas')['steps'];

    $body = fhRender(ApiException::conflict('CRM-BR-10', 'Mensaje de prueba.')->withHelp('reservas', $steps[0]['title']), $user);
    $missing = fhRender(ApiException::conflict('CRM-BR-10', 'Mensaje de prueba.')->withHelp('articulo-que-no-existe'), $user);
    $noCode = fhRender((new ApiException(409, 'CONFLICT', null, 'Sin código.'))->withHelp('reservas', 'frase que no aparece en el artículo'), $user);

    expect($body['help']['slug'])->toBe('reservas')
        ->and($body['help']['section'])->toBe(['kind' => 'step', 'index' => 0, 'title' => $steps[0]['title']])
        ->and($missing)->not->toHaveKey('help')
        ->and($noCode['help']['slug'])->toBe('reservas')
        ->and($noCode['help']['section'])->toBeNull();
});

it('los códigos nuevos de una familia conocida heredan el artículo del módulo y los desconocidos no rompen', function () {
    config()->set('help_rules.codes.QTE-BR-90', ['slug' => '']);
    config()->set('help_rules.prefixes.ROTO-BR', 42);

    expect(RuleHelp::target('CRM-BR-99'))->toBe(['slug' => 'crm-leads', 'section' => null])
        ->and(RuleHelp::target('CRM-CASE-CLOSED'))->toBe(['slug' => 'crm-postventa', 'section' => null])
        ->and(RuleHelp::target('RES-BR-05'))->toBe(['slug' => 'reservas-nueva', 'section' => 'no hay cupo'])
        ->and(RuleHelp::target('NUEVO-BR-01'))->toBeNull()
        ->and(RuleHelp::target('QTE-BR-90'))->toBeNull()
        ->and(RuleHelp::target('ROTO-BR-01'))->toBeNull()
        ->and(RuleHelp::target('VERSION_CONFLICT'))->toBeNull()
        ->and(RuleHelp::target(''))->toBeNull()
        ->and(RuleHelp::target(null))->toBeNull();

    $user = actingAsSeed('U01');
    $fresh = fhRender(ApiException::conflict('OPS-BR-99', 'Regla recién creada por otro módulo.'), $user);

    expect($fresh['help']['slug'])->toBe('operaciones-ordenes')
        ->and($fresh['help']['section'])->toBeNull();
});

it('la consola recibe la ayuda de sus propios artículos', function () {
    $platform = platformUser();

    $plan = fhRender(ApiException::conflict('PLN-BR-01', 'El plan tiene agencias activas.'), $platform);
    $agencyOnly = fhRender(ApiException::conflict('CRM-BR-10', 'Puntaje insuficiente.'), $platform);

    expect($plan['help']['slug'])->toBe('plataforma-planes')
        ->and($plan['help']['audience'])->toBe('platform')
        ->and($agencyOnly)->not->toHaveKey('help');
});

it('cada artículo y sección del mapeo existe en la ayuda sembrada y cubre los códigos de la incidencia', function () {
    $articles = collect(HelpArticleSeeder::articles())->keyBy('slug');
    $entries = collect(config('help_rules.codes'))->map(fn (array $entry, string $code): array => [$code, $entry['slug'], $entry['section'] ?? null])
        ->merge(collect(config('help_rules.prefixes'))->map(fn (string $slug, string $prefix): array => [$prefix, $slug, null]))
        ->values();

    $missing = $entries->reject(fn (array $entry): bool => $articles->has($entry[1]))->map(fn (array $entry): string => "{$entry[0]} → {$entry[1]}")->values()->all();
    $deadSections = $entries->filter(fn (array $entry): bool => $entry[2] !== null && $articles->has($entry[1]))
        ->filter(function (array $entry) use ($articles): bool {
            $article = $articles[$entry[1]];
            $row = (object) ['faqs' => HelpArticleShape::encode($article['faqs']), 'steps' => HelpArticleShape::encode($article['steps'])];

            return RuleHelp::section($row, $entry[2]) === null;
        })
        ->map(fn (array $entry): string => "{$entry[0]} → {$entry[1]} «{$entry[2]}»")->values()->all();

    expect($missing)->toBe([])
        ->and($deadSections)->toBe([]);

    foreach (['CRM-BR-10', 'RES-BR-05', 'CUP-BR-003', 'TES-BR-03', 'PRD-BR-002'] as $code) {
        expect(RuleHelp::target($code)['section'])->not->toBeNull();
    }
});

it('cada familia de códigos de regla del inventario del 12 de diciembre tiene artículo', function () {
    $families = ['API-BR', 'APR-BR', 'B2B-BR', 'CAT-AD', 'CAT-AV', 'CAT-BR', 'CAT-LG', 'CAT-PK', 'CAT-PX', 'CAT-RL', 'CAT-RT', 'CFG-BR', 'CMS-BR', 'CRM-BR', 'CUP-BR', 'DEMO-BR', 'DOC-BR', 'ECO-BR', 'FIN-BR', 'FIN-PM', 'HLP-BR', 'INB-BR', 'INB-CH', 'INT-BR', 'JOB-BR', 'LR-BR', 'MET-BR', 'MKT-BR', 'MOB-BR', 'NTF-BR', 'OPS-BR', 'PCL-BR', 'PLN-BR', 'PPX-BR', 'PRD-BR', 'QTE-BR', 'RBAC-BR', 'REP-BR', 'RES-BR', 'REV-BR', 'SED-BR', 'SITE-BR', 'SUB-BR', 'TEN-BR', 'TES-BR', 'USR-BR', 'WEB-BR'];

    expect(collect($families)->reject(fn (string $family): bool => RuleHelp::target($family.'-01') !== null)->values()->all())->toBe([]);
});
