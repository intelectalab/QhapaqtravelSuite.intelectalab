<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class BackupsRegisterFile extends Command
{
    public const KINDS = ['previa_actualizacion', 'diaria'];

    protected $signature = 'backups:register-file {path : Ruta del archivo dentro del contenedor} {--kind=previa_actualizacion : previa_actualizacion o diaria} {--reason= : Por qué se hizo la copia}';

    protected $description = 'Registra en la consola una copia hecha fuera de la aplicación (antes de actualizar o de restaurar), con su tamaño y checksum.';

    public function handle(): int
    {
        $path = (string) $this->argument('path');
        $kind = (string) $this->option('kind');

        if (! in_array($kind, self::KINDS, true)) {
            $this->error('El tipo debe ser '.implode(' o ', self::KINDS).'.');

            return self::FAILURE;
        }

        if (! is_file($path) || ! is_readable($path)) {
            $this->error("No encuentro o no puedo leer {$path}.");

            return self::FAILURE;
        }

        $modified = now()->setTimestamp((int) filemtime($path));
        $reason = trim((string) $this->option('reason'));

        DB::connection('pgsql_platform')->table('platform_backups')->insert([
            'kind' => $kind,
            'status' => 'ok',
            'started_at' => $modified,
            'finished_at' => $modified,
            'size_bytes' => (int) filesize($path),
            'checksum' => hash_file('sha256', $path),
            'local_path' => $path,
            'remote_status' => 'sin_destino',
            'details' => json_encode([
                'registered' => true,
                'encrypted' => str_ends_with($path, '.age'),
                'file_name' => basename($path),
                'reason' => $reason === '' ? null : mb_substr($reason, 0, 300),
                'steps' => [],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $this->info('Copia registrada: '.basename($path));

        return self::SUCCESS;
    }
}
