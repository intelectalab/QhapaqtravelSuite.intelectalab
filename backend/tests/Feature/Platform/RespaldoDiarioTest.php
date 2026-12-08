<?php

declare(strict_types=1);

use App\Console\Commands\BackupsDaily;
use App\Domain\Platform\Backups\BackupRetention;
use App\Domain\Platform\Backups\BackupStoreFactory;
use App\Domain\Platform\Backups\FakeBackupStore;
use App\Domain\Platform\Support\BackupSettings;
use App\Jobs\RunDailyBackup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    FakeBackupStore::reset();
    DB::connection('pgsql_platform')->table('platform_settings')->where('key', 'backups')->delete();
    $this->backupRoot = sys_get_temp_dir().'/kipu-diaria-'.Str::lower(Str::random(8));
    config(['backups.local_path' => $this->backupRoot.'/diarias', 'backups.work_path' => $this->backupRoot.'/trabajo', 'backups.pgbackrest_conf_path' => $this->backupRoot.'/conf.d']);
    Storage::fake('local');
    Storage::disk('local')->put('tenants/'.tenantA()->getKey().'/productos/foto.jpg', 'foto de prueba');
});

afterEach(function () {
    FakeBackupStore::reset();
    File::deleteDirectory($this->backupRoot);
});

function lastPlatformBackup(): object
{
    return DB::connection('pgsql_platform')->table('platform_backups')->where('kind', 'diaria')->orderByDesc('started_at')->orderByDesc('id')->first();
}

it('crea una copia ok con counts por tabla y checksum', function () {
    $this->artisan('backups:daily')->assertSuccessful();

    $row = lastPlatformBackup();
    $details = json_decode((string) $row->details, true);
    $listing = Process::run(['tar', '-tf', (string) $row->local_path])->output();

    expect($row->status)->toBe('ok')
        ->and($row->checksum)->toBe(hash_file('sha256', (string) $row->local_path))
        ->and((int) $row->size_bytes)->toBe(filesize((string) $row->local_path))
        ->and($details['counts']['tenants'])->toBeGreaterThan(1)
        ->and($details['counts'])->toHaveKey('crm_clients')
        ->and($details['encrypted'])->toBeFalse()
        ->and($details['files']['count'])->toBe(1)
        ->and(collect($details['steps'])->every(fn (array $step): bool => $step['ok']))->toBeTrue()
        ->and($listing)->toContain('./bases/kipucontrol.dump')
        ->and($listing)->toContain('./archivos/tenants/'.tenantA()->getKey().'/productos/foto.jpg')
        ->and(is_dir($this->backupRoot.'/trabajo') ? File::directories($this->backupRoot.'/trabajo') : [])->toBe([]);
});

it('con clave pública el archivo no es legible como tar', function () {
    $keys = Process::run(['age-keygen'])->output();
    preg_match('/public key: (age1[0-9a-z]+)/', $keys, $public);
    app(BackupSettings::class)->storePublicKey($public[1], (string) platformUser()->getKey());
    $identity = $this->backupRoot.'/clave.txt';
    File::ensureDirectoryExists($this->backupRoot);
    file_put_contents($identity, $keys);

    $this->artisan('backups:daily')->assertSuccessful();

    $row = lastPlatformBackup();
    $head = (string) file_get_contents((string) $row->local_path, false, null, 0, 32);
    $decrypted = Process::run(['bash', '-o', 'pipefail', '-c', 'age -d -i "$1" "$2" | tar -tf -', 'probar', $identity, (string) $row->local_path]);

    expect($head)->toStartWith('age-encryption.org')
        ->and((string) $row->local_path)->toEndWith('.tar.age')
        ->and(json_decode((string) $row->details, true)['encrypted'])->toBeTrue()
        ->and($decrypted->successful())->toBeTrue()
        ->and($decrypted->output())->toContain('./bases/kipucontrol.dump');
});

it('sin destino queda remote_status sin_destino', function () {
    $this->artisan('backups:daily')->assertSuccessful();

    expect(lastPlatformBackup()->remote_status)->toBe('sin_destino');
});

it('si el destino falla a mitad la copia local queda y remote_status es fallido', function () {
    actingAsPlatform();
    $this->putJson('/api/v1/platform/backups/destination', ['type' => 'fake'])->assertOk();
    FakeBackupStore::$failOn = 'put';

    $this->artisan('backups:daily')->assertSuccessful();

    $row = lastPlatformBackup();

    expect($row->status)->toBe('ok')
        ->and($row->remote_status)->toBe('fallido')
        ->and(is_file((string) $row->local_path))->toBeTrue()
        ->and(json_decode((string) $row->details, true)['remote_error'])->toContain('No pude subir la copia')
        ->and(FakeBackupStore::$files)->toBe([]);

    FakeBackupStore::$failOn = null;
    $this->artisan('backups:daily')->assertSuccessful();

    expect(lastPlatformBackup()->remote_status)->toBe('subido')
        ->and(array_keys(FakeBackupStore::$files))->toHaveCount(1);
});

