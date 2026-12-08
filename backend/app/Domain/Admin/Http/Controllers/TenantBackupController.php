<?php

declare(strict_types=1);

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Actions\RequestTenantBackup;
use App\Domain\Admin\Support\TenantBackupDirectory;
use App\Domain\Admin\Support\TenantBackupSchedule;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Http\Middleware\IdempotencyMiddleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TenantBackupController
{
    public function index(TenantBackupDirectory $directory): JsonResponse
    {
        return response()->json(['data' => $directory->overview()]);
    }

    public function store(Request $request, RequestTenantBackup $backups): JsonResponse
    {
        $code = $backups->handle((string) $this->user($request)->getKey(), 'manual', $request->header(IdempotencyMiddleware::HEADER));

        return response()->json(['data' => ['code' => $code, 'status' => 'en_cola']], 202);
    }

    public function download(string $code, AuditLogger $audit): StreamedResponse
    {
        $row = DB::table('tenant_backups')->where('code', $code)->first(['code', 'status', 'file_path', 'expires_at']);

        if ($row === null) {
            throw ApiException::notFound('El respaldo no existe.');
        }

        if ($row->status !== 'disponible' || $row->expires_at < now() || ! $row->file_path || ! Storage::disk('local')->exists((string) $row->file_path)) {
            throw new ApiException(410, 'GONE', 'BACKUP_EXPIRED', 'Este respaldo ya no está disponible. Pide uno nuevo.');
        }

        $audit->log('Respaldo', (string) $row->code, 'respaldo_descargado', null, 'ZIP');

        return Storage::disk('local')->download((string) $row->file_path, "respaldo-{$row->code}.zip", ['Content-Type' => 'application/zip']);
    }

    public function schedule(Request $request, TenantBackupSchedule $schedule): JsonResponse
    {
        $data = $request->validate([
            'frequency' => ['required', 'in:'.implode(',', array_keys(TenantBackupSchedule::FREQUENCIES))],
            'weekday' => ['required_if:frequency,weekly', 'nullable', 'integer', 'between:1,7'],
            'monthday' => ['required_if:frequency,monthly', 'nullable', 'integer', 'between:1,28'],
            'time' => ['required_unless:frequency,off', 'nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ], [
            'frequency.*' => 'Elige si el respaldo automático es semanal, mensual o ninguno.',
            'weekday.*' => 'Elige el día de la semana.',
            'monthday.*' => 'Elige un día del mes entre el 1 y el 28.',
            'time.*' => 'La hora va como HH:MM.',
        ]);

        return response()->json(['data' => DB::transaction(fn (): array => $schedule->save($data, $this->user($request)))]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
