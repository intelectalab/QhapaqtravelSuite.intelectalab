<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Actions\ManageBackupDestination;
use App\Domain\Platform\Actions\ManagePlatformRestores;
use App\Domain\Platform\Actions\RequestPlatformBackup;
use App\Domain\Platform\Backups\BackupHealth;
use App\Domain\Platform\Backups\PitrStatus;
use App\Domain\Platform\Backups\PlatformBackupDirectory;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\BackupSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PlatformBackupController
{
    public function __construct(
        private readonly ManageBackupDestination $destination,
        private readonly PlatformBackupDirectory $directory,
        private readonly PitrStatus $pitr,
        private readonly BackupHealth $health,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => [
            'items' => $this->directory->copies(),
            'summary' => [
                'last_daily' => $this->directory->lastDaily(),
                'last_ok' => $this->directory->lastOkDaily(),
                'last_test' => $this->directory->lastTest(),
                'in_progress' => $this->directory->inProgress('diaria'),
                'destination' => $this->destination->overview(),
                'pitr' => $this->pitr->read(),
                'issues' => $this->health->issues(),
            ],
        ]]);
    }

    public function run(Request $request, RequestPlatformBackup $backup): JsonResponse
    {
        $backup->handle($this->actor($request));

        return response()->json(['data' => ['queued' => true]], 202);
    }

    public function extractions(): JsonResponse
    {
        return response()->json(['data' => [
            'items' => $this->directory->extractions(),
            'copies' => collect($this->directory->copies())->where('status', 'ok')->where('kind', 'diaria')->filter(fn (array $copy): bool => in_array($copy['location'], ['servidor', 'ambos'], true))->values()->all(),
            'retention_days' => ManagePlatformRestores::EXTRACTION_DAYS,
        ]]);
    }

    public function extract(Request $request, string $id, ManagePlatformRestores $restores): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:10', 'max:300'],
            'private_key' => ['nullable', 'string', 'max:200'],
        ], [
            'tenant_id.*' => 'Elige la agencia que quieres extraer.',
            'reason.*' => 'Escribe el motivo de la extracción (10 a 300 caracteres). Queda en la auditoría.',
            'private_key.*' => 'La clave privada empieza con AGE-SECRET-KEY-1 y va en una sola línea.',
        ]);

        $rowId = $restores->extract($id, (string) $data['tenant_id'], trim((string) $data['reason']), $data['private_key'] ?? null, $this->actor($request));

        return response()->json(['data' => ['id' => $rowId]], 202);
    }

    public function downloadExtraction(Request $request, string $id, ManagePlatformRestores $restores): BinaryFileResponse
    {
        return $restores->downloadExtraction($id, $this->actor($request));
    }

    public function downloadCopy(Request $request, string $id, ManagePlatformRestores $restores): BinaryFileResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:300']], ['reason.*' => 'Escribe el motivo de la descarga (10 a 300 caracteres). Queda en la auditoría.']);

        return $restores->downloadCopy($id, trim((string) $data['reason']), $this->actor($request));
    }

    public function restoreTests(): JsonResponse
    {
        return response()->json(['data' => [
            'items' => $this->directory->restoreTests(),
            'last' => $this->directory->lastTest(),
            'next_automatic_at' => now('America/Lima')->startOfMonth()->addMonthNoOverflow()->setTime(3, 0)->toIso8601String(),
        ]]);
    }

    public function startRestoreTest(Request $request, ManagePlatformRestores $restores): JsonResponse
    {
        $data = $request->validate([
            'backup_id' => ['nullable', 'uuid'],
            'private_key' => ['nullable', 'string', 'max:200'],
        ], ['private_key.*' => 'La clave privada empieza con AGE-SECRET-KEY-1 y va en una sola línea.']);

        $rowId = $restores->startTest($data['backup_id'] ?? null, $data['private_key'] ?? null, $this->actor($request));

        return response()->json(['data' => ['id' => $rowId]], 202);
    }

    public function destination(): JsonResponse
    {
        return response()->json(['data' => $this->destination->overview()]);
    }

    public function updateDestination(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in([...BackupSettings::TYPES, 'fake'])],
            'host' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'username' => ['nullable', 'string', 'max:120'],
            'path' => ['nullable', 'string', 'max:255'],
            'private_key' => ['nullable', 'string', 'max:20000'],
            'password' => ['nullable', 'string', 'max:255'],
            'endpoint' => ['nullable', 'url:https,http', 'max:255'],
            'bucket' => ['nullable', 'string', 'max:63', 'regex:/^[a-z0-9][a-z0-9.\-]{1,61}[a-z0-9]$/'],
            'region' => ['nullable', 'string', 'max:40'],
            'access_key' => ['nullable', 'string', 'max:255'],
            'secret_key' => ['nullable', 'string', 'max:255'],
            'prefix' => ['nullable', 'string', 'max:120'],
            'label' => ['nullable', 'string', 'max:60'],
        ], [
            'type.*' => 'Elige el tipo de destino: ninguno, servidor SFTP o almacenamiento S3.',
            'host.*' => 'Escribe el servidor sin protocolo, por ejemplo respaldos.miempresa.com.',
            'port.*' => 'El puerto va de 1 a 65535.',
            'endpoint.*' => 'Escribe el endpoint completo, por ejemplo https://s3.us-west-004.backblazeb2.com.',
            'bucket.*' => 'El bucket va en minúsculas, con números, puntos o guiones (3 a 63 caracteres).',
        ]);

        return response()->json(['data' => $this->destination->save($data, $this->actor($request))]);
    }

    public function testDestination(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->destination->test($this->actor($request))]);
    }

    public function generateKeys(Request $request): JsonResponse
    {
        $data = $request->validate(['confirm_replace' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->destination->generateKeys($this->actor($request), (bool) ($data['confirm_replace'] ?? false))])
            ->header('Cache-Control', 'no-store');
    }

    public function updateRetention(Request $request): JsonResponse
    {
        $data = $request->validate([
            'daily_local' => ['sometimes', 'integer', 'between:3,60'],
            'daily_remote' => ['sometimes', 'integer', 'between:7,365'],
            'pitr_full_local' => ['sometimes', 'integer', 'between:1,8'],
            'pitr_full_remote' => ['sometimes', 'integer', 'between:1,52'],
        ], [
            'daily_local.*' => 'En el servidor se guardan de 3 a 60 copias diarias.',
            'daily_remote.*' => 'En el destino externo se guardan de 7 a 365 copias diarias.',
            'pitr_full_local.*' => 'En el servidor se guardan de 1 a 8 copias completas continuas.',
            'pitr_full_remote.*' => 'En el destino externo se guardan de 1 a 52 copias completas continuas.',
        ]);

        return response()->json(['data' => $this->destination->saveRetention($data, $this->actor($request))]);
    }

    private function actor(Request $request): PlatformUser
    {
        $user = $request->user('sanctum');
        assert($user instanceof PlatformUser);

        return $user;
    }
}
