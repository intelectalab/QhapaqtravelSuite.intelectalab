<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use App\Domain\Admin\Actions\RequestTenantBackup;
use App\Domain\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class TenantBackupDirectory
{
    public const STATUSES = ['en_cola' => 'En cola', 'procesando' => 'Procesando', 'disponible' => 'Listo', 'fallido' => 'Falló', 'vencido' => 'Vencido'];

    public const LIMIT = 100;

    public function __construct(private readonly TenantBackupSchedule $schedule, private readonly TenantContext $context) {}

    public function overview(): array
    {
        $items = DB::table('tenant_backups as b')->leftJoin('iam_users as u', 'u.id', '=', 'b.requested_by')
            ->orderByDesc('b.created_at')->limit(self::LIMIT)
            ->get(['b.code', 'b.trigger', 'b.status', 'b.size_bytes', 'b.counts', 'b.created_at', 'b.finished_at', 'b.expires_at', 'b.error', 'u.name as requested_by'])
            ->map(fn (object $row): array => $this->item($row))->all();
        $last = collect($items)->firstWhere('status', 'disponible');
        $now = CarbonImmutable::now($this->context->timezone());

        return [
            'items' => $items,
            'schedule' => $this->schedule->current(),
            'summary' => [
                'last' => $last === null ? null : ['code' => $last['code'], 'finished_at' => $last['finished_at'], 'size_bytes' => $last['size_bytes'], 'expires_at' => $last['expires_at']],
                'next_scheduled_at' => $this->schedule->nextRun($now)?->toIso8601String(),
                'in_progress' => collect($items)->first(fn (array $item): bool => in_array($item['status'], ['en_cola', 'procesando'], true))['code'] ?? null,
            ],
            'options' => [
                'frequencies' => collect(TenantBackupSchedule::FREQUENCIES)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
                'retention_days' => RequestTenantBackup::RETENTION_DAYS,
            ],
        ];
    }

    private function item(object $row): array
    {
        $counts = is_string($row->counts) ? (array) json_decode($row->counts, true) : [];
        $expired = $row->status === 'disponible' && Carbon::parse($row->expires_at)->isPast();
        $status = $expired ? 'vencido' : (string) $row->status;

        return [
            'code' => (string) $row->code,
            'trigger' => (string) $row->trigger,
            'trigger_label' => RequestTenantBackup::TRIGGERS[$row->trigger] ?? (string) $row->trigger,
            'status' => $status,
            'status_label' => self::STATUSES[$status] ?? $status,
            'requested_by' => $row->requested_by,
            'size_bytes' => $row->size_bytes === null ? null : (int) $row->size_bytes,
            'rows' => array_sum(array_map('intval', $counts)),
            'sheets' => count($counts),
            'created_at' => Carbon::parse($row->created_at)->toIso8601String(),
            'finished_at' => $row->finished_at ? Carbon::parse($row->finished_at)->toIso8601String() : null,
            'expires_at' => Carbon::parse($row->expires_at)->toIso8601String(),
            'error' => $row->status === 'fallido' ? 'No se pudo armar el respaldo. Vuelve a intentarlo; si se repite, escríbenos.' : null,
            'can_download' => $status === 'disponible',
        ];
    }
}
