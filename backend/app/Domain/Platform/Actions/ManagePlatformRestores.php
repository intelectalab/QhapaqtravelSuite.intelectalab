<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Backups\PlatformBackupDirectory;
use App\Domain\Platform\Backups\RestoreSandbox;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use App\Jobs\ExtractTenantFromBackup;
use App\Jobs\RunRestoreTest;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ManagePlatformRestores
{
    public const EXTRACTION_DAYS = 7;

    private const PLATFORM = 'pgsql_platform';

    public function __construct(
        private readonly PlatformBackupDirectory $directory,
        private readonly PlatformSession $session,
    ) {}

    public function extract(string $backupId, string $tenantId, string $reason, ?string $privateKey, PlatformUser $actor): string
    {
        $source = RestoreSandbox::backupFile($backupId);
        $this->ensureKey($source, $privateKey);
        $tenant = DB::connection(self::PLATFORM)->table('tenants')->where('id', $tenantId)->first(['id', 'commercial_name']);

        if ($tenant === null) {
            throw ApiException::unprocessable('VALIDATION_FAILED', 'La agencia no existe.', ['tenant_id' => ['La agencia no existe.']]);
        }

        if ($this->directory->inProgress('extraccion')) {
            throw ApiException::conflict('BACKUP_IN_PROGRESS', 'Ya hay una extracción en curso. Espera a que termine.');
        }

        $id = DB::connection(self::PLATFORM)->transaction(function () use ($source, $tenant, $reason, $actor): string {
            $id = (string) DB::connection(self::PLATFORM)->table('platform_backups')->insertGetId([
                'kind' => 'extraccion', 'status' => 'procesando', 'started_at' => now(), 'remote_status' => 'sin_destino',
                'tenant_id' => $tenant->id, 'requested_by' => $actor->getKey(), 'expires_at' => now()->addDays(self::EXTRACTION_DAYS),
                'details' => json_encode(['source_id' => $source->id, 'source_started_at' => $source->started_at, 'reason' => $reason], JSON_UNESCAPED_UNICODE),
            ]);
            $this->session->log(ManageBackupDestination::ENTITY, (string) $tenant->commercial_name, 'extraer_agencia', 'copia del '.$source->started_at, 'motivo: '.$reason, $actor);

            return $id;
        });

        ExtractTenantFromBackup::dispatch($id, $this->cleanKey($privateKey));

        return $id;
    }

    public function startTest(?string $backupId, ?string $privateKey, PlatformUser $actor): string
    {
        $backupId ??= $this->directory->lastOkDaily()['id'] ?? null;

        if ($backupId === null) {
            throw ApiException::unprocessable('BACKUP_NOT_FOUND', 'Todavía no hay una copia diaria para probar.');
        }

        $source = RestoreSandbox::backupFile($backupId);
        $this->ensureKey($source, $privateKey);

        if ($this->directory->inProgress('prueba')) {
            throw ApiException::conflict('BACKUP_IN_PROGRESS', 'Ya hay una prueba de restauración en curso. Espera a que termine.');
        }

        $id = (string) DB::connection(self::PLATFORM)->table('platform_backups')->insertGetId([
            'kind' => 'prueba', 'status' => 'procesando', 'started_at' => now(), 'remote_status' => 'sin_destino', 'requested_by' => $actor->getKey(),
            'details' => json_encode(['source_id' => $source->id, 'source_started_at' => $source->started_at, 'automatic' => false], JSON_UNESCAPED_UNICODE),
        ]);
        $this->session->log(ManageBackupDestination::ENTITY, 'Prueba de restauración', 'probar_restauracion', null, 'copia del '.$source->started_at, $actor);

        RunRestoreTest::dispatch($id, $this->cleanKey($privateKey));

        return $id;
    }

    public function downloadExtraction(string $id, PlatformUser $actor): BinaryFileResponse
    {
        $row = DB::connection(self::PLATFORM)->table('platform_backups as b')->leftJoin('tenants as t', 't.id', '=', 'b.tenant_id')
            ->where('b.id', $id)->where('b.kind', 'extraccion')->first(['b.*', 't.commercial_name']);

        if ($row === null) {
            throw ApiException::notFound('La extracción no existe.');
        }

        if ($row->status !== 'ok' || ($row->expires_at !== null && $row->expires_at < now()) || $row->local_path === null || ! is_file((string) $row->local_path)) {
            throw new ApiException(410, 'GONE', 'BACKUP_EXPIRED', 'Esta extracción ya no está disponible. Pide una nueva.');
        }

        $this->session->log(ManageBackupDestination::ENTITY, (string) $row->commercial_name, 'descargar_extraccion', null, 'ZIP', $actor);

        return response()->download((string) $row->local_path, 'extraccion-'.str($row->commercial_name)->slug().'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store']);
    }

    public function downloadCopy(string $id, string $reason, PlatformUser $actor): BinaryFileResponse
    {
        $row = RestoreSandbox::backupFile($id);
        $this->session->log(ManageBackupDestination::ENTITY, 'Copia del '.$row->started_at, 'descargar_copia_plataforma', null, 'motivo: '.$reason, $actor);

        return response()->download((string) $row->local_path, basename((string) $row->local_path), ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store']);
    }

    private function ensureKey(object $source, ?string $privateKey): void
    {
        if (RestoreSandbox::needsKey($source) && $this->cleanKey($privateKey) === null) {
            throw ApiException::unprocessable('BACKUP_KEY_REQUIRED', ProductName::text('Esta copia está cifrada: pega la clave privada que guardaste fuera de {producto}. No se guarda.'));
        }
    }

    private function cleanKey(?string $privateKey): ?string
    {
        $key = trim((string) $privateKey);

        return $key === '' ? null : $key;
    }
}
