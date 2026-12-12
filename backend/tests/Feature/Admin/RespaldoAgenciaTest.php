<?php

declare(strict_types=1);

use App\Domain\Admin\Actions\RequestTenantBackup;
use App\Domain\Admin\Support\TenantBackupPackage;
use App\Domain\Platform\Models\Tenant;
use App\Jobs\BuildTenantBackup;
use App\Jobs\ExpireTenantBackups;
use App\Jobs\RunScheduledTenantBackups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function backupDisks(): string
{
    $disk = (string) config('filesystems.default');
    Storage::fake($disk);
    Storage::fake('local');

    return $disk;
}

function runBackupJob(string $code, ?Tenant $tenant = null): object
{
    $tenant ??= tenantA();
    $id = (string) withinTenant($tenant, fn () => DB::table('tenant_backups')->where('code', $code)->value('id'));
    $job = (new BuildTenantBackup($id))->forTenant((string) $tenant->getKey());
    withinTenant($tenant, fn () => app()->call([$job, 'handle']));

    return withinTenant($tenant, fn () => DB::table('tenant_backups')->where('id', $id)->first());
}

function zipEntries(string $path): array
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

it('arma un ZIP con datos.xlsx, archivos de la agencia y LEEME.txt', function () {
    $disk = backupDisks();
    $a = (string) tenantA()->getKey();
    $b = (string) tenantB()->getKey();
    Storage::disk($disk)->put("tenants/{$a}/catalog/foto.jpg", 'foto-a');
    Storage::disk($disk)->put("tenants/{$b}/catalog/ajena.jpg", 'foto-b');
    Queue::fake();
    actingAsSeed('U01');

    $code = $this->postJson('/api/v1/admin/backups', [], critical())->assertStatus(202)->json('data.code');
    Queue::assertPushed(BuildTenantBackup::class);
    $row = runBackupJob($code);

    expect($row->status)->toBe('disponible')
        ->and((int) $row->size_bytes)->toBeGreaterThan(0)
        ->and($row->checksum)->toHaveLength(64);
    $entries = zipEntries(Storage::disk('local')->path($row->file_path));
    expect($entries)->toContain('datos.xlsx', 'LEEME.txt', "archivos/tenants/{$a}/catalog/foto.jpg")
        ->and(collect($entries)->filter(fn (string $name) => str_contains($name, $b))->all())->toBe([])
        ->and(json_decode((string) $row->counts, true))->toHaveKey('crm_clients');
    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['action' => 'respaldo_solicitado', 'entity_id' => $code])->exists()))->toBeTrue();
});

it('escribe el ZIP en disco sin cargarlo en memoria', function () {
    $disk = backupDisks();
    $a = (string) tenantA()->getKey();
    $chunk = str_repeat('k', 1024 * 1024);

    for ($i = 0; $i < 200; $i++) {
        Storage::disk($disk)->put("tenants/{$a}/fotos/foto-{$i}.bin", $chunk.$i);
    }

    unset($chunk);
    $target = sys_get_temp_dir().'/prueba-memoria-'.uniqid().'.zip';
    @mkdir(dirname($target), 0775, true);
    $before = memory_get_usage();
    $result = withinTenant(tenantA(), fn () => app(TenantBackupPackage::class)->build($a, $target));
    $growth = memory_get_peak_usage() - $before;
    @unlink($target);

    expect($result['size'])->toBeGreaterThan(0)
        ->and($growth)->toBeLessThan(64 * 1024 * 1024);
});

it('un segundo pedido mientras hay uno en curso responde 409 BACKUP_IN_PROGRESS', function () {
    backupDisks();
    Queue::fake();
    actingAsSeed('U01');

    $this->postJson('/api/v1/admin/backups', [], critical())->assertStatus(202);

    expect($this->postJson('/api/v1/admin/backups', [], critical()))->toBeApiError(409, 'BACKUP_IN_PROGRESS');
});

it('el mismo Idempotency-Key devuelve la misma copia', function () {
    backupDisks();
    Queue::fake();
    actingAsSeed('U01');
    $key = idem();

    $first = $this->postJson('/api/v1/admin/backups', [], critical(key: $key))->assertStatus(202)->json('data.code');
    $second = $this->postJson('/api/v1/admin/backups', [], critical(key: $key))->json('data.code');

    expect($second)->toBe($first)
        ->and(withinTenant(tenantA(), fn () => DB::table('tenant_backups')->count()))->toBe(1);
});

it('descargar el código de otra agencia responde 404', function () {
    backupDisks();
    Queue::fake();
    actingAsTenantBAdmin();
    $code = $this->postJson('/api/v1/admin/backups', [], critical())->json('data.code');
    runBackupJob($code, tenantB());
    actingAsSeed('U01');

    expect($this->get("/api/v1/admin/backups/{$code}/download", ['Accept' => 'application/json']))->toBeApiError(404);
});

it('descargar una copia lista entrega el ZIP y audita respaldo_descargado', function () {
    backupDisks();
    Queue::fake();
    actingAsSeed('U01');
    $code = $this->postJson('/api/v1/admin/backups', [], critical())->json('data.code');
    runBackupJob($code);

    $response = $this->get("/api/v1/admin/backups/{$code}/download");

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('zip')
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['action' => 'respaldo_descargado', 'entity_id' => $code])->exists()))->toBeTrue();
});

