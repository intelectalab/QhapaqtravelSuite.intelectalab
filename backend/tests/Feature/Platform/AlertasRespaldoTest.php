<?php

declare(strict_types=1);

use App\Domain\Platform\Backups\BackupHealth;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\PlatformSettings;
use App\Jobs\SendPlainMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    DB::connection('pgsql_platform')->table('platform_backups')->delete();
    DB::connection('pgsql_platform')->table('platform_settings')->where('key', 'backups')->delete();
    $this->healthRoot = sys_get_temp_dir().'/kipu-alertas-'.Str::lower(Str::random(8));
    File::ensureDirectoryExists($this->healthRoot);
    config(['backups.pgbackrest_status_path' => $this->healthRoot.'/info.json']);
    healthyBackups();
});

afterEach(function () {
    File::deleteDirectory($this->healthRoot);
});

function healthyBackups(): void
{
    PlatformSettings::write('backups', ['destination' => ['type' => 'sftp', 'host' => 'respaldos.ejemplo.pe'], 'keys' => ['public_key' => 'age1pruebapublica']], null);
    backupRow('diaria', 'ok', now()->subHours(3), 'subido');
    backupRow('prueba', 'ok', now()->subDays(10));
    pitrStatusFile(now()->subMinutes(2));
}

function backupRow(string $kind, string $status, $at, string $remote = 'sin_destino'): void
{
    DB::connection('pgsql_platform')->table('platform_backups')->insert([
        'kind' => $kind, 'status' => $status, 'started_at' => $at->copy()->subMinutes(5), 'finished_at' => $status === 'procesando' ? null : $at,
        'remote_status' => $remote, 'details' => json_encode($status === 'fallido' ? ['remote_error' => 'Sin conexión'] : []),
    ]);
}

function pitrStatusFile($archivedAt): void
{
    File::put(config('backups.pgbackrest_status_path'), json_encode([
        'generated_at' => now()->toIso8601String(),
        'info' => [['status' => ['code' => 0], 'backup' => [['type' => 'full', 'timestamp' => ['start' => now()->subDay()->timestamp, 'stop' => now()->subDay()->timestamp]]], 'repo' => []]],
        'archiver' => ['last_archived_time' => $archivedAt->toIso8601String(), 'last_failed_time' => null],
    ]));
}

function healthCodes(): array
{
    return collect(app(BackupHealth::class)->issues())->pluck('code')->all();
}

it('todo al día no tiene avisos', function () {
    expect(healthCodes())->toBe([]);
});

it('diaria_vieja cuando la última copia correcta tiene más de 26 horas', function () {
    DB::connection('pgsql_platform')->table('platform_backups')->where('kind', 'diaria')->delete();
    backupRow('diaria', 'ok', now()->subHours(27), 'subido');

    $issue = collect(app(BackupHealth::class)->issues())->firstWhere('code', 'diaria_vieja');

    expect($issue['severity'])->toBe('error')->and($issue['title'])->toBe('La copia diaria no se hizo');
});

it('diaria_vieja cuando la última copia diaria falló', function () {
    backupRow('diaria', 'fallido', now()->subHour(), 'sin_destino');

    expect(healthCodes())->toContain('diaria_vieja');
});

it('pitr_detenida cuando el archivado continuo lleva más de 15 minutos sin enviar', function () {
    pitrStatusFile(now()->subMinutes(40));

    $issue = collect(app(BackupHealth::class)->issues())->firstWhere('code', 'pitr_detenida');

    expect($issue['severity'])->toBe('error');
});

it('sin_destino es un aviso cuando no hay destino externo', function () {
    PlatformSettings::write('backups', ['destination' => ['type' => 'none']], null);
    DB::connection('pgsql_platform')->table('platform_backups')->where('kind', 'diaria')->update(['remote_status' => 'sin_destino']);

    $issues = collect(app(BackupHealth::class)->issues());

    expect($issues->firstWhere('code', 'sin_destino')['severity'])->toBe('aviso')
        ->and($issues->pluck('code')->all())->not->toContain('subida_fallida')
        ->and($issues->pluck('code')->all())->not->toContain('sin_cifrado');
});

