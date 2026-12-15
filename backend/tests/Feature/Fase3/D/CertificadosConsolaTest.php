<?php

use App\Domain\Showcase\Acme\AcmeSettings;
use App\Domain\Showcase\Contracts\CertificateProbe;
use App\Jobs\CheckPlatformCertificates;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

function certificatesVersion(): string
{
    return 'W/"'.app(AcmeSettings::class)->version().'"';
}

function certificatesBody(array $override = []): array
{
    return ['directory' => 'letsencrypt', 'email' => 'ssl@kipucontrol.test', 'alert_days' => 21, 'wildcard_mode' => 'manual', 'wildcard_provider' => '', 'wildcard_owner' => 'Geraldine (operaciones)', ...$override];
}

beforeEach(function () {
    lockShowcase();
    $this->withoutMiddleware(ThrottleRequests::class);
    $root = sys_get_temp_dir().'/fase3-d-consola-'.Str::lower(Str::random(8));
    config(['sites.domain' => 'kipucontrol.test', 'certificates.challenge_dir' => $root.'/acme', 'certificates.certificates_dir' => $root.'/certificados', 'certificates.directories.letsencrypt' => 'https://acme.prueba/directory']);
    Http::preventStrayRequests();
});

it('la consola muestra el emisor, los dominios por estado y el comodín sin exponer la llave de la cuenta', function () {
    actingAsPlatform();
    app(AcmeSettings::class)->privateKey();

    $data = $this->getJson('/api/v1/platform/integrations/certificates')->assertOk()->json('data');

    expect($data)->toHaveKeys(['driver', 'real', 'settings', 'counts', 'attention', 'wildcard', 'paths', 'lock_version', 'reserved'])
        ->and($data['settings'])->toMatchArray(['directory' => 'letsencrypt', 'alert_days' => 14, 'wildcard_mode' => 'manual'])
        ->and($data['wildcard']['host'])->toBe('*.kipucontrol.test')
        ->and($data['cname_target'])->toBe('sites.kipucontrol.test')
        ->and($data['reserved'])->toContain('www')
        ->and(json_encode($data))->not->toContain('account_key')->not->toContain('PRIVATE KEY');
});

it('guardar los ajustes pide If-Match, valida el responsable del comodín manual y audita cada campo', function () {
    actingAsPlatform();
    $url = '/api/v1/platform/integrations/certificates';

    expect($this->putJson($url, certificatesBody()))->toBeApiError(428, 'IF_MATCH_REQUIRED')
        ->and($this->withHeader('If-Match', 'W/"9999"')->putJson($url, certificatesBody()))->toBeApiError(409, 'STALE_VERSION')
        ->and($this->withHeader('If-Match', certificatesVersion())->putJson($url, certificatesBody(['wildcard_owner' => ''])))->toBeApiError(422, 'CFG-CERT-02')
        ->and($this->withHeader('If-Match', certificatesVersion())->putJson($url, certificatesBody(['directory' => 'otro', 'directory_url' => 'http://inseguro'])))->toBeApiError(422, 'CFG-CERT-01')
        ->and($this->withHeader('If-Match', certificatesVersion())->putJson($url, certificatesBody(['alert_days' => 90])))->toBeApiError(422, null);

    $saved = $this->withHeader('If-Match', certificatesVersion())->putJson('/api/v1/platform/integrations/certificates', certificatesBody())->assertOk()->json('data');

    expect($saved['settings'])->toMatchArray(['email' => 'ssl@kipucontrol.test', 'alert_days' => 21, 'wildcard_owner' => 'Geraldine (operaciones)'])
        ->and(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity', 'Certificados')->where('entity_id', 'Días de aviso antes del vencimiento')->value('after_value'))->toBe('21')
        ->and($this->withHeader('If-Match', certificatesVersion())->putJson($url, certificatesBody()))->toBeApiError(422, 'CFG-BR-01');
});

it('probar el emisor revisa el directorio ACME y las carpetas, y lo registra', function () {
    actingAsPlatform();
    app(AcmeSettings::class)->save(['email' => 'ssl@kipucontrol.test'], null);
    Http::fakeSequence('acme.prueba/directory')->push(['newNonce' => 'https://acme.prueba/n', 'newAccount' => 'https://acme.prueba/a', 'newOrder' => 'https://acme.prueba/o'])->push('caído', 503);

    $ok = $this->postJson('/api/v1/platform/integrations/certificates/test')->assertOk()->json('data');

    expect($ok['ok'])->toBeTrue()
        ->and($ok['message'])->toContain('acme.prueba')
        ->and(is_dir(config('certificates.challenge_dir').'/.well-known/acme-challenge'))->toBeTrue()
        ->and($ok['overview']['test_ok'])->toBeTrue();

    app(AcmeSettings::class)->save(['email' => ''], null);
    $bad = $this->postJson('/api/v1/platform/integrations/certificates/test')->assertOk()->json('data');

    expect($bad['ok'])->toBeFalse()
        ->and($bad['message'])->toContain('Falta el correo')->toContain('503')
        ->and(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity', 'Certificados')->where('action', 'probar')->count())->toBe(2);
});

it('el comodín por vencer avisa en la consola con su responsable', function () {
    app(AcmeSettings::class)->save(['wildcard_mode' => 'manual', 'wildcard_owner' => 'Geraldine (operaciones)', 'alert_days' => 14], null);
    app()->instance(CertificateProbe::class, new class implements CertificateProbe
    {
        public array $hosts = [];

        public function expiry(string $host): array
        {
            $this->hosts[] = $host;

            return ['ok' => true, 'expires_at' => now()->addDays(5)->toIso8601String(), 'subject' => '*.kipucontrol.test', 'error' => null];
        }
    });

    $job = new CheckPlatformCertificates;
    $job->handle();

    expect((string) $job->runResult)->toContain('Comodín vigente hasta')
        ->and($job->runWarning)->not->toBeNull()
        ->and(app(CertificateProbe::class)->hosts)->toBe(['sites.kipucontrol.test']);

    actingAsPlatform();
    $alert = collect($this->getJson('/api/v1/platform/notifications')->assertOk()->json('data'))->first(fn (array $item): bool => str_contains((string) $item['subject'], 'comodín'));

    expect($alert)->not->toBeNull()
        ->and($alert['subject'])->toContain('*.kipucontrol.test')
        ->and($alert['body'])->toBe('Renovación manual a cargo de Geraldine (operaciones)')
        ->and($alert['tone'])->toBe('bad');
});
