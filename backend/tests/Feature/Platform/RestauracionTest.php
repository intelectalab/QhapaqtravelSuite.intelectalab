<?php

declare(strict_types=1);

use App\Domain\Platform\Backups\RestoreSandbox;
use App\Domain\Platform\Backups\RestoreVerifier;
use App\Domain\Platform\Support\BackupSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    DB::connection('pgsql_platform')->table('platform_settings')->where('key', 'backups')->delete();
    $this->restoreRoot = sys_get_temp_dir().'/kipu-restauracion-'.Str::lower(Str::random(8));
    config([
        'backups.local_path' => $this->restoreRoot.'/diarias',
        'backups.work_path' => $this->restoreRoot.'/trabajo',
        'backups.extractions_path' => $this->restoreRoot.'/extracciones',
        'backups.pgbackrest_conf_path' => $this->restoreRoot.'/conf.d',
    ]);
    Storage::fake('local');
    Storage::disk('local')->put('tenants/'.tenantA()->getKey().'/productos/foto-a.jpg', 'foto de A');
    Storage::disk('local')->put('tenants/'.tenantB()->getKey().'/productos/foto-b.jpg', 'foto de B');
});

afterEach(function () {
    File::deleteDirectory($this->restoreRoot);
});

function dailyBackupId(): string
{
    test()->artisan('backups:daily')->assertSuccessful();

    return (string) DB::connection('pgsql_platform')->table('platform_backups')->where('kind', 'diaria')->orderByDesc('started_at')->orderByDesc('id')->value('id');
}

function platformBackupRow(string $id): object
{
    return DB::connection('pgsql_platform')->table('platform_backups')->where('id', $id)->first();
}

function openZipEntries(string $path): array
{
    $zip = new ZipArchive;
    $zip->open($path);
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = (string) $zip->getNameIndex($i);
    }
    $zip->close();

    return $names;
}

