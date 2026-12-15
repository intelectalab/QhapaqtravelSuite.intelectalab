<?php

use App\Domain\Integrations\Contracts\DnsResolver;
use App\Domain\Integrations\Fake\FakeDnsResolver;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Showcase\Acme\AcmeDomainProvisioner;
use App\Domain\Showcase\Acme\AcmeSettings;
use App\Domain\Showcase\Acme\CertificateHealth;
use App\Domain\Showcase\Contracts\DomainProvisioner;
use App\Jobs\RenewCertificates;
use App\Jobs\SendNotificationEmail;
use App\Jobs\SendPushNotification;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Tests\Feature\Fase3\D\FakeAcmeServer;

function acmeReady(): FakeAcmeServer
{
    $root = sys_get_temp_dir().'/fase3-d-'.Str::lower(Str::random(10));
    config([
        'integrations.drivers.domains' => 'acme',
        'certificates.directories.letsencrypt' => FakeAcmeServer::BASE.'/directory',
        'certificates.challenge_dir' => $root.'/acme',
        'certificates.certificates_dir' => $root.'/certificados',
        'certificates.poll_attempts' => 3,
        'sites.domain' => 'kipucontrol.test',
    ]);
    app(AcmeSettings::class)->save(['email' => 'ssl@kipucontrol.test', 'account_key' => null, 'account_url' => null], null);
    $dns = new FakeDnsResolver;
    app()->instance(DnsResolver::class, $dns);
    app()->instance(FakeDnsResolver::class, $dns);
    app()->forgetInstance(AcmeSettings::class);
    app()->instance(DomainProvisioner::class, app(AcmeDomainProvisioner::class));
    $server = new FakeAcmeServer($root.'/acme');
    Sleep::fake();
    Http::preventStrayRequests();
    Http::fake(fn (Request $request) => $server->handle($request));

    return $server;
}

function acmeDomain(string $host, array $values = []): object
{
    return withinTenant(tenantA(), function () use ($host, $values): object {
        $id = (string) Str::uuid7();
        DB::table('cms_site_domains')->insert(['id' => $id, 'host' => $host, 'purpose' => 'principal', 'status' => 'pendiente_dns', 'verify_token' => 'tok'.Str::lower(Str::random(20)), 'ssl_status' => 'pendiente', ...$values]);

        return DB::table('cms_site_domains')->where('id', $id)->first();
    });
}

function acmeHealthTitles(): array
{
    $settings = app(AcmeSettings::class);
    $settings->values();
    $settings->probe();
    app()->instance(AcmeSettings::class, $settings);

    try {
        return withPlatformSeeingTenant(fn () => collect(app(CertificateHealth::class)->issues())->pluck('title')->all());
    } finally {
        app()->forgetInstance(AcmeSettings::class);
    }
}

function acmeRow(string $id): object
{
    return withinTenant(tenantA(), fn () => DB::table('cms_site_domains')->where('id', $id)->first());
}

beforeEach(fn () => lockShowcase());

it('con el emisor real (ACME HTTP-01) un dominio verificado obtiene su certificado y queda listo para Nginx', function () {
    $server = acmeReady();
    $host = 'www.andes-'.Str::lower(Str::random(6)).'.pe';
    actingAsSeed('U02');

    $created = $this->postJson('/api/v1/cms/domains', ['host' => $host])->assertOk()->json('data');
    $txt = collect($created['dns'])->firstWhere('type', 'TXT');
    expect($txt['name'])->toBe("_kipucontrol-verify.{$host}")
        ->and(collect($created['dns'])->firstWhere('role', 'apuntar'))->toMatchArray(['type' => 'CNAME', 'value' => 'sites.kipucontrol.test']);

    app(FakeDnsResolver::class)->put($txt['name'], '"'.$txt['value'].'"');
    $this->postJson("/api/v1/cms/domains/{$created['id']}/verify")->assertOk()->assertJsonPath('data.status', 'verificado')->assertJsonPath('data.ssl_status', 'emitido');

    $row = acmeRow($created['id']);
    $dir = config('certificates.certificates_dir').'/'.$host;
    $leaf = openssl_x509_parse((string) file_get_contents($dir.'/fullchain.pem'));

    expect($row->ssl_status)->toBe('emitido')
        ->and(Carbon::parse($row->ssl_expires_at)->toDateString())->toBe(Carbon::createFromTimestampUTC($leaf['validTo_time_t'])->toDateString())
        ->and(Carbon::parse($row->ssl_expires_at)->isAfter(now()->addDays(80)))->toBeTrue()
        ->and($leaf['subject']['CN'])->toBe($host)
        ->and($server->csrHostMentions)->toBe(2)
        ->and(openssl_x509_check_private_key((string) file_get_contents($dir.'/fullchain.pem'), (string) file_get_contents($dir.'/privkey.pem')))->toBeTrue()
        ->and($server->challengeSeen)->not->toBeNull()->toEndWith('.'.$server->thumbprint)
        ->and(glob(config('certificates.challenge_dir').'/.well-known/acme-challenge/*'))->toBe([])
        ->and($server->orders)->toBe([$host])
        ->and(app(AcmeSettings::class)->account())->toBe(FakeAcmeServer::BASE.'/acct/1')
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Dominio')->where('entity_id', $host)->pluck('action')->sort()->values()->all()))->toBe(['agregar', 'emitir_ssl', 'verificar']);
});