it('sin_cifrado cuando hay destino externo y no se generaron las claves', function () {
    PlatformSettings::write('backups', ['destination' => ['type' => 'sftp', 'host' => 'respaldos.ejemplo.pe']], null);

    expect(collect(app(BackupHealth::class)->issues())->firstWhere('code', 'sin_cifrado')['severity'])->toBe('error');
});

it('prueba_vieja cuando la última prueba de restauración tiene más de 90 días', function () {
    DB::connection('pgsql_platform')->table('platform_backups')->where('kind', 'prueba')->delete();
    backupRow('prueba', 'ok', now()->subDays(91));

    expect(healthCodes())->toContain('prueba_vieja');
});

it('prueba_vieja cuando nunca se probó restaurar', function () {
    DB::connection('pgsql_platform')->table('platform_backups')->where('kind', 'prueba')->delete();

    expect(healthCodes())->toContain('prueba_vieja');
});

it('subida_fallida cuando la última copia no llegó al destino externo', function () {
    DB::connection('pgsql_platform')->table('platform_backups')->where('kind', 'diaria')->update(['remote_status' => 'fallido']);

    $issue = collect(app(BackupHealth::class)->issues())->firstWhere('code', 'subida_fallida');

    expect($issue['severity'])->toBe('error')->and(healthCodes())->not->toContain('diaria_vieja');
});

it('los avisos aparecen en la campana de la consola con enlace a respaldos', function () {
    pitrStatusFile(now()->subMinutes(40));
    actingAsPlatform();

    $items = collect($this->getJson('/api/v1/platform/notifications')->assertOk()->json('data'));
    $item = $items->firstWhere('event_code', 'respaldo');

    expect($item['href'])->toBe('/plataforma/respaldos')
        ->and($item['event_label'])->toBe('Respaldos')
        ->and($item['tone'])->toBe('bad');
});

it('el resumen de respaldos de la consola incluye los avisos', function () {
    PlatformSettings::write('backups', ['destination' => ['type' => 'none']], null);
    actingAsPlatform();

    $issues = $this->getJson('/api/v1/platform/backups')->assertOk()->json('data.summary.issues');

    expect(collect($issues)->pluck('code')->all())->toContain('sin_destino');
});

it('el correo sale una sola vez por incidente y otra vez si se repite después de resolverse', function () {
    Queue::fake([SendPlainMail::class]);
    $admins = PlatformUser::query()->where('role', PlatformUser::SUPER_ADMIN)->where('status', 'activo')->count();
    pitrStatusFile(now()->subMinutes(40));

    $this->artisan('backups:health')->assertSuccessful();
    $this->artisan('backups:health')->assertSuccessful();
    Queue::assertPushed(SendPlainMail::class, $admins);
    Queue::assertPushed(SendPlainMail::class, fn (SendPlainMail $mail): bool => str_contains($mail->subject, 'copia continua'));

    pitrStatusFile(now()->subMinute());
    $this->artisan('backups:health')->assertSuccessful();
    Queue::assertPushed(SendPlainMail::class, $admins);

    pitrStatusFile(now()->subMinutes(40));
    $this->artisan('backups:health')->assertSuccessful();
    Queue::assertPushed(SendPlainMail::class, $admins * 2);
});

it('sin_destino no manda correo', function () {
    Queue::fake([SendPlainMail::class]);
    PlatformSettings::write('backups', ['destination' => ['type' => 'none']], null);
    DB::connection('pgsql_platform')->table('platform_backups')->where('kind', 'diaria')->update(['remote_status' => 'sin_destino']);

    $this->artisan('backups:health')->assertSuccessful();

    Queue::assertNotPushed(SendPlainMail::class);
});
