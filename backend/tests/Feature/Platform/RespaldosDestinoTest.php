<?php

declare(strict_types=1);

use App\Domain\Platform\Backups\BackupStoreFactory;
use App\Domain\Platform\Backups\FakeBackupStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    FakeBackupStore::reset();
    DB::connection('pgsql_platform')->table('platform_settings')->where('key', 'backups')->delete();
    $this->confRoot = sys_get_temp_dir().'/kipu-destino-'.Str::lower(Str::random(8));
    config(['backups.pgbackrest_conf_path' => $this->confRoot]);
});

afterEach(function () {
    FakeBackupStore::reset();
    File::deleteDirectory($this->confRoot);
});

function backupsSettingsRaw(): string
{
    return (string) DB::connection('pgsql_platform')->table('platform_settings')->where('key', 'backups')->value('value');
}

it('guarda el destino SFTP con la clave cifrada y nunca la devuelve', function () {
    actingAsPlatform();
    $key = "-----BEGIN OPENSSH PRIVATE KEY-----\nclave-de-prueba-que-no-debe-salir-9F3K\n-----END OPENSSH PRIVATE KEY-----";

    $response = $this->putJson('/api/v1/platform/backups/destination', [
        'type' => 'sftp', 'host' => 'respaldos.ejemplo.pe', 'port' => 2222, 'username' => 'kipu', 'path' => '/copias', 'private_key' => $key,
    ])->assertOk();

    expect($response->json('data.type'))->toBe('sftp')
        ->and($response->json('data.options.private_key_set'))->toBeTrue()
        ->and($response->json('data.options.port'))->toBe(2222)
        ->and($response->getContent())->not->toContain('clave-de-prueba')
        ->and(backupsSettingsRaw())->not->toContain('clave-de-prueba')
        ->and($this->getJson('/api/v1/platform/backups/destination')->assertOk()->getContent())->not->toContain('clave-de-prueba');

    $audit = DB::connection('pgsql_platform')->table('audit_events')->where('action', 'destino_respaldo_cambiado')->latest('occurred_at')->first();

    expect($audit)->not->toBeNull()
        ->and((string) $audit->after_value)->toContain('SFTP kipu@respaldos.ejemplo.pe:2222/copias')
        ->and(json_encode($audit))->not->toContain('clave-de-prueba');
});