it('reintenta una vez si el emisor rechaza el nonce y reutiliza la cuenta ya registrada', function () {
    $server = acmeReady();
    $server->mode = 'nonce';
    app(AcmeSettings::class)->privateKey();
    app(AcmeSettings::class)->rememberAccount(FakeAcmeServer::BASE.'/acct/1');
    $domain = acmeDomain('reservas-'.Str::lower(Str::random(6)).'.example.com', ['status' => 'verificado', 'verified_at' => now()]);

    $result = app(DomainProvisioner::class)->issueCertificate((string) $domain->host);

    expect($result['error'])->toBeNull()
        ->and($result['ok'])->toBeTrue()
        ->and($server->badNonces)->toBe(1)
        ->and($server->accounts)->toBe(0);
});

it('un fallo deja el SSL en error con el motivo en last_error, avisa a la agencia al renovar y a la consola', function () {
    $server = acmeReady();
    $server->mode = 'invalid';
    $host = 'tours-'.Str::lower(Str::random(6)).'.example.com';
    $domain = acmeDomain($host, ['status' => 'pendiente_dns']);
    app(FakeDnsResolver::class)->put("_kipucontrol-verify.{$host}", 'kipucontrol-verify='.$domain->verify_token);
    actingAsSeed('U02');

    $this->postJson("/api/v1/cms/domains/{$domain->id}/verify")->assertOk()->assertJsonPath('data.ssl_status', 'error')->assertJsonPath('data.error', fn ($error) => str_contains((string) $error, 'no pudo validar el dominio'));
    $row = acmeRow($domain->id);

    expect($row->status)->toBe('verificado')
        ->and($row->ssl_status)->toBe('error')
        ->and($row->last_error)->toContain('apunte a nuestro servidor')->toContain('Connection refused')
        ->and(acmeHealthTitles())->toContain("No se pudo emitir el certificado de {$host}");

    $server->mode = 'ok';
    $this->postJson("/api/v1/cms/domains/{$domain->id}/verify")->assertOk()->assertJsonPath('data.ssl_status', 'emitido')->assertJsonPath('data.error', null);
    expect(acmeRow($domain->id))->ssl_status->toBe('emitido')->last_error->toBeNull()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Dominio')->where('entity_id', $host)->where('action', 'reintentar_ssl')->count()))->toBe(1);
    expect($this->postJson("/api/v1/cms/domains/{$domain->id}/verify"))->toBeApiError(409, 'VT-11');

    $console = 'consola-'.Str::lower(Str::random(6)).'.example.com';
    DB::connection('pgsql_platform')->table('cms_site_domains')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => tenantA()->getKey(), 'host' => $console, 'purpose' => 'principal', 'status' => 'verificado', 'verified_at' => now(), 'verify_token' => 'tok-consola-1234', 'ssl_status' => 'error', 'last_error' => 'El emisor no pudo validar el dominio.']);
    actingAsPlatform();
    $feed = $this->getJson('/api/v1/platform/notifications')->assertOk()->json('data');
    expect(collect($feed)->firstWhere('subject', "No se pudo emitir el certificado de {$console}"))->toMatchArray(['event_code' => 'certificado', 'href' => CertificateHealth::HREF, 'tone' => 'bad']);
});

it('la renovación ocurre sola antes del vencimiento con el emisor real', function () {
    lockScheduledJobs();
    Queue::fake([SendNotificationEmail::class, SendPushNotification::class]);
    acmeReady();
    $due = acmeDomain('vence-'.Str::lower(Str::random(6)).'.example.com', ['status' => 'verificado', 'verified_at' => now()->subMonths(3), 'ssl_status' => 'emitido', 'ssl_expires_at' => now()->addDays(10)]);

    expect(IntegrationReadiness::usable('domains'))->toBeTrue()
        ->and(collect(acmeHealthTitles())->first(fn ($title) => str_contains((string) $title, (string) $due->host)))->toContain('vence el');

    $runs = fn () => DB::connection('pgsql_audit')->table('sys_job_runs')->where('tenant_id', tenantA()->getKey())->where('job_class', RenewCertificates::class);
    $before = $runs()->pluck('id')->all();
    dispatch_sync((new RenewCertificates)->forTenant((string) tenantA()->getKey()));
    $run = $runs()->whereNotIn('id', $before)->orderByDesc('id')->first(['status', 'result']);

    expect($run?->result)->toBe('1 certificado renovado')
        ->and(acmeRow($due->id)->ssl_status)->toBe('emitido')
        ->and(Carbon::parse(acmeRow($due->id)->ssl_expires_at)->isAfter(now()->addDays(80)))->toBeTrue()
        ->and(collect(acmeHealthTitles())->first(fn ($title) => str_contains((string) $title, (string) $due->host)))->toBeNull();
});

it('sin el TXT de verificación el dominio sigue esperando y el mensaje dice qué registro falta', function () {
    acmeReady();
    $domain = acmeDomain('sin-txt-'.Str::lower(Str::random(6)).'.example.com');

    $check = app(DomainProvisioner::class)->verify((string) $domain->host, (string) $domain->verify_token);

    expect($check['ok'])->toBeFalse()
        ->and($check['error'])->toContain("_kipucontrol-verify.{$domain->host}")->toContain('kipucontrol-verify='.$domain->verify_token);
    Http::assertNothingSent();
});
