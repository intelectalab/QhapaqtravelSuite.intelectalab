<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Admin\Support\IntegrationErrors;
use App\Domain\Admin\Support\StaffNotices;
use App\Domain\Admin\Support\TenantBackupPackage;
use App\Domain\Crm\Support\Advisors;
use App\Domain\Shared\Tenancy\Jobs\RestoreTenantContext;
use App\Domain\Shared\Tenancy\Jobs\TenantAware;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class BuildTenantBackup implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAware;

    public int $tries = 2;

    public int $timeout = 3600;

    public function __construct(public readonly string $backupId)
    {
        $this->onQueue('reports');
    }

    public function middleware(): array
    {
        return [new RestoreTenantContext];
    }

    public function handle(TenantBackupPackage $package, StaffNotices $notices, TenantContext $context, Advisors $advisors): void
    {
        $row = DB::table('tenant_backups')->where('id', $this->backupId)->first(['id', 'code', 'status', 'requested_by', 'expires_at']);

        if ($row === null || ! in_array($row->status, ['en_cola', 'procesando'], true)) {
            return;
        }

        DB::table('tenant_backups')->where('id', $row->id)->update(['status' => 'procesando']);
        $tenantId = $context->idOrFail();
        $path = "backups/{$tenantId}/{$row->code}.zip";
        $result = $package->build($tenantId, Storage::disk('local')->path($path));

        DB::table('tenant_backups')->where('id', $row->id)->update([
            'status' => 'disponible',
            'size_bytes' => $result['size'],
            'checksum' => $result['checksum'],
            'counts' => json_encode($result['counts'], JSON_UNESCAPED_UNICODE),
            'file_path' => $path,
            'finished_at' => now(),
            'error' => null,
        ]);

        $until = Carbon::parse($row->expires_at)->timezone($context->timezone())->format('d/m/Y');
        $size = number_format($result['size'] / 1048576, 1, ',', ' ');
        $subject = "Tu respaldo {$row->code} está listo";
        $body = number_format($result['rows'], 0, ',', ' ')." registros y {$result['files']} archivos en un ZIP de {$size} MB. Descárgalo en Administración › Respaldos hasta el {$until}.";
        $recipients = $row->requested_by ? [(string) $row->requested_by] : $advisors->all(['tenant_admin'])->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
        $notices->toUsers($recipients, 'respaldo.listo', $subject, $body, 'Respaldo', (string) $row->id);

        foreach ($recipients as $userId) {
            $notices->emailUser($userId, 'respaldo.listo', $subject, "Hola:\n\n{$body}\n\n{$notices->agency()}", 'Respaldo', (string) $row->id);
        }
    }

    public function failed(Throwable $e): void
    {
        if ($this->tenantId === null) {
            return;
        }

        $code = app(TenantDatabase::class)->run($this->tenantId, function () use ($e): ?string {
            DB::table('tenant_backups')->where('id', $this->backupId)->whereIn('status', ['en_cola', 'procesando'])
                ->update(['status' => 'fallido', 'finished_at' => now(), 'error' => mb_substr(IntegrationErrors::describe($e), 0, 1000)]);

            return DB::table('tenant_backups')->where('id', $this->backupId)->value('code');
        });

        IntegrationErrors::record($this->tenantId, 'job', (string) ($code ?? 'RSP'), 'Respaldo de la agencia', IntegrationErrors::describe($e), $this->tries, $this->tries);
    }
}