it('el destino S3 incompleto responde 422 con lo que falta', function () {
    actingAsPlatform();

    $this->putJson('/api/v1/platform/backups/destination', ['type' => 's3', 'bucket' => 'kipu-respaldos', 'access_key' => 'AKIA'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'BACKUP_DESTINATION_INCOMPLETE');
});

it('probar conexión con el Fake que falla devuelve ok false y el mensaje', function () {
    actingAsPlatform();
    $this->putJson('/api/v1/platform/backups/destination', ['type' => 'fake', 'label' => 'pruebas'])->assertOk();
    FakeBackupStore::$failOn = 'probe';

    $response = $this->postJson('/api/v1/platform/backups/destination/test')->assertOk();

    expect($response->json('data.test.ok'))->toBeFalse()
        ->and($response->json('data.test.message'))->toContain('No pude escribir un archivo de prueba')
        ->and($response->json('data.verified_at'))->toBeNull();

    FakeBackupStore::$failOn = null;
    $ok = $this->postJson('/api/v1/platform/backups/destination/test')->assertOk();

    expect($ok->json('data.test.ok'))->toBeTrue()
        ->and($ok->json('data.verified_at'))->not->toBeNull();
});

it('genera las claves age y la privada no queda guardada en ninguna parte', function () {
    actingAsPlatform();

    $response = $this->postJson('/api/v1/platform/backups/keys')->assertOk();
    $private = (string) $response->json('data.private_key');

    expect($private)->toStartWith('AGE-SECRET-KEY-1')
        ->and($response->json('data.keys.public_key'))->toStartWith('age1')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(DB::connection('pgsql_platform')->table('platform_settings')->where('value', 'like', '%'.$private.'%')->exists())->toBeFalse()
        ->and(DB::connection('pgsql_platform')->table('audit_events')->where('after_value', 'like', '%AGE-SECRET-KEY%')->orWhere('before_value', 'like', '%AGE-SECRET-KEY%')->exists())->toBeFalse()
        ->and($this->getJson('/api/v1/platform/backups/destination')->getContent())->not->toContain('AGE-SECRET-KEY');
});

it('reemplazar claves sin confirm_replace responde 422', function () {
    actingAsPlatform();
    $first = $this->postJson('/api/v1/platform/backups/keys')->assertOk()->json('data.keys.public_key');

    $this->postJson('/api/v1/platform/backups/keys')->assertStatus(422)->assertJsonPath('code', 'BACKUP_KEYS_EXIST');

    $second = $this->postJson('/api/v1/platform/backups/keys', ['confirm_replace' => true])->assertOk()->json('data.keys.public_key');

    expect($second)->not->toBe($first);
});

it('en producción el tipo fake se rechaza al arrancar', function () {
    actingAsPlatform();
    $this->putJson('/api/v1/platform/backups/destination', ['type' => 'fake'])->assertOk();
    config(['integrations.require_real' => true]);

    expect(fn () => app(BackupStoreFactory::class)->remote())->toThrow(RuntimeException::class, 'no se puede usar en producción');

    $this->putJson('/api/v1/platform/backups/destination', ['type' => 'fake', 'label' => 'otro'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'BACKUP_DESTINATION_INVALID');
});

it('la retención se ajusta con límites y queda auditada', function () {
    actingAsPlatform();

    $this->putJson('/api/v1/platform/backups/retention', ['daily_local' => 1])->assertStatus(422);

    $response = $this->putJson('/api/v1/platform/backups/retention', ['daily_local' => 10, 'daily_remote' => 60])->assertOk();

    expect($response->json('data.retention'))->toBe(['daily_local' => 10, 'daily_remote' => 60, 'pitr_full_local' => 2, 'pitr_full_remote' => 4])
        ->and(DB::connection('pgsql_platform')->table('audit_events')->where('entity_id', 'Copias diarias en el servidor')->where('after_value', '10')->exists())->toBeTrue();
});

it('las rutas de respaldo de la consola no son para usuarios de agencia', function () {
    actingAsSeed('U01');

    expect($this->getJson('/api/v1/platform/backups/destination')->status())->toBeIn([401, 403]);
});

it('con SFTP por contraseña la consola sabe que la copia continua queda solo en el servidor', function () {
    actingAsPlatform();

    $password = $this->putJson('/api/v1/platform/backups/destination', ['type' => 'sftp', 'host' => 'respaldos.ejemplo.pe', 'port' => 22, 'username' => 'kipu', 'path' => '/copias', 'password' => 'clave-sftp'])->assertOk();
    $summary = $this->getJson('/api/v1/platform/backups')->assertOk();
    $s3 = $this->putJson('/api/v1/platform/backups/destination', ['type' => 's3', 'endpoint' => 'https://s3.us-west-004.backblazeb2.com', 'bucket' => 'kipu-respaldos', 'region' => 'us-west-004', 'access_key' => 'KEYID', 'secret_key' => 'SECRETO'])->assertOk();

    expect($password->json('data.pitr_remote'))->toBeFalse()
        ->and($summary->json('data.summary.destination.pitr_remote'))->toBeFalse()
        ->and($s3->json('data.pitr_remote'))->toBeTrue();
});

it('la ficha de agencia de la consola muestra su último respaldo propio', function () {
    $tenant = tenantA()->getKey();
    DB::connection('pgsql_platform')->table('tenant_backups')->insert([
        ['tenant_id' => $tenant, 'code' => 'RSP-0901', 'trigger' => 'manual', 'status' => 'disponible', 'size_bytes' => 2048, 'finished_at' => now()->subDays(2), 'created_at' => now()->subDays(2)],
        ['tenant_id' => $tenant, 'code' => 'RSP-0902', 'trigger' => 'programado', 'status' => 'fallido', 'size_bytes' => null, 'finished_at' => now()->subDay(), 'created_at' => now()->subDay()],
    ]);
    actingAsPlatform();

    $backup = $this->getJson('/api/v1/platform/tenants/'.tenantA()->code)->assertOk()->json('data.backup');

    expect($backup['last']['code'])->toBe('RSP-0902')
        ->and($backup['last']['status'])->toBe('fallido')
        ->and($backup['last_ok']['code'])->toBe('RSP-0901')
        ->and($backup['last_ok']['size_bytes'])->toBe(2048);
});
