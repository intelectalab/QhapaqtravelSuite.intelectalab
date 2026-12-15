<?php

use App\Domain\Help\Support\HelpAssistantDesk;
use Illuminate\Support\Facades\DB;

function f4iaRuleVersion(): int
{
    return (int) withinTenant(tenantA(), fn () => DB::table('sys_booking_rules')->where('code', HelpAssistantDesk::RULE)->value('lock_version'));
}

function f4iaEnableHelp(?int $daily = null): void
{
    actingAsSeed('U01');
    test()->patchJson('/api/v1/admin/booking-rules/'.HelpAssistantDesk::RULE, ['enabled' => true], critical(f4iaRuleVersion()))->assertOk();

    if ($daily !== null) {
        test()->patchJson('/api/v1/admin/booking-rules/'.HelpAssistantDesk::RULE, ['params' => ['dailyPerUser' => $daily]], critical(f4iaRuleVersion()))->assertOk();
    }
}

function f4iaArticle(string $title, string $answer, array $roles = []): string
{
    actingAsSeed('U01');

    return test()->postJson('/api/v1/help/articles', [
        'title' => $title,
        'module' => 'Pruebas',
        'screen' => '/dashboard',
        'summary' => 'Artículo de prueba del asistente de ayuda con IA.',
        'steps' => [],
        'faqs' => [['question' => $title.'?', 'answer' => $answer]],
        'roles' => $roles,
    ])->assertCreated()->json('data.slug');
}

function f4iaHelpLimit(?int $value): void
{
    $plan = DB::connection('pgsql_platform')->table('tenants')->where('id', tenantA()->getKey())->value('plan_id');
    DB::connection('pgsql_platform')->table('plan_limits')->where('plan_id', $plan)->where('metric', HelpAssistantDesk::METRIC)->update(['value' => $value]);
}

function f4iaLedger(string $kind): int
{
    return (int) withinTenant(tenantA(), fn () => DB::table('fin_ai_credit_ledger')->where('kind', $kind)->where('movement', 'consumo')->count());
}

it('viene apagado de fábrica: la pantalla no lo ofrece y preguntar responde 403 con el permiso de quien lo enciende', function () {
    actingAsSeed('U03');

    $this->getJson('/api/v1/help/screen?path=/dashboard')->assertOk()->assertJsonPath('data.assistant.enabled', false);
    $response = $this->postJson('/api/v1/help/assistant', ['question' => '¿Cómo creo una cotización?'])->assertForbidden()->assertJsonPath('code', 'RULE_NOT_IN_PLAN');

    expect($response->json('required_permissions'))->toBe(['admin.settings.manage']);
});

it('encendido por la administración responde con el artículo que el rol puede ver y lo cita', function () {
    f4iaEnableHelp();
    $slug = f4iaArticle('Cómo registrar un zorzalito', 'Abre Zorzalitos, pulsa Nuevo zorzalito y guarda con el nombre del pasajero.');
    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Regla de reserva', 'entity_id' => HelpAssistantDesk::RULE, 'action' => 'activar'])->exists()))->toBeTrue();

    actingAsSeed('U03');
    $this->getJson('/api/v1/help/screen?path=/dashboard')->assertOk()
        ->assertJsonPath('data.assistant.enabled', true)
        ->assertJsonPath('data.assistant.remaining_today', 20);

    $this->postJson('/api/v1/help/assistant', ['question' => '¿Cómo registro un zorzalito nuevo?', 'path' => '/dashboard'])
        ->assertOk()
        ->assertJsonPath('data.answered', true)
        ->assertJsonPath('data.answer', 'Abre Zorzalitos, pulsa Nuevo zorzalito y guarda con el nombre del pasajero.')
        ->assertJsonPath('data.sources.0.slug', $slug)
        ->assertJsonPath('data.remaining_today', 19);
});

it('nunca usa un artículo que el rol no alcanza aunque la pregunta coincida', function () {
    f4iaEnableHelp();
    f4iaArticle('Conciliar guacamayos de caja', 'En Finanzas abre Guacamayos y concilia cada movimiento.', ['finance']);

    actingAsSeed('U03');
    $this->postJson('/api/v1/help/assistant', ['question' => '¿Qué hago con los guacamayos?'])
        ->assertOk()
        ->assertJsonPath('data.answered', false)
        ->assertJsonPath('data.sources', [])
        ->assertJsonPath('data.support_path', '/ayuda');

    actingAsSeed('U07');
    $this->postJson('/api/v1/help/assistant', ['question' => '¿Qué hago con los guacamayos?'])
        ->assertOk()
        ->assertJsonPath('data.answered', true);
});