it('extrae solo las filas y archivos de la agencia pedida', function () {
    $backupId = dailyBackupId();
    actingAsPlatform();

    $id = $this->postJson("/api/v1/platform/backups/{$backupId}/extract", ['tenant_id' => tenantA()->getKey(), 'reason' => 'La agencia pidió sus datos de noviembre'], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(202)->json('data.id');

    $row = platformBackupRow($id);
    $details = json_decode((string) $row->details, true);
    $entries = openZipEntries((string) $row->local_path);

    expect($row->status)->toBe('ok')
        ->and($row->tenant_id)->toBe(tenantA()->getKey())
        ->and($row->expires_at)->not->toBeNull()
        ->and($entries)->toContain('datos.xlsx', 'LEEME.txt', 'archivos/tenants/'.tenantA()->getKey().'/productos/foto-a.jpg')
        ->and(collect($entries)->contains(fn (string $name): bool => str_contains($name, (string) tenantB()->getKey())))->toBeFalse()
        ->and($details['counts']['crm_clients'])->toBe(withinTenant(tenantA(), fn () => DB::table('crm_clients')->count()))
        ->and(DB::connection('pgsql_owner')->select("select datname from pg_database where datname like 'kipu\\_restore\\_%' and datname like ?", ['%'.now()->getTimestamp().'%']))->toBe([])
        ->and(DB::connection('pgsql_platform')->table('audit_events')->where('action', 'extraer_agencia')->where('after_value', 'like', '%noviembre%')->exists())->toBeTrue();

    actingAsPlatform();
    $download = $this->get("/api/v1/platform/backups/extractions/{$id}/download")->assertOk();

    expect($download->headers->get('Content-Type'))->toContain('application/zip')
        ->and(DB::connection('pgsql_platform')->table('audit_events')->where('action', 'descargar_extraccion')->exists())->toBeTrue();

    actingAsPlatform();
    $this->getJson('/api/v1/platform/backups/extractions')->assertOk()->assertJsonPath('data.items.0.tenant.id', tenantA()->getKey());
});

it('la prueba de restauración queda ok cuando los conteos coinciden', function () {
    $backupId = dailyBackupId();
    actingAsPlatform();

    $id = $this->postJson('/api/v1/platform/backups/restore-tests', ['backup_id' => $backupId], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(202)->json('data.id');
    $row = platformBackupRow($id);
    $result = json_decode((string) $row->details, true)['result'];

    expect($row->status)->toBe('ok')
        ->and($result['ok'])->toBeTrue()
        ->and($result['differences'])->toBe([])
        ->and($result['tables_checked'])->toBeGreaterThan(100)
        ->and($result['rls_tables'])->toBeGreaterThan(100)
        ->and($this->getJson('/api/v1/platform/backups/restore-tests')->assertOk()->json('data.last.id'))->toBe($id);
});

it('si falta RLS en una tabla la prueba queda con diferencias', function () {
    $backupId = dailyBackupId();
    $source = json_decode((string) platformBackupRow($backupId)->details, true);
    $expected = $source['counts'];
    $sandbox = app(RestoreSandbox::class);
    $connection = $sandbox->open($backupId);

    try {
        DB::connection($connection)->statement('alter table crm_clients disable row level security');
        $result = app(RestoreVerifier::class)->verify($connection, [...$expected, 'tenants' => $expected['tenants'] + 1], $source['rls']);
    } finally {
        $sandbox->close($connection);
    }

    expect($result['ok'])->toBeFalse()
        ->and($source['rls'])->toContain('crm_clients')
        ->and($source['rls'])->not->toContain('platform_invoices')
        ->and($result['differences'])->toContain(['table' => 'crm_clients', 'issue' => 'sin RLS', 'expected' => null, 'found' => null])
        ->and($result['differences'])->toContain(['table' => 'tenants', 'issue' => 'filas distintas', 'expected' => $expected['tenants'] + 1, 'found' => $expected['tenants']])
        ->and(DB::connection('pgsql_owner')->selectOne('select count(*) as total from pg_database where datname = ?', [$connection])->total)->toBe(0);
});

it('cleanup borra bases kipu_restore de más de 6 horas y deja las recientes', function () {
    $old = RestoreSandbox::PREFIX.now()->subHours(7)->getTimestamp().'_'.Str::lower(Str::random(4));
    $recent = RestoreSandbox::PREFIX.now()->subHours(1)->getTimestamp().'_'.Str::lower(Str::random(4));
    DB::connection('pgsql_owner')->statement('create database "'.$old.'" template template0');
    DB::connection('pgsql_owner')->statement('create database "'.$recent.'" template template0');

    try {
        $this->artisan('backups:cleanup')->assertSuccessful();

        $left = collect(DB::connection('pgsql_owner')->select('select datname from pg_database where datname in (?, ?)', [$old, $recent]))->pluck('datname')->all();

        expect($left)->toBe([$recent]);
    } finally {
        RestoreSandbox::drop($recent);
        RestoreSandbox::drop($old);
    }
});

it('sin la clave privada una copia cifrada responde 422 con el motivo y con la clave la prueba queda ok', function () {
    $keys = Process::run(['age-keygen'])->output();
    preg_match('/public key: (age1[0-9a-z]+)/', $keys, $public);
    preg_match('/^(AGE-SECRET-KEY-1[0-9A-Z]+)$/m', $keys, $private);
    app(BackupSettings::class)->storePublicKey($public[1], (string) platformUser()->getKey());
    $backupId = dailyBackupId();
    actingAsPlatform();

    $this->postJson("/api/v1/platform/backups/{$backupId}/extract", ['tenant_id' => tenantA()->getKey(), 'reason' => 'Prueba de extracción cifrada'], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(422)->assertJsonPath('code', 'BACKUP_KEY_REQUIRED')->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'clave privada'));

    $this->postJson('/api/v1/platform/backups/restore-tests', ['backup_id' => $backupId], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(422)->assertJsonPath('code', 'BACKUP_KEY_REQUIRED');

    $id = $this->postJson('/api/v1/platform/backups/restore-tests', ['backup_id' => $backupId, 'private_key' => $private[1]], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(202)->json('data.id');
    $result = json_decode((string) platformBackupRow($id)->details, true)['result'];

    expect($result['ok'])->toBeTrue()
        ->and($result['decrypted'])->toBeTrue()
        ->and(json_encode(DB::connection('pgsql_platform')->table('platform_backups')->where('id', $id)->first()))->not->toContain('AGE-SECRET-KEY');
});

it('la copia del día 1 prueba sola la restauración del volcado', function () {
    $this->artisan('backups:daily', ['--restore-test' => true])->assertSuccessful();

    $daily = DB::connection('pgsql_platform')->table('platform_backups')->where('kind', 'diaria')->orderByDesc('started_at')->orderByDesc('id')->first();
    $test = platformBackupRow((string) json_decode((string) $daily->details, true)['restore_test_id']);
    $details = json_decode((string) $test->details, true);

    expect($test->kind)->toBe('prueba')
        ->and($test->status)->toBe('ok')
        ->and($details['automatic'])->toBeTrue()
        ->and($details['source_id'])->toBe($daily->id)
        ->and($details['result']['ok'])->toBeTrue();
});

it('descargar la copia completa exige el motivo y queda auditada', function () {
    $backupId = dailyBackupId();
    actingAsPlatform();

    $this->getJson("/api/v1/platform/backups/{$backupId}/download")->assertStatus(422);
    $this->get("/api/v1/platform/backups/{$backupId}/download?reason=".urlencode('Migración al servidor nuevo'))->assertOk();

    expect(DB::connection('pgsql_platform')->table('audit_events')->where('action', 'descargar_copia_plataforma')->where('after_value', 'like', '%Migración%')->where('is_critical', true)->exists())->toBeTrue();
});
