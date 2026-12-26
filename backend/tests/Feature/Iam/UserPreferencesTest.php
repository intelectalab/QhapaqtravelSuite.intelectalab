<?php

use App\Domain\Platform\Support\ReadOnlyWindow;

require_once __DIR__.'/../Tanda11Dic/D/Helpers.php';

const PREFERENCIAS = '/api/v1/me/preferences';

it('sin nada guardado, me devuelve preferencias vacías', function () {
    actingAsSeed('U03');

    expect($this->getJson('/api/v1/me')->assertOk()->json('data.preferences'))->toBe(['theme' => null, 'menu' => null, 'home' => []]);
});

it('guarda tema, menú e inicio en la cuenta y me los devuelve', function () {
    actingAsSeed('U03');
    $menu = ['added' => ['/canales/blog'], 'removed' => ['/crm/leads'], 'full' => false];

    $this->patchJson(PREFERENCIAS, ['theme' => 'dark'])->assertOk()->assertJsonPath('data.theme', 'dark');
    $this->patchJson(PREFERENCIAS, ['menu' => $menu])->assertOk();
    $this->patchJson(PREFERENCIAS, ['home' => ['sales' => ['b', 'a', 'b']]])->assertOk();
    $this->patchJson(PREFERENCIAS, ['home' => ['manager' => []]])->assertOk();

    actingAsSeed('U03');
    expect($this->getJson('/api/v1/me')->json('data.preferences'))->toEqual(['theme' => 'dark', 'menu' => $menu, 'home' => ['sales' => ['b', 'a'], 'manager' => []]]);
});

it('null vuelve a lo recomendado sin tocar el resto', function () {
    actingAsSeed('U03');
    $this->patchJson(PREFERENCIAS, ['theme' => 'dark', 'menu' => ['added' => [], 'removed' => [], 'full' => true], 'home' => ['sales' => ['a']]])->assertOk();

    $this->patchJson(PREFERENCIAS, ['menu' => null, 'home' => ['sales' => null]])->assertOk();

    expect($this->getJson('/api/v1/me')->json('data.preferences'))->toBe(['theme' => 'dark', 'menu' => null, 'home' => []]);
});

it('cada persona tiene las suyas', function () {
    actingAsSeed('U03');
    $this->patchJson(PREFERENCIAS, ['theme' => 'dark'])->assertOk();

    actingAsSeed('U04');
    expect($this->getJson('/api/v1/me')->json('data.preferences.theme'))->toBeNull();
});

it('rechaza valores que no reconoce', function (array $body) {
    actingAsSeed('U03');

    $response = $this->patchJson(PREFERENCIAS, $body);

    expect($response)->toBeApiError(422)
        ->and((string) json_encode($response->json('errors'), JSON_UNESCAPED_UNICODE))->not->toContain('The ');
})->with([
    'tema' => [['theme' => 'azul']],
    'pantalla sin barra' => [['menu' => ['added' => ['https://otro.example'], 'removed' => [], 'full' => false]]],
    'menú incompleto' => [['menu' => ['added' => ['/reportes']]]],
    'panel' => [['home' => ['otro' => ['a']]]],
    'demasiados bloques' => [['home' => ['sales' => array_map(strval(...), range(1, 41))]]],
]);

it('desde un portal guarda el tema y nada más', function () {
    actingAsSeed('U14');
    $this->patchJson(PREFERENCIAS, ['theme' => 'dark', 'menu' => ['added' => ['/reportes'], 'removed' => [], 'full' => false], 'home' => ['sales' => ['a']]])->assertOk();

    expect($this->getJson('/api/v1/me')->json('data.preferences'))->toBe(['theme' => 'dark', 'menu' => null, 'home' => []])
        ->and($this->patchJson(PREFERENCIAS, ['menu' => null]))->toBeApiError(422);
});

it('sigue disponible con la agencia en solo lectura', function () {
    expect(ReadOnlyWindow::allows('me.preferences.update'))->toBeTrue();
});

it('la consola guarda el tema de cada persona, también con un rol limitado', function (string $role) {
    tandaDConsole($role);
    expect($this->getJson('/api/v1/platform/me')->assertOk()->json('data.preferences.theme'))->toBeNull();

    $this->patchJson('/api/v1/platform/me/preferences', ['theme' => 'dark'])->assertOk()->assertJsonPath('data.theme', 'dark');

    expect($this->getJson('/api/v1/platform/me')->json('data.preferences.theme'))->toBe('dark')
        ->and($this->patchJson('/api/v1/platform/me/preferences', ['theme' => 'azul']))->toBeApiError(422);
})->with(['soporte', 'facturacion']);

it('una cuenta de agencia no toca las preferencias de la consola', function () {
    actingAsSeed('U01');

    expect($this->patchJson('/api/v1/platform/me/preferences', ['theme' => 'dark']))->toBeApiError(403);
});
