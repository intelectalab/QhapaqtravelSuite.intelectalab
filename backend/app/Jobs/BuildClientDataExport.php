<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Admin\Support\IntegrationErrors;
use App\Domain\Admin\Support\StaffNotices;
use App\Domain\Crm\Actions\ClientDataExports;
use App\Domain\Crm\Support\ClientDataPackage;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\Jobs\TenantAware;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Throwable;

final class BuildClientDataExport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAware;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(public readonly string $exportId)
    {
        $this->onQueue('reports');
    }

    public function handle(ClientDataPackage $package, StaffNotices $notices, AuditLogger $audit): void
    {
        $row = DB::table('crm_data_exports')->where('id', $this->exportId)->first();

        if ($row === null || ! in_array($row->status, ['en_cola', 'procesando'], true)) {
            return;
        }

        $client = DB::table('crm_clients')->where('id', $row->client_id)->first();

        if ($client === null) {
            DB::table('crm_data_exports')->where('id', $row->id)->update(['status' => 'fallido', 'error' => 'El cliente ya no existe.', 'finished_at' => now()]);

            return;
        }

        DB::table('crm_data_exports')->where('id', $row->id)->update(['status' => 'procesando']);
        $path = 'exports/'.$this->tenantId.'/arco/'.$row->code.'-'.$client->code.'.zip';
        $result = $package->build($client, (string) $row->code, $path);

        DB::table('crm_data_exports')->where('id', $row->id)->update([
            'status' => 'disponible',
            'file_path' => $path,
            'size_bytes' => $result['size'],
            'checksum' => $result['checksum'],
            'counts' => json_encode($result['counts'], JSON_UNESCAPED_UNICODE),
            'finished_at' => now(),
        ]);

        $actor = $row->requested_by !== null ? User::query()->whereKey($row->requested_by)->first() : null;
        $audit->log(ClientDataExports::ENTITY, (string) $client->code, 'exportar', null, $row->code.' · '.$result['counts']['reservas'].' reservas, '.$result['counts']['pagos'].' pagos, '.$result['counts']['mensajes'].' mensajes, '.$result['counts']['documentos'].' documentos', actor: $actor);
        $notices->toUser($row->requested_by, 'exportacion.lista', "El paquete de datos {$row->code} está listo", "Datos de {$client->name}. Descárgalo desde la ficha del cliente durante ".ClientDataExports::DAYS.' días.', 'Datos del cliente', (string) $row->id);
    }

    public function failed(Throwable $e): void
    {
        if ($this->tenantId === null) {
            return;
        }

        $code = app(TenantDatabase::class)->run($this->tenantId, function () use ($e): ?string {
            DB::table('crm_data_exports')->where('id', $this->exportId)->whereIn('status', ['en_cola', 'procesando'])->update(['status' => 'fallido', 'error' => mb_substr($e->getMessage(), 0, 900), 'finished_at' => now()]);

            return DB::table('crm_data_exports')->where('id', $this->exportId)->value('code');
        });

        IntegrationErrors::record($this->tenantId, 'job', (string) ($code ?? 'DAT'), 'Paquete de datos del cliente', IntegrationErrors::describe($e), $this->tries, $this->tries);
    }
}
