<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Platform\Backups\PgBackRestConfig;
use App\Domain\Platform\Support\BackupSettings;
use Illuminate\Console\Command;

final class BackupsSyncConfig extends Command
{
    protected $signature = 'backups:sync-config';

    protected $description = 'Escribe la configuración de pgBackRest (copia continua) según el destino y la retención de la consola.';

    public function handle(BackupSettings $settings, PgBackRestConfig $config): int
    {
        $directory = rtrim((string) config('backups.pgbackrest_conf_path'), '/');

        if (! is_dir($directory) && ! @mkdir($directory, 0750, true) && ! is_dir($directory)) {
            $this->error("No existe la carpeta de configuración de pgBackRest ({$directory}).");

            return self::FAILURE;
        }

        $destination = $settings->destination();
        $files = $config->files($destination, $settings->retention(), $settings->cipherPass(), (string) config('backups.pgbackrest_stanza'));

        foreach ($files as $name => $content) {
            $target = $directory.'/'.$name;
            $partial = $target.'.parcial';
            file_put_contents($partial, $content);
            chmod($partial, 0640);
            rename($partial, $target);
        }

        foreach ([PgBackRestConfig::SFTP_KEY_FILE] as $optional) {
            if (! isset($files[$optional]) && is_file($directory.'/'.$optional)) {
                unlink($directory.'/'.$optional);
            }
        }

        $this->info($config->repo2Supported($destination)
            ? 'Configuración de pgBackRest escrita con el destino externo como segundo repositorio.'
            : 'Configuración de pgBackRest escrita solo con el repositorio del servidor.');

        return self::SUCCESS;
    }
}
