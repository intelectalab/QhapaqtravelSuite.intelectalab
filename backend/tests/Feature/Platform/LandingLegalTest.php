<?php

use App\Domain\Landing\Support\LandingLegalTexts;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const LANDING_LEGAL = '/api/v1/platform/landing/legal';

function legalDocument(string $key = 'terminos'): array
{
    return collect(test()->getJson(LANDING_LEGAL)->assertOk()->json('data.documents'))->firstWhere('key', $key);
}

function publicLegal(string $path = 'terminos'): TestResponse
{
    return test()->getJson("/api/v1/public/software/legal/{$path}");
}

function legalDraft(array $overrides = [], string $key = 'terminos', ?int $version = null): TestResponse
{
    $document = legalDocument($key);
    $current = $document['current'];

    return test()->putJson(LANDING_LEGAL."/{$key}/draft", ['title' => $current['title'], 'summary' => $current['summary'], 'sections' => $current['sections'], 'provisional' => false, ...$overrides], ['If-Match' => (string) ($version ?? $document['draft']['lock_version'] ?? 0)]);
}

function legalPublish(array $overrides = [], string $key = 'terminos'): TestResponse
{
    return test()->postJson(LANDING_LEGAL."/{$key}/publish", ['version' => '1.0', 'kind' => 'cambio', 'effective_on' => LandingLegalTexts::today()->addDays(15)->toDateString(), 'note' => 'Aprobado por la asesoría legal.', ...$overrides], ['If-Match' => (string) legalDocument($key)['draft']['lock_version']]);
}

function legalNotices(string $source, string $channel = 'portal', string $text = ''): int
{
    $count = (int) withinTenant(tenantA(), fn () => DB::table('notif_messages')->where(['event_code' => 'plataforma.textos_legales', 'source_type' => $source, 'channel' => $channel])->where('body_rendered', 'like', "%{$text}%")->count());
    actingAsPlatform();

    return $count;
}

it('sin nada publicado se muestran los textos originales', function () {
    publicLegal()->assertOk()->assertJsonPath('data.version', '0.9')->assertJsonPath('data.provisional', true)->assertJsonPath('data.is_current', true)->assertJsonPath('data.upcoming', null);
    $this->getJson('/api/v1/public/software/legal')->assertOk()->assertJsonPath('data.privacidad.version', '0.9');
    publicLegal('cookies')->assertNotFound();
    publicLegal('terminos?version=7.7')->assertNotFound();
});

it('un borrador no cambia la web y valida cada campo', function () {
    actingAsPlatform();
    expect(legalDraft(['provisional' => true]))->toBeApiError(422, 'CFG-BR-01');
    legalDraft(['summary' => 'Hola {precio}', 'sections' => [['title' => 'Uno', 'body' => 'Texto'], ['title' => 'uno', 'body' => '']]])->assertStatus(422)->assertJsonValidationErrors(['summary', 'sections.1.title', 'sections.1.body']);
    legalDraft(['sections' => []])->assertStatus(422)->assertJsonValidationErrors(['sections']);

    legalDraft(['sections' => [['title' => ' Uno ', 'body' => "Primera   línea\n\n\n\n- punto"]]])->assertOk()->assertJsonPath('data.lock_version', 1);
    expect(legalDocument()['draft']['sections'])->toEqual([['title' => 'Uno', 'body' => "Primera línea\n\n- punto"]]);
    publicLegal()->assertJsonPath('data.version', '0.9');

    expect(legalDraft(['title' => 'Otro'], version: 0))->toBeApiError(409, 'STALE_VERSION');
    $this->deleteJson(LANDING_LEGAL.'/terminos/draft', [], ['If-Match' => '1'])->assertOk();
    expect(legalDocument()['draft'])->toBeNull();
    expect($this->deleteJson(LANDING_LEGAL.'/terminos/draft', [], ['If-Match' => '1']))->toBeApiError(404);
});

