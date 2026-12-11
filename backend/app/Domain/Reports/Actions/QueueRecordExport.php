<?php

declare(strict_types=1);

namespace App\Domain\Reports\Actions;

use App\Domain\Iam\Models\User;
use App\Domain\Reports\Support\ReportExports;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Jobs\BuildRecordExport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class QueueRecordExport
{
    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    public function __invoke(User $actor, string $key, string $name, array $filters, string $format, ?string $idempotencyKey = null): array
    {
        $tenantId = $this->context->idOrFail();
        $id = (string) Str::uuid7();

        $code = DB::transaction(function () use ($actor, $key, $name, $filters, $format, $idempotencyKey, $tenantId, $id): string {
            $code = ReportExports::nextCode();
            DB::table('report_exports')->insert([
                'id' => $id,
                'code' => $code,
                'report_name' => mb_substr($name, 0, 200),
                'report_key' => $key,
                'filters' => json_encode($filters, JSON_UNESCAPED_UNICODE),
                'scope' => $filters === [] ? 'detailed' : 'filtered',
                'format' => $format,
                'status' => 'en_cola',
                'requested_by' => $actor->getKey(),
                'idempotency_key' => $idempotencyKey === null ? null : mb_substr($idempotencyKey, 0, 80),
                'expires_at' => now()->addDays(ReportExports::DAYS_AVAILABLE),
                'created_by' => $actor->getKey(),
            ]);
            $this->audit->log('Exportación', $code, 'solicitar', null, "{$name} · {$format} · en cola", ['filters' => $filters]);
            dispatch((new BuildRecordExport($id))->forTenant($tenantId))->afterCommit();

            return $code;
        });

        $row = DB::table('report_exports')->where('id', $id)->first(['status', 'rows_count', 'expires_at']);

        return [
            'id' => $id,
            'export_id' => $id,
            'code' => $code,
            'name' => $name,
            'format' => $format,
            'filters' => (object) $filters,
            'status' => $row->status ?? 'en_cola',
            'rows' => $row?->rows_count === null ? null : (int) $row->rows_count,
            'expires_at' => $row->expires_at ?? null,
            'download_url' => "/api/v1/reports/exports/{$id}/download",
        ];
    }
}
