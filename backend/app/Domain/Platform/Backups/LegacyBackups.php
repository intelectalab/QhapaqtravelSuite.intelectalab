<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use Illuminate\Support\Carbon;

final class LegacyBackups
{
    public const PATTERN = '*.sql.gz';

    public function list(): array
    {
        $folder = rtrim((string) config('backups.legacy_path'), '/');
        $host = rtrim((string) config('backups.legacy_host_path'), '/');

        if ($folder === '' || ! is_dir($folder) || ! is_readable($folder)) {
            return [];
        }

        $files = glob($folder.'/'.self::PATTERN) ?: [];
        usort($files, fn (string $a, string $b): int => (int) filemtime($b) <=> (int) filemtime($a));

        return array_map(fn (string $file): array => [
            'name' => basename($file),
            'size_bytes' => (int) filesize($file),
            'modified_at' => Carbon::createFromTimestamp((int) filemtime($file))->toIso8601String(),
            'host_path' => ($host !== '' ? $host : $folder).'/'.basename($file),
            'format' => 'sql.gz',
            'readonly' => true,
        ], $files);
    }
}