it('un cambio de los términos se anuncia con 15 días, avisa a las agencias y rige en su fecha', function () {
    actingAsPlatform();
    legalDraft()->assertOk();
    expect(legalPublish(['effective_on' => LandingLegalTexts::today()->addDays(14)->toDateString()]))->toBeApiError(422, 'LND-LEG-01');
    expect(legalPublish(['version' => '0.9']))->toBeApiError(422, 'VALIDATION_ERROR');
    legalPublish(['version' => 'uno', 'note' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['version', 'note']);
    $before = legalNotices('legal_version');
    legalPublish()->assertOk()->assertJsonPath('data.notifies', true);

    publicLegal()->assertJsonPath('data.version', '0.9')->assertJsonPath('data.upcoming.version', '1.0');
    publicLegal('terminos?version=1.0')->assertOk()->assertJsonPath('data.is_current', false)->assertJsonPath('data.current_version', '0.9');
    expect(legalNotices('legal_version'))->toBeGreaterThan($before)
        ->and(legalNotices('legal_version', 'email', 'version=1.0'))->toBeGreaterThan(0)
        ->and(legalDocument()['versions'][0])->toMatchArray(['version' => '1.0', 'status' => 'publicado', 'notified_tenants' => $this->getJson(LANDING_LEGAL)->json('data.recipients')]);

    legalDraft(['title' => 'Términos nuevos'])->assertOk();
    expect(legalPublish(['version' => '2.0']))->toBeApiError(409, 'LND-LEG-02');

    $this->travel(16)->days();
    actingAsPlatform();
    publicLegal()->assertJsonPath('data.version', '1.0')->assertJsonPath('data.provisional', false)->assertJsonPath('data.upcoming', null);
    publicLegal('terminos?version=0.9')->assertOk()->assertJsonPath('data.is_current', false);
});

it('una versión anunciada se retira con motivo y se avisa; la vigente no', function () {
    actingAsPlatform();
    legalDraft()->assertOk();
    legalPublish()->assertOk();
    $this->postJson(LANDING_LEGAL.'/terminos/versions/1.0/withdraw', ['reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['reason']);
    $this->postJson(LANDING_LEGAL.'/terminos/versions/1.0/withdraw', ['reason' => 'Falta un apartado por revisar.'])->assertOk();

    publicLegal()->assertJsonPath('data.upcoming', null);
    publicLegal('terminos?version=1.0')->assertNotFound();
    expect(legalNotices('legal_withdrawn'))->toBeGreaterThan(0)
        ->and(legalDocument()['suggested_version'])->toBe('2.0')
        ->and($this->postJson(LANDING_LEGAL.'/terminos/versions/0.9/withdraw', ['reason' => 'No se puede retirar.']))->toBeApiError(409, 'LND-LEG-03');
});

it('una corrección de forma rige al momento, no avisa y queda en la auditoría', function () {
    actingAsPlatform();
    legalDraft(['title' => 'Política de datos personales'], 'privacidad')->assertOk();
    $before = legalNotices('legal_version');
    legalPublish(['kind' => 'correccion', 'effective_on' => null, 'version' => '0.9.1', 'note' => 'Corrige el título.'], 'privacidad')->assertOk()->assertJsonPath('data.notifies', false);

    publicLegal('privacidad')->assertJsonPath('data.version', '0.9.1')->assertJsonPath('data.title', 'Política de datos personales');
    expect(legalNotices('legal_version'))->toBe($before);
    expect(collect($this->getJson(LANDING_LEGAL)->json('data.history'))->firstWhere('action', 'publicar'))->toMatchArray(['entity' => 'Textos legales', 'action' => 'publicar', 'before' => 'Versión 0.9']);
});

it('la base impide modificar o borrar una versión publicada', function (Closure $attempt) {
    actingAsPlatform();
    legalDraft(['title' => 'Política nueva'], 'privacidad')->assertOk();
    legalPublish(['kind' => 'correccion', 'effective_on' => null], 'privacidad')->assertOk();
    $table = DB::connection('pgsql_platform')->table('platform_legal_versions')->where(['document' => 'privacidad', 'version' => '1.0']);

    expect(fn () => $attempt($table))->toThrow(QueryException::class, 'no se modifica ni se borra');
})->with([
    'modificar' => [fn ($table) => $table->update(['note' => 'Otra nota distinta.'])],
    'borrar' => [fn ($table) => $table->delete()],
]);

it('solo la consola con permiso administra los textos legales', function () {
    $this->getJson(LANDING_LEGAL)->assertUnauthorized();
    actingAsSeed('U01');
    expect($this->getJson(LANDING_LEGAL)->status())->toBeIn([401, 403]);
});

it('los textos del servidor y los de la web son los mismos', function () {
    $web = base_path('../web/src/features/software/content/legal.json');

    if (! is_file($web)) {
        $this->markTestSkipped('La web no está montada en este contenedor.');
    }

    expect(file_get_contents($web))->toBe(file_get_contents(resource_path('landing/legal.json')));
});