it('la retención deja 14 locales y borra las más viejas', function () {
    $local = app(BackupStoreFactory::class)->local();
    $ids = [];

    foreach (range(1, 16) as $day) {
        $path = $local->path(sprintf('kipucontrol-diaria-202611%02d-030000.tar', $day));
        file_put_contents($path, 'copia '.$day);
        $ids[$day] = DB::connection('pgsql_platform')->table('platform_backups')->insertGetId([
            'kind' => 'diaria', 'status' => 'ok', 'remote_status' => 'sin_destino', 'local_path' => $path,
            'started_at' => now()->subDays(20 - $day), 'finished_at' => now()->subDays(20 - $day)->addMinutes(5),
        ]);
    }

    $result = app(BackupRetention::class)->prune($local, null);

    expect($result['local_deleted'])->toBe(2)
        ->and(File::files($local->root()))->toHaveCount(14)
        ->and(is_file($local->path('kipucontrol-diaria-20261101-030000.tar')))->toBeFalse()
        ->and(is_file($local->path('kipucontrol-diaria-20261116-030000.tar')))->toBeTrue()
        ->and(DB::connection('pgsql_platform')->table('platform_backups')->where('id', $ids[1])->value('local_path'))->toBeNull()
        ->and(DB::connection('pgsql_platform')->table('platform_backups')->where('id', $ids[3])->value('local_path'))->not->toBeNull();
});

it('la retención del destino externo deja 30 y borra las más viejas', function () {
    $remote = new FakeBackupStore;
    foreach (range(1, 32) as $n) {
        FakeBackupStore::$files[$name = sprintf('kipucontrol-diaria-2026%04d-030000.tar', $n)] = ['name' => $name, 'size' => 1, 'modified' => now()->toAtomString()];
    }
    FakeBackupStore::$files['otro-archivo.txt'] = ['name' => 'otro-archivo.txt', 'size' => 1, 'modified' => now()->toAtomString()];

    $result = app(BackupRetention::class)->prune(app(BackupStoreFactory::class)->local(), $remote);

    expect($result['remote_deleted'])->toBe(2)
        ->and(FakeBackupStore::$files)->toHaveCount(31)
        ->and(FakeBackupStore::$files)->not->toHaveKey('kipucontrol-diaria-20260001-030000.tar')
        ->and(FakeBackupStore::$files)->toHaveKey('otro-archivo.txt');
});

it('dos ejecuciones a la vez: la segunda sale sin hacer nada', function () {
    $before = DB::connection('pgsql_platform')->table('platform_backups')->count();
    $lock = Cache::lock(BackupsDaily::LOCK, 60);
    $lock->get();

    try {
        $this->artisan('backups:daily')->expectsOutputToContain('Ya hay una copia diaria en curso')->assertSuccessful();
    } finally {
        $lock->release();
    }

    expect(DB::connection('pgsql_platform')->table('platform_backups')->count())->toBe($before);
});

it('respaldar ahora encola la copia y responde 409 si ya hay una en curso', function () {
    Queue::fake();
    actingAsPlatform();

    $this->postJson('/api/v1/platform/backups/run', [], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(202);
    Queue::assertPushed(RunDailyBackup::class, fn (RunDailyBackup $job): bool => $job->requestedBy === (string) platformUser()->getKey() && $job->queue === 'backups');

    DB::connection('pgsql_platform')->table('platform_backups')->insert(['kind' => 'diaria', 'status' => 'procesando', 'remote_status' => 'sin_destino']);

    $this->postJson('/api/v1/platform/backups/run', [], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(409)->assertJsonPath('code', 'BACKUP_IN_PROGRESS');
});

it('la lista de copias dice dónde está cada una y el resumen', function () {
    actingAsPlatform();
    $this->artisan('backups:daily')->assertSuccessful();

    $data = $this->getJson('/api/v1/platform/backups')->assertOk()->json('data');

    expect($data['items'][0]['location'])->toBe('servidor')
        ->and($data['items'][0]['tables'])->toBeGreaterThan(100)
        ->and($data['summary']['last_ok']['id'])->toBe($data['items'][0]['id'])
        ->and($data['summary']['destination']['configured'])->toBeFalse();
});
