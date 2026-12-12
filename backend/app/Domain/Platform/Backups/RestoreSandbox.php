<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class RestoreSandbox
{
    public const PREFIX = 'kipu_restore_';

    private array $open = [];

    public static function backupFile(string $backupId): object
    {
        $row = DB::connection('pgsql_platform')->table('platform_backups')->where('id', $backupId)->whereIn('kind', ['diaria', 'previa_actualizacion'])->first();

        if ($row === null || $row->status !== 'ok') {
            throw ApiException::notFound('La copia no existe o no terminó bien.');
        }

        if ($row->local_path === null || ! is_file((string) $row->local_path)) {
            throw ApiException::unprocessable('BACKUP_NOT_LOCAL', 'Esta copia ya no está en el servidor (la retención la borró). Elige una más reciente.');
        }

        return $row;
    }

    public static function needsKey(object $row): bool
    {
        return (bool) (json_decode((string) $row->details, true)['encrypted'] ?? false);
    }

    public function open(string $backupId, ?string $privateKey = null): string
    {
        $row = self::backupFile($backupId);

        if (self::needsKey($row) && trim((string) $privateKey) === '') {
            throw ApiException::unprocessable('BACKUP_KEY_REQUIRED', ProductName::text('Esta copia está cifrada: pega la clave privada que guardaste fuera de {producto}. No se guarda.'));
        }

        $work = $this->workDirectory();

        try {
            $this->unpack((string) $row->local_path, $work, self::needsKey($row) ? (string) $privateKey : null);

            return $this->restore($work.'/bases/kipucontrol.dump', $work);
        } catch (Throwable $error) {
            File::deleteDirectory($work);
            throw $error;
        }
    }

    public function openFromDump(string $dumpPath): string
    {
        return $this->restore($dumpPath, null);
    }

    public function filesPath(string $connection): ?string
    {
        $work = $this->open[$connection]['work'] ?? null;

        return $work === null ? null : $work.'/archivos';
    }

    public function close(string $connection): void
    {
        $entry = $this->open[$connection] ?? null;
        unset($this->open[$connection]);
        DB::purge($connection);

        if ($entry !== null) {
            self::drop((string) $entry['database']);
            if ($entry['work'] !== null) {
                File::deleteDirectory((string) $entry['work']);
            }
        }
    }

    public static function drop(string $database): void
    {
        if (! str_starts_with($database, self::PREFIX) || preg_match('/^[a-z0-9_]+$/', $database) !== 1) {
            throw new RuntimeException('Solo se borran bases temporales de restauración.');
        }

        DB::connection('pgsql_owner')->statement('drop database if exists "'.$database.'" with (force)');
    }

    public static function createdAt(string $database): ?int
    {
        return preg_match('/^'.self::PREFIX.'(\d{10})_[a-z0-9]{4}$/', $database, $match) === 1 ? (int) $match[1] : null;
    }

    private function restore(string $dump, ?string $work): string
    {
        if (! is_file($dump)) {
            throw new RuntimeException('La copia no trae la base principal (bases/kipucontrol.dump).');
        }

        $database = self::PREFIX.now()->getTimestamp().'_'.Str::lower(Str::random(4));
        $owner = (array) config('database.connections.pgsql_owner');
        DB::connection('pgsql_owner')->statement('create database "'.$database.'" template template0');
        $this->open[$database] = ['database' => $database, 'work' => $work];

        $result = Process::timeout(3600)->env(['PGPASSWORD' => (string) $owner['password']])->run([
            'pg_restore', '--no-owner', '--exit-on-error', '-h', (string) $owner['host'], '-p', (string) $owner['port'], '-U', (string) $owner['username'], '-d', $database, $dump,
        ]);

        if (! $result->successful()) {
            $this->close($database);
            throw new RuntimeException('pg_restore no pudo restaurar la copia: '.trim(mb_substr($result->errorOutput(), 0, 400)));
        }

        config(["database.connections.{$database}" => [...$owner, 'database' => $database]]);

        return $database;
    }

    private function unpack(string $file, string $work, ?string $privateKey): void
    {
        if ($privateKey === null) {
            $result = Process::timeout(3600)->run(['tar', '-xf', $file, '-C', $work]);
        } else {
            $identity = $work.'/.identidad';
            file_put_contents($identity, trim($privateKey)."\n");
            chmod($identity, 0600);

            try {
                $result = Process::timeout(3600)->run(['bash', '-o', 'pipefail', '-c', 'age -d -i "$1" "$2" | tar -xf - -C "$3"', 'abrir', $identity, $file, $work]);
            } finally {
                @unlink($identity);
            }

            if (! $result->successful() && str_contains($result->errorOutput(), 'no identity matched')) {
                throw ApiException::unprocessable('BACKUP_KEY_INVALID', 'La clave privada no abre esta copia. Revisa que sea la que se generó antes de esta fecha.');
            }
        }

        if (! $result->successful()) {
            throw new RuntimeException('No pude abrir la copia: '.trim(mb_substr($result->errorOutput(), 0, 400)));
        }
    }

    private function workDirectory(): string
    {
        $work = rtrim((string) config('backups.work_path'), '/').'/restauracion-'.Str::lower(Str::random(8));
        File::ensureDirectoryExists($work, 0700);

        return $work;
    }
}
