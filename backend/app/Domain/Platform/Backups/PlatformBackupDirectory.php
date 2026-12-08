<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PlatformBackupDirectory
{
    public const LIMIT = 120;

    public const KINDS = [
        'diaria' => 'Diaria',
        'previa_actualizacion' => 'Antes de actualizar',
        'pitr_completa' => 'Continua completa',
        'pitr_diferencial' => 'Continua diferencial',
        'extraccion' => 'Extracción de agencia',
        'prueba' => 'Prueba de restauración',
    ];

    public function copies(): array
    {
        return $this->query(['diaria', 'previa_actualizacion'])->map(fn (object $row): array => $this->item($row))->all();
    }

    public function extractions(): array
    {
        return $this->query(['extraccion'])->map(fn (object $row): array => $this->item($row))->all();
    }

    public function restoreTests(): array
    {
        return $this->query(['prueba'])->map(fn (object $row): array => $this->item($row))->all();
    }

    public function lastDaily(): ?array
    {
        $row = $this->query(['diaria'])->first();

        return $row === null ? null : $this->item($row);
    }

    public function lastOkDaily(): ?array
    {
        $row = $this->query(['diaria'])->firstWhere('status', 'ok');

        return $row === null ? null : $this->item($row);
    }

    public function lastTest(): ?array
    {
        $row = $this->query(['prueba'])->first(fn (object $row): bool => $row->status !== 'procesando');

        return $row === null ? null : $this->item($row);
    }

    public function inProgress(string $kind): bool
    {
        return DB::connection('pgsql_platform')->table('platform_backups')->where('kind', $kind)->where('status', 'procesando')
            ->where('started_at', '>', now()->subHours(4))->exists();
    }

    public function item(object $row): array
    {
        $details = (array) json_decode((string) $row->details, true);
        $local = $row->local_path !== null && is_file((string) $row->local_path);
        $remote = $row->remote_status === 'subido';

        return [
            'id' => $row->id,
            'kind' => $row->kind,
            'kind_label' => self::KINDS[$row->kind] ?? $row->kind,
            'status' => $row->status,
            'started_at' => $row->started_at,
            'finished_at' => $row->finished_at,
            'size_bytes' => $row->size_bytes === null ? null : (int) $row->size_bytes,
            'checksum' => $row->checksum,
            'location' => match (true) {
                $local && $remote => 'ambos',
                $local => 'servidor',
                $remote => 'externo',
                default => 'ninguno',
            },
            'remote_status' => $row->remote_status,
            'encrypted' => (bool) ($details['encrypted'] ?? false),
            'tables' => isset($details['counts']) ? count((array) $details['counts']) : null,
            'rows' => isset($details['counts']) ? array_sum(array_map('intval', (array) $details['counts'])) : null,
            'files' => $details['files']['count'] ?? null,
            'steps' => $details['steps'] ?? [],
            'remote_error' => $details['remote_error'] ?? null,
            'tenant' => $row->tenant_id === null ? null : ['id' => $row->tenant_id, 'name' => $row->tenant_name],
            'reason' => $details['reason'] ?? null,
            'source_id' => $details['source_id'] ?? null,
            'result' => $details['result'] ?? null,
            'expires_at' => $row->expires_at,
            'error' => $row->error,
            'requested_by' => $row->requested_by_name ?? null,
        ];
    }

    private function query(array $kinds): Collection
    {
        return DB::connection('pgsql_platform')->table('platform_backups as b')
            ->leftJoin('platform_users as u', 'u.id', '=', 'b.requested_by')
            ->leftJoin('tenants as t', 't.id', '=', 'b.tenant_id')
            ->whereIn('b.kind', $kinds)
            ->orderByDesc('b.started_at')->orderByDesc('b.id')->limit(self::LIMIT)
            ->get(['b.*', 'u.name as requested_by_name', 't.commercial_name as tenant_name']);
    }
}
