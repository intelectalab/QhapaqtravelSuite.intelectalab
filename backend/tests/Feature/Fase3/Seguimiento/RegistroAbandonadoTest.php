<?php

use App\Jobs\RecoverAbandonedSignups;
use App\Jobs\SendPlainMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/SeguimientoHelpers.php';

beforeEach(fn () => segCleanSlate());

function pendingSignup(array $overrides = []): array
{
    return test()->postJson('/api/v1/public/signups', [
        'plan' => 'starter', 'cycle' => 'mensual', 'admin_name' => 'Lucía Quispe', 'email' => 'lucia@andesnuevos.pe', 'password' => 'Machu-Picchu-2026',
        'commercial_name' => 'Andes Nuevos', 'ruc' => segRuc('2060777111'), 'city' => 'Cusco', 'business_type' => 'Operador turístico', 'doc_type' => 'factura',
        'accept_terms' => true, 'terms_version' => '0.9', 'marketing_consent' => true, ...$overrides,
    ], critical())->assertCreated()->json('data');
}

function ageSignup(string $code, float $hours): void
{
    $at = now()->subMinutes((int) ($hours * 60));
    DB::connection('pgsql_platform')->update("update tenants set created_at = ?, settings = jsonb_set(settings, '{signup,created_at}', to_jsonb(?::text)) where code = ?", [$at, $at->toIso8601String(), $code]);
}

function recoverSignups(): array
{
    Queue::fake();
    app()->call([new RecoverAbandonedSignups, 'handle']);

    return Queue::pushed(SendPlainMail::class)->values()->all();
}

function mailText(object $mail): string
{
    return implode("\n", array_map(fn (mixed $value): string => is_string($value) ? $value : '', (array) $mail));
}

it('LND-09: recuerda a la hora y a las 24 horas, una sola vez cada uno, con un enlace que retoma el registro', function () {
    $signup = pendingSignup();
    expect(recoverSignups())->toBe([]);

    ageSignup($signup['tenant'], 1.1);
    $first = recoverSignups();
    expect($first)->toHaveCount(1)->and(recoverSignups())->toBe([]);
    $text = mailText($first[0]);
    expect($text)->toContain('lucia@andesnuevos.pe')->toContain($signup['totals']['total'])->and(preg_match('~/software/bienvenido/(\S+)~', $text, $match))->toBe(1);
    expect($this->getJson("/api/v1/public/signups/{$match[1]}")->assertOk()->json('data.agency'))->toBe('Andes Nuevos');
    $this->getJson("/api/v1/public/signups/{$signup['token']}")->assertOk();

    ageSignup($signup['tenant'], 24.2);
    $second = recoverSignups();
    expect($second)->toHaveCount(1)->and(mailText($second[0]))->toContain('último recordatorio')->and(recoverSignups())->toBe([]);
    $this->getJson("/api/v1/public/signups/{$signup['token']}")->assertOk()->assertJsonPath('data.reminders', false);
});

it('LND-09: no escribe sin consentimiento, a quien ya pagó, a la prueba gratuita ni a registros de hace más de dos días', function (array $overrides, float $hours, bool $pay) {
    $signup = pendingSignup($overrides);

    if ($pay) {
        $this->postJson("/api/v1/public/signups/{$signup['token']}/checkout", ['method' => 'tarjeta', 'card_token' => 'tok_ok_4242'], critical())->assertOk();
    }

    ageSignup($signup['tenant'], $hours);
    expect(recoverSignups())->toBe([]);
})->with([
    'sin consentimiento' => [['marketing_consent' => false], 2, false],
    'pagado' => [[], 2, true],
    'prueba' => [['cycle' => 'prueba'], 2, false],
    'antiguo' => [[], 50, false],
]);

it('LND-09: la persona puede detener los recordatorios desde su enlace', function () {
    $signup = pendingSignup();
    $this->getJson("/api/v1/public/signups/{$signup['token']}")->assertOk()->assertJsonPath('data.reminders', true);
    $this->postJson("/api/v1/public/signups/{$signup['token']}/reminders/stop", [], critical())->assertOk();
    $this->postJson("/api/v1/public/signups/{$signup['tenant']}.falso/reminders/stop", [], critical())->assertNotFound();

    ageSignup($signup['tenant'], 2);
    expect(recoverSignups())->toBe([]);
    $this->getJson("/api/v1/public/signups/{$signup['token']}")->assertJsonPath('data.reminders', false);
});
