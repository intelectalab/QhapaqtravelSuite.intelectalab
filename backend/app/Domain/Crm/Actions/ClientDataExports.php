<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Crm\Support\Portfolio;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Jobs\BuildClientDataExport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class ClientDataExports
{
    public const ENTITY = 'Datos del cliente';

    public const DAYS = 7;

    public const URL_MINUTES = 5;

    public function __construct(
        private readonly ClientWorkflow $clients,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public function request(string $clientCode, ?string $caseCode, User $actor): array
    {
        $client = $this->client($clientCode, $actor);
        $case = $caseCode === null ? null : DB::table('crm_cases')->where('code', $caseCode)->where('client_id', $client->id)->where('type_code', ArcoRequests::CASE_TYPE)->first(['id', 'code']);

        if ($caseCode !== null && $case === null) {
            throw ApiException::unprocessable('ARCO-04', 'La solicitud ARCO indicada no es de este cliente.');
        }

        if (DB::table('crm_data_exports')->where('client_id', $client->id)->whereIn('status', ['en_cola', 'procesando'])->exists()) {
            throw ApiException::conflict('ARCO-06', 'Ya se está armando un paquete de datos de este cliente. Espera a que termine.');
        }

        $tenantId = $this->context->idOrFail();
        $id = (string) Str::uuid7();

        DB::transaction(function () use ($client, $case, $actor, $id, $tenantId): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [$tenantId.':crm-data-exports']);
            $code = sprintf('DAT-%05d', (int) DB::table('crm_data_exports')->count() + 1);
            DB::table('crm_data_exports')->insert([
                'id' => $id,
                'code' => $code,
                'client_id' => $client->id,
                'case_id' => $case?->id,
                'status' => 'en_cola',
                'requested_by' => $actor->getKey(),
                'expires_at' => now()->addDays(self::DAYS),
                'created_at' => now(),
            ]);
            $this->audit->log(self::ENTITY, (string) $client->code, 'exportar_solicitado', null, $code.($case !== null ? ' · solicitud '.$case->code : ''));
            dispatch((new BuildClientDataExport($id))->forTenant($tenantId))->afterCommit();
        });

        return $this->present(DB::table('crm_data_exports')->where('id', $id)->first());
    }

    public function list(string $clientCode, User $actor): array
    {
        $client = $this->client($clientCode, $actor);
        $this->purgeExpired();

        return DB::table('crm_data_exports')->where('client_id', $client->id)->orderByDesc('created_at')->limit(20)->get()->map(fn (object $row): array => $this->present($row))->all();
    }

    public function download(string $id, User $actor): array
    {
        $row = Str::isUuid($id) ? DB::table('crm_data_exports')->where('id', $id)->first() : null;

        if ($row === null) {
            throw ApiException::notFound('Ese paquete de datos no existe.');
        }

        $client = DB::table('crm_clients')->where('id', $row->client_id)->first(['code']);
        $this->client((string) $client?->code, $actor);

        if ($row->status !== 'disponible' || Carbon::parse($row->expires_at)->isPast() || ! Storage::disk('local')->exists((string) $row->file_path)) {
            throw new ApiException(410, 'GONE', 'ARCO-07', 'Este paquete ya no está disponible. Arma uno nuevo.');
        }

        $expires = CarbonImmutable::now()->addMinutes(self::URL_MINUTES);

        try {
            $url = Storage::disk('local')->temporaryUrl((string) $row->file_path, $expires);
        } catch (RuntimeException) {
            throw ApiException::conflict('DOCUMENT_UNAVAILABLE', 'El archivo no está disponible en este momento.');
        }

        $this->audit->log(self::ENTITY, (string) $client?->code, 'exportar_descargado', null, (string) $row->code);

        return ['url' => $url, 'expires_at' => $expires->toIso8601String(), 'file_name' => $row->code.'.zip'];
    }

    public function purgeExpired(): int
    {
        $expired = DB::table('crm_data_exports')->where('status', 'disponible')->where('expires_at', '<', now())->get(['id', 'file_path']);

        foreach ($expired as $row) {
            if ($row->file_path !== null) {
                Storage::disk('local')->delete((string) $row->file_path);
            }

            DB::table('crm_data_exports')->where('id', $row->id)->update(['status' => 'vencido', 'file_path' => null]);
        }

        return $expired->count();
    }

    public function present(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'code' => (string) $row->code,
            'status' => (string) $row->status,
            'case' => $row->case_id !== null ? DB::table('crm_cases')->where('id', $row->case_id)->value('code') : null,
            'size_bytes' => $row->size_bytes === null ? null : (int) $row->size_bytes,
            'counts' => (array) json_decode((string) ($row->counts ?? '{}'), true),
            'requested_by' => $row->requested_by !== null ? DB::table('iam_users')->where('id', $row->requested_by)->value('name') : null,
            'created_at' => Carbon::parse($row->created_at)->toIso8601String(),
            'finished_at' => $row->finished_at !== null ? Carbon::parse($row->finished_at)->toIso8601String() : null,
            'expires_at' => Carbon::parse($row->expires_at)->toIso8601String(),
            'error' => $row->error,
        ];
    }

    private function client(string $code, User $actor): object
    {
        if (Portfolio::ownOnly($actor)) {
            throw ApiException::forbidden('ARCO-03', 'Las solicitudes de datos personales las atiende Gerencia o la administración de la agencia.', ['crm.records.reassign']);
        }

        return $this->clients->client($code, $actor);
    }
}
