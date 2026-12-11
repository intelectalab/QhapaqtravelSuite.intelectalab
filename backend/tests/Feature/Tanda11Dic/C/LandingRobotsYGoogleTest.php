<?php

use App\Domain\Landing\Fake\FakeGoogleIdentity;
use App\Domain\Landing\Fake\FakeRucLookup;
use App\Domain\Platform\Support\GoogleSignupSettings;
use App\Domain\Platform\Support\PlatformSettings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const TCC_CLIENT_ID = '123456789012-abcdefgh12345678.apps.googleusercontent.com';

function tccAudited(string $entity, string $entityId): bool
{
    return DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where(['entity' => $entity, 'entity_id' => $entityId])->exists();
}

function tccGoogleOn(): void
{
    PlatformSettings::write(GoogleSignupSettings::KEY, ['enabled' => true, 'client_id' => TCC_CLIENT_ID, 'client_secret' => Crypt::encryptString('GOCSPX-secreto-de-prueba')], null);
}

function tccTicket(string $email = 'gerencia@andesgoogle.pe', string $name = 'Rosa Mamani', bool $verified = true): array
{
    tccGoogleOn();
    $url = test()->postJson('/api/v1/public/landing/google/start', ['plan' => 'starter', 'cycle' => 'prueba'])->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return test()->postJson('/api/v1/public/landing/google/callback', ['code' => FakeGoogleIdentity::code($email, $name, $verified), 'state' => $query['state']])->assertOk()->json('data');
}

function tccSignupBody(array $overrides = []): array
{
    $first = '2060888111';

    return [...[
        'plan' => 'starter',
        'cycle' => 'prueba',
        'admin_name' => 'Rosa Mamani',
        'email' => 'gerencia@andesgoogle.pe',
        'password' => 'Lago-Titicaca-2026',
        'commercial_name' => 'Andes Google',
        'ruc' => $first.FakeRucLookup::checkDigit($first),
        'city' => 'Puno',
        'business_type' => 'Operador turístico',
        'accept_terms' => true,
        'terms_version' => 'TYC-2026.1',
    ], ...$overrides];
}

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    DB::connection('pgsql_platform')->table('platform_settings')->whereIn('key', ['landing_crawlers', GoogleSignupSettings::KEY])->delete();
});

it('decisión 14: los rastreadores de entrenamiento de IA quedan bloqueados por defecto', function () {
    $robots = $this->getJson('/api/v1/public/landing/robots')->assertOk()->json('data');

    expect($robots['allow_ai_training'])->toBeFalse()
        ->and($robots['training_crawlers'])->toContain('GPTBot', 'Google-Extended', 'CCBot')
        ->and($robots['answer_crawlers'])->toContain('OAI-SearchBot');
});

it('decisión 14: el Super Admin los permite desde la consola y el cambio queda auditado', function () {
    actingAsPlatform();
    expect($this->getJson('/api/v1/platform/landing/crawlers')->assertOk()->json('data.allow_ai_training'))->toBeFalse();

    $this->putJson('/api/v1/platform/landing/crawlers', ['allow_ai_training' => true])->assertOk()->assertJsonPath('data.allow_ai_training', true);
    expect(tccAudited('Rastreadores de la landing', 'Rastreadores de entrenamiento de IA'))->toBeTrue();
    expect($this->putJson('/api/v1/platform/landing/crawlers', ['allow_ai_training' => true]))->toBeApiError(422, 'CFG-BR-01');

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/public/landing/robots')->assertOk()->assertJsonPath('data.allow_ai_training', true);
});

it('decisión 14: sin sesión de consola no se cambia', function () {
    $this->putJson('/api/v1/platform/landing/crawlers', ['allow_ai_training' => true])->assertUnauthorized();
});

it('alta con Google: sin claves el botón no se ofrece y el inicio responde 409', function () {
    $this->getJson('/api/v1/public/landing/google')->assertOk()->assertExactJson(['data' => ['available' => false]]);
    expect($this->postJson('/api/v1/public/landing/google/start', ['plan' => 'starter', 'cycle' => 'prueba']))->toBeApiError(409, 'GOOGLE_SIGNUP_UNAVAILABLE');
});

