<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class ExpireTenantBackups extends TenantJob
{
    public const QUEUE = 'low';

    protected function run(): string
    {
        $rows = DB::table('tenant_backups')->whereIn('status', ['disponible', 'fallido'])->where('expires_at', '<', now())->get(['id', 'code', 'file_path']);

        foreach ($rows as $row) {
            if ($row->file_path) {
                Storage::disk('local')->delete((string) $row->file_path);
            }

            DB::table('tenant_backups')->where('id', $row->id)->update(['status' => 'vencido', 'file_path' => null]);
            app(AuditLogger::class)->log('Respaldo', (string) $row->code, 'vencer', null, 'Archivo borrado al vencer');
        }

        return $rows->isEmpty() ? 'Sin respaldos por vencer' : self::plural($rows->count(), 'respaldo vencido', 'respaldos vencidos');
    }
}