it('la pantalla trae la lista, la programación y el resumen', function () {
    backupDisks();
    Queue::fake();
    actingAsSeed('U01');
    $this->postJson('/api/v1/admin/backups', [], critical())->assertStatus(202);

    $data = $this->getJson('/api/v1/admin/backups')->assertOk()->json('data');

    expect($data['items'][0])->toHaveKeys(['code', 'trigger', 'status', 'requested_by', 'size_bytes', 'created_at', 'expires_at', 'can_download'])
        ->and($data['schedule'])->toMatchArray(['frequency' => 'off'])
        ->and($data['summary'])->toHaveKeys(['last', 'next_scheduled_at', 'in_progress']);
});

it('la programación valida el día y la hora', function () {
    actingAsSeed('U01');

    $this->putJson('/api/v1/admin/backups/schedule', ['frequency' => 'weekly', 'time' => '25:00'], critical())->assertStatus(422);
    $this->putJson('/api/v1/admin/backups/schedule', ['frequency' => 'weekly', 'weekday' => 1, 'time' => '06:30'], critical())->assertOk();

    expect($this->getJson('/api/v1/admin/backups')->json('data.schedule'))->toMatchArray(['frequency' => 'weekly', 'weekday' => 1, 'time' => '06:30']);
});

it('la copia programada semanal se dispara a su hora y avisa por campana y correo', function () {
    backupDisks();
    actingAsSeed('U01');
    $this->putJson('/api/v1/admin/backups/schedule', ['frequency' => 'weekly', 'weekday' => 1, 'time' => '06:30'], critical())->assertOk();
    Queue::fake();
    $monday = CarbonImmutable::parse('2026-09-28 06:35', 'America/Lima');
    Carbon::setTestNow($monday);
    CarbonImmutable::setTestNow($monday);

    withinTenant(tenantA(), fn () => app()->call([(new RunScheduledTenantBackups)->forTenant((string) tenantA()->getKey()), 'handle']));
    withinTenant(tenantA(), fn () => app()->call([(new RunScheduledTenantBackups)->forTenant((string) tenantA()->getKey()), 'handle']));

    $rows = withinTenant(tenantA(), fn () => DB::table('tenant_backups')->where('trigger', 'programado')->get());
    expect($rows)->toHaveCount(1);
    $row = runBackupJob($rows[0]->code);
    expect($row->status)->toBe('disponible')
        ->and(withinTenant(tenantA(), fn () => DB::table('notif_messages')->where(['event_code' => 'respaldo.listo', 'source_id' => $row->id])->pluck('channel')->unique()->sort()->values()->all()))->toContain('email');
});

it('al cancelar la suscripción se crea una copia con trigger cancelacion', function () {
    lockPlatformBilling();
    backupDisks();
    Queue::fake();
    DB::connection('pgsql_platform')->table('subscriptions')->where('tenant_id', tenantA()->getKey())->where('status', '<>', 'canceled')->update(['plan_id' => DB::connection('pgsql_platform')->table('plans')->where('code', 'professional')->value('id')]);
    actingAsSeed('U01');

    $this->postJson('/api/v1/billing/subscription/cancel', ['reason' => 'Precio', 'score' => 7, 'accept' => true, 'export' => true])->assertOk();

    $row = withinTenant(tenantA(), fn () => DB::table('tenant_backups')->where('trigger', 'cancelacion')->first());
    expect($row)->not->toBeNull()
        ->and($row->status)->toBe('en_cola');
    Queue::assertPushed(BuildTenantBackup::class, fn (BuildTenantBackup $job) => $job->backupId === (string) $row->id);
});

it('vencida a los 7 días borra el archivo y queda vencido', function () {
    backupDisks();
    Queue::fake();
    actingAsSeed('U01');
    $code = $this->postJson('/api/v1/admin/backups', [], critical())->json('data.code');
    $row = runBackupJob($code);
    $later = CarbonImmutable::now()->addDays(8);
    Carbon::setTestNow($later);
    CarbonImmutable::setTestNow($later);

    withinTenant(tenantA(), fn () => app()->call([(new ExpireTenantBackups)->forTenant((string) tenantA()->getKey()), 'handle']));

    $after = withinTenant(tenantA(), fn () => DB::table('tenant_backups')->where('id', $row->id)->first());
    expect($after->status)->toBe('vencido')
        ->and(Storage::disk('local')->exists($row->file_path))->toBeFalse();
});

it('Ventas no ve los respaldos', function () {
    actingAsSeed('U03');

    expect($this->getJson('/api/v1/admin/backups'))->toBeApiError(403);
});

it('solicitar sin usuario queda como automático', function () {
    backupDisks();
    Queue::fake();
    $code = withinTenant(tenantA(), fn () => app(RequestTenantBackup::class)->handle(null, 'programado'));

    expect(withinTenant(tenantA(), fn () => DB::table('tenant_backups')->where('code', $code)->value('requested_by')))->toBeNull();
});
