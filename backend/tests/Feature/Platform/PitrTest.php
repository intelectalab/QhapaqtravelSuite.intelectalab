<?php

declare(strict_types=1);

use App\Domain\Platform\Backups\PgBackRestConfig;
use App\Domain\Platform\Backups\PitrStatus;
use App\Domain\Platform\Support\BackupSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    DB::connection('pgsql_platform')->table('platform_settings')->where('key', 'backups')->delete();
    $this->pitrRoot = sys_get_temp_dir().'/kipu-pitr-'.Str::lower(Str::random(8));
    File::ensureDirectoryExists($this->pitrRoot);
    config(['backups.pgbackrest_status_path' => $this->pitrRoot.'/info.json', 'backups.pgbackrest_conf_path' => $this->pitrRoot.'/conf.d']);
});

afterEach(function () {
    File::deleteDirectory($this->pitrRoot);
    CarbonImmutable::setTestNow();
});

it('la configuración sin destino solo tiene repo1', function () {
    $conf = app(PgBackRestConfig::class)->render(['type' => 'none'], BackupSettings::RETENTION, 'secreto-de-prueba');

    expect($conf)->toContain('repo1-path=/var/lib/pgbackrest')
        ->and($conf)->toContain('repo1-retention-full=2')
        ->and($conf)->toContain('[kipucontrol]')
        ->and($conf)->toContain('pg1-path=/var/lib/postgresql/data')
        ->and($conf)->not->toContain('repo2')
        ->and($conf)->not->toContain('secreto-de-prueba');
});

it('con S3 agrega repo2 cifrado con retención 4', function () {
    $conf = app(PgBackRestConfig::class)->render([
        'type' => 's3', 'endpoint' => 'https://s3.us-west-004.backblazeb2.com', 'bucket' => 'kipu-respaldos', 'region' => 'us-west-004',
        'access_key' => 'KEYID', 'secret_key' => 'SECRETO', 'prefix' => 'kipucontrol',
    ], BackupSettings::RETENTION, 'clave-del-repositorio');

    expect($conf)->toContain('repo2-type=s3')
        ->and($conf)->toContain('repo2-s3-endpoint=s3.us-west-004.backblazeb2.com')
        ->and($conf)->toContain('repo2-s3-bucket=kipu-respaldos')
        ->and($conf)->toContain('repo2-path=/kipucontrol/pgbackrest')
        ->and($conf)->toContain('repo2-retention-full=4')
        ->and($conf)->toContain('repo2-cipher-type=aes-256-cbc')
        ->and($conf)->toContain('repo2-cipher-pass=clave-del-repositorio')
        ->and($conf)->toContain('repo2-s3-uri-style=path');
});

it('con SFTP usa la clave SSH como archivo aparte y sin clave no agrega repo2', function () {
    $config = app(PgBackRestConfig::class);
    $withKey = ['type' => 'sftp', 'host' => 'respaldos.ejemplo.pe', 'port' => 22, 'username' => 'kipu', 'path' => '/copias', 'private_key' => "-----BEGIN OPENSSH PRIVATE KEY-----\nabc\n-----END OPENSSH PRIVATE KEY-----", 'password' => ''];
    $files = $config->files($withKey, BackupSettings::RETENTION, 'pase');

    expect($files['kipucontrol.conf'])->toContain('repo2-type=sftp')
        ->and($files['kipucontrol.conf'])->toContain('repo2-path=/copias/pgbackrest')
        ->and($files['kipucontrol.conf'])->toContain('repo2-sftp-private-key-file=/etc/pgbackrest/conf.d/repo2-sftp.key')
        ->and($files['kipucontrol.conf'])->not->toContain('BEGIN OPENSSH')
        ->and($files[PgBackRestConfig::SFTP_KEY_FILE])->toContain('BEGIN OPENSSH')
        ->and($config->render([...$withKey, 'private_key' => '', 'password' => 'clave'], BackupSettings::RETENTION, 'pase'))->not->toContain('repo2')
        ->and($config->repo2Supported([...$withKey, 'private_key' => '', 'password' => 'clave']))->toBeFalse();
});

it('sync-config escribe la configuración con permisos restringidos y la renueva al cambiar el destino', function () {
    actingAsPlatform();

    $this->artisan('backups:sync-config')->assertSuccessful();
    $path = $this->pitrRoot.'/conf.d/kipucontrol.conf';

    expect(file_get_contents($path))->not->toContain('repo2')
        ->and(substr(sprintf('%o', fileperms($path)), -4))->toBe('0640');

    $this->putJson('/api/v1/platform/backups/destination', [
        'type' => 's3', 'bucket' => 'kipu-respaldos', 'region' => 'us-east-1', 'access_key' => 'AKIAPRUEBA', 'secret_key' => 'secreto-s3',
    ])->assertOk();

    expect(file_get_contents($path))->toContain('repo2-type=s3')
        ->and(file_get_contents($path))->toContain('repo2-cipher-pass='.app(BackupSettings::class)->cipherPass());
});

it('lee el estado desde info.json y marca stale a los 15 minutos', function () {
    copy(base_path('tests/Fixtures/pgbackrest-info.json'), $this->pitrRoot.'/info.json');

    $this->travelTo(CarbonImmutable::parse('2026-12-08T09:05:00+00:00'));
    $fresh = app(PitrStatus::class)->read();

    expect($fresh['available'])->toBeTrue()
        ->and($fresh['stale'])->toBeFalse()
        ->and($fresh['last_archived_at'])->toBe('2026-12-08T08:58:00+00:00')
        ->and($fresh['recoverable_from'])->toBe(CarbonImmutable::createFromTimestamp(1765004400)->toIso8601String())
        ->and($fresh['last_full_at'])->toBe(CarbonImmutable::createFromTimestamp(1765004520)->toIso8601String())
        ->and($fresh['last_backup']['type'])->toBe('diff')
        ->and($fresh['repos'])->toBe([
            ['name' => 'Servidor', 'status' => 'ok', 'encrypted' => false],
            ['name' => 'Destino externo', 'status' => 'ok', 'encrypted' => true],
        ]);

    $this->travelTo(CarbonImmutable::parse('2026-12-08T09:14:00+00:00'));
    expect(app(PitrStatus::class)->read()['stale'])->toBeTrue();
});

it('marca stale si el último envío de WAL falló después del último correcto', function () {
    $status = json_decode((string) file_get_contents(base_path('tests/Fixtures/pgbackrest-info.json')), true);
    $status['archiver']['last_failed_time'] = '2026-12-08T08:59:00+00:00';
    $status['archiver']['last_failed_wal'] = '000000010000000000000043';
    file_put_contents($this->pitrRoot.'/info.json', json_encode($status));
    $this->travelTo(CarbonImmutable::parse('2026-12-08T09:01:00+00:00'));

    $read = app(PitrStatus::class)->read();

    expect($read['stale'])->toBeTrue()
        ->and($read['last_failed_wal'])->toBe('000000010000000000000043');
});

it('sin info.json available es false y la consola no dice al día', function () {
    $read = app(PitrStatus::class)->read();

    expect($read['available'])->toBeFalse()
        ->and($read['stale'])->toBeTrue()
        ->and($read['message'])->toContain('no está corriendo');
});