it('ante una pregunta no documentada dice que no está documentada, no gasta crédito y lo anota para la administración', function () {
    f4iaEnableHelp();
    actingAsSeed('U03');
    $before = f4iaLedger('ayuda');

    $response = $this->postJson('/api/v1/help/assistant', ['question' => '¿Dónde está el teletransportador cuántico?'])->assertOk()
        ->assertJsonPath('data.answered', false)
        ->assertJsonPath('data.remaining_today', 20);

    expect($response->json('data.message'))->toContain('no está documentado')
        ->and(f4iaLedger('ayuda'))->toBe($before)
        ->and(withinTenant(tenantA(), fn () => DB::table('help_signals')->where('kind', 'zero_search')->where('source', 'asistente')->exists()))->toBeTrue();
});

it('gasta créditos de su propio tipo, no los de contenido, y al agotarse responde AI_CREDITS_EXHAUSTED', function () {
    f4iaEnableHelp();
    f4iaArticle('Cómo registrar un zorzalito', 'Abre Zorzalitos y pulsa Nuevo zorzalito.');
    f4iaHelpLimit(1);
    $contenido = f4iaLedger('contenido');

    actingAsSeed('U03');
    $this->postJson('/api/v1/help/assistant', ['question' => '¿Cómo registro un zorzalito?'])->assertOk()->assertJsonPath('data.answered', true);
    $this->postJson('/api/v1/help/assistant', ['question' => '¿Cómo registro un zorzalito?'])->assertStatus(429)->assertJsonPath('code', 'AI_CREDITS_EXHAUSTED');

    expect(f4iaLedger('ayuda'))->toBe(1)
        ->and(f4iaLedger('contenido'))->toBe($contenido)
        ->and(withinTenant(tenantA(), fn () => DB::table('fin_ai_credit_ledger')->where('kind', 'ayuda')->where('movement', 'asignacion_plan')->value('credits')))->toBe(1);
});

it('respeta el tope diario por persona que fija la agencia', function () {
    f4iaEnableHelp(1);
    f4iaArticle('Cómo registrar un zorzalito', 'Abre Zorzalitos y pulsa Nuevo zorzalito.');
    f4iaHelpLimit(null);

    actingAsSeed('U03');
    $this->postJson('/api/v1/help/assistant', ['question' => '¿Cómo registro un zorzalito?'])->assertOk()->assertJsonPath('data.remaining_today', 0);
    $this->postJson('/api/v1/help/assistant', ['question' => '¿Cómo registro un zorzalito?'])->assertStatus(429)->assertJsonPath('code', 'AI_HELP_DAILY_LIMIT');

    actingAsSeed('U04');
    $this->postJson('/api/v1/help/assistant', ['question' => '¿Cómo registro un zorzalito?'])->assertOk()->assertJsonPath('data.answered', true);
    expect(f4iaLedger('ayuda'))->toBe(0);
});

it('un artículo editado cambia la respuesta en el momento', function () {
    f4iaEnableHelp();
    $slug = f4iaArticle('Cómo registrar un zorzalito', 'Abre Zorzalitos y pulsa Nuevo zorzalito.');

    actingAsSeed('U03');
    $this->postJson('/api/v1/help/assistant', ['question' => '¿Cómo registro un zorzalito?'])->assertOk()->assertJsonPath('data.answer', 'Abre Zorzalitos y pulsa Nuevo zorzalito.');

    actingAsSeed('U01');
    $article = $this->getJson("/api/v1/help/articles/{$slug}")->assertOk()->json('data');
    $this->putJson("/api/v1/help/articles/{$slug}", [
        'title' => $article['title'],
        'module' => $article['module'],
        'screen' => $article['screen'],
        'summary' => $article['summary'],
        'steps' => [],
        'faqs' => [['question' => '¿Cómo registro un zorzalito?', 'answer' => 'Ahora el zorzalito se registra desde Ajustes, en la pestaña Zorzalitos.']],
        'roles' => [],
    ], critical((int) $article['lock_version']))->assertOk();

    actingAsSeed('U03');
    $this->postJson('/api/v1/help/assistant', ['question' => '¿Cómo registro un zorzalito?'])->assertOk()->assertJsonPath('data.answer', 'Ahora el zorzalito se registra desde Ajustes, en la pestaña Zorzalitos.');

    actingAsSeed('U01');
    $article = $this->getJson("/api/v1/help/articles/{$slug}")->assertOk()->json('data');
    $this->postJson("/api/v1/help/articles/{$slug}/archive", [], critical((int) $article['lock_version']))->assertOk();

    actingAsSeed('U03');
    $this->postJson('/api/v1/help/assistant', ['question' => '¿Cómo registro un zorzalito?'])->assertOk()->assertJsonPath('data.answered', false);
});
