<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use Carbon\CarbonImmutable;

final class PitrStatus
{
    public const STALE_MINUTES = 15;

    public function read(): array
    {
        $path = (string) config('backups.pgbackrest_status_path');
        $raw = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($raw)) {
            return $this->empty('No hay estado de la copia continua: el servicio pgbackrest no está corriendo o no está configurado.');
        }

        $stanza = collect((array) ($raw['info'] ?? []))->first();
        $archiver = (array) ($raw['archiver'] ?? []);
        $lastArchived = $this->time($archiver['last_archived_time'] ?? null);
        $lastFailed = $this->time($archiver['last_failed_time'] ?? null);
        $generated = $this->time($raw['generated_at'] ?? null);

        if (! is_array($stanza)) {
            return [...$this->empty((string) ($raw['message'] ?? 'pgBackRest todavía no creó la copia continua.')), 'last_archived_at' => $lastArchived?->toIso8601String(), 'checked_at' => $generated?->toIso8601String()];
        }

        $backups = collect((array) ($stanza['backup'] ?? []));
        $fulls = $backups->where('type', 'full');
        $oldest = $backups->min(fn (array $backup): int => (int) ($backup['timestamp']['start'] ?? PHP_INT_MAX));
        $lastFull = $fulls->max(fn (array $backup): int => (int) ($backup['timestamp']['stop'] ?? 0));
        $lastBackup = $backups->sortByDesc(fn (array $backup): int => (int) ($backup['timestamp']['stop'] ?? 0))->first();
        $ok = (int) ($stanza['status']['code'] ?? 99) === 0;
        $failing = $lastFailed !== null && ($lastArchived === null || $lastFailed->greaterThan($lastArchived));
        $limit = now()->subMinutes(self::STALE_MINUTES);
        $stale = $lastArchived === null || $lastArchived->lessThan($limit) || $failing || ($generated !== null && $generated->lessThan($limit));

        return [
            'available' => $ok && $backups->isNotEmpty(),
            'last_archived_at' => $lastArchived?->toIso8601String(),
            'last_failed_at' => $lastFailed?->toIso8601String(),
            'last_failed_wal' => $archiver['last_failed_wal'] ?? null,
            'recoverable_from' => $oldest === null || $oldest === PHP_INT_MAX ? null : CarbonImmutable::createFromTimestamp($oldest)->toIso8601String(),
            'last_full_at' => $lastFull ? CarbonImmutable::createFromTimestamp($lastFull)->toIso8601String() : null,
            'last_backup' => $lastBackup === null ? null : [
                'type' => $lastBackup['type'] ?? null,
                'at' => isset($lastBackup['timestamp']['stop']) ? CarbonImmutable::createFromTimestamp((int) $lastBackup['timestamp']['stop'])->toIso8601String() : null,
                'size_bytes' => (int) ($lastBackup['info']['repository']['delta'] ?? $lastBackup['info']['repository']['size'] ?? 0),
            ],
            'last_run' => $raw['last_run'] ?? null,
            'backups' => $backups->count(),
            'repos' => collect((array) ($stanza['repo'] ?? []))->map(fn (array $repo): array => [
                'name' => (int) ($repo['key'] ?? 0) === 1 ? 'Servidor' : 'Destino externo',
                'status' => (int) ($repo['status']['code'] ?? 99) === 0 ? 'ok' : (string) ($repo['status']['message'] ?? 'con error'),
                'encrypted' => ($repo['cipher'] ?? 'none') !== 'none',
            ])->values()->all(),
            'stale' => $stale,
            'message' => $ok ? null : (string) ($stanza['status']['message'] ?? 'pgBackRest informa un error.'),
            'checked_at' => $generated?->toIso8601String(),
        ];
    }

    private function empty(string $message): array
    {
        return [
            'available' => false, 'last_archived_at' => null, 'last_failed_at' => null, 'last_failed_wal' => null,
            'recoverable_from' => null, 'last_full_at' => null, 'last_backup' => null, 'last_run' => null, 'backups' => 0,
            'repos' => [], 'stale' => true, 'message' => $message, 'checked_at' => null,
        ];
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? CarbonImmutable::createFromTimestamp((int) $value) : CarbonImmutable::parse((string) $value);
    }
}