it('alta con Google: la consola guarda el ID y el secreto cifrado, no lo devuelve y audita cada campo', function () {
    actingAsPlatform();

    expect($this->putJson('/api/v1/platform/integrations/google-signup', ['enabled' => true, 'client_id' => TCC_CLIENT_ID]))->toBeApiError(422, 'CFG-GOOGLE-01');
    $this->putJson('/api/v1/platform/integrations/google-signup', ['enabled' => true, 'client_id' => 'no-es-un-id'])->assertUnprocessable()->assertJsonValidationErrors('client_id');

    $data = $this->putJson('/api/v1/platform/integrations/google-signup', ['enabled' => true, 'client_id' => TCC_CLIENT_ID, 'client_secret' => 'GOCSPX-secreto-de-prueba'])->assertOk()->json('data');
    expect($data['status'])->toBe('activa')->and($data['secret_hint'])->toBe('••••ueba')->and($data['redirect_uri'])->toEndWith('/software/alta-con-google')
        ->and(json_encode($data))->not->toContain('GOCSPX-secreto');

    $stored = (string) DB::connection('pgsql_platform')->table('platform_settings')->where('key', GoogleSignupSettings::KEY)->value('value');
    expect($stored)->not->toContain('GOCSPX-secreto')
        ->and(tccAudited('Alta con Google', 'Estado'))->toBeTrue()
        ->and(tccAudited('Alta con Google', 'ID de cliente'))->toBeTrue()
        ->and(tccAudited('Alta con Google', 'Secreto del cliente'))->toBeTrue();

    $this->getJson('/api/v1/platform/integrations/google-signup')->assertOk()->assertJsonPath('data.secret_set', true)->assertJsonMissingPath('data.client_secret');
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/public/landing/google')->assertOk()->assertJsonPath('data.available', true);
});

it('alta con Google: con el adaptador falso el correo verificado llega al formulario y el alta lo registra', function () {
    Http::preventStrayRequests();
    $ticket = tccTicket();

    expect($ticket['plan'])->toBe('starter')->and($ticket['cycle'])->toBe('prueba');
    $this->getJson("/api/v1/public/landing/google/tickets/{$ticket['ticket']}")->assertOk()->assertJsonPath('data.email', 'gerencia@andesgoogle.pe')->assertJsonPath('data.name', 'Rosa Mamani');

    expect($this->postJson('/api/v1/public/signups', tccSignupBody(['email' => 'otra@andesgoogle.pe', 'google_ticket' => $ticket['ticket']]), critical()))->toBeApiError(422, 'GOOGLE_SIGNUP_EXPIRED');

    $signup = $this->postJson('/api/v1/public/signups', tccSignupBody(['google_ticket' => $ticket['ticket']]), critical())->assertCreated()->json('data');
    $audit = DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where(['entity' => 'Alta landing', 'entity_id' => $signup['tenant']])->value('after_value');

    expect((string) $audit)->toContain('correo verificado con Google');
    $this->getJson("/api/v1/public/landing/google/tickets/{$ticket['ticket']}")->assertNotFound();
    expect(app(GoogleSignupSettings::class)->summary()['last_signup_at'])->not->toBeNull();
});

it('alta con Google: rechaza un estado vencido y un correo que Google no verificó', function () {
    tccGoogleOn();
    expect($this->postJson('/api/v1/public/landing/google/callback', ['code' => FakeGoogleIdentity::code('a@b.pe', 'A'), 'state' => str_repeat('x', 40)]))->toBeApiError(422, 'GOOGLE_SIGNUP_EXPIRED');

    $url = $this->postJson('/api/v1/public/landing/google/start', ['plan' => 'starter', 'cycle' => 'prueba'])->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    expect($this->postJson('/api/v1/public/landing/google/callback', ['code' => FakeGoogleIdentity::code('sin@verificar.pe', 'Sin', false), 'state' => $query['state']]))->toBeApiError(422, 'GOOGLE_EMAIL_UNVERIFIED');
    expect($this->postJson('/api/v1/public/landing/google/callback', ['code' => FakeGoogleIdentity::code('x@y.pe', 'X'), 'state' => $query['state']]))->toBeApiError(422, 'GOOGLE_SIGNUP_EXPIRED');
});
