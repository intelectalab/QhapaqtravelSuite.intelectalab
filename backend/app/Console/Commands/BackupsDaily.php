<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Platform\Backups\DailyBackupRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class BackupsDaily extends Command
{
    public const LOCK = 'kipu:backups:daily';

    protected $signature = 'backups:daily {--manual : Pedida desde la consola} {--requested-by= : Usuario de la consola que la pidió} {--restore-test : Prueba la restauración del volcado antes de empaquetarlo}';

    protected $description = 'Copia diaria de la plataforma: pg_dump, archivos, cifrado, destino externo y retención.';

    public function handle(DailyBackupRunner $runner): int
    {
        $lock = Cache::lock(self::LOCK, 4 * 3600);

        if (! $lock->get()) {
            $this->info('Ya hay una copia diaria en curso. No se hizo otra.');

            return self::SUCCESS;
        }

        try {
            $requestedBy = $this->option('manual') ? ((string) $this->option('requested-by') ?: null) : null;
            $restoreTest = (bool) $this->option('restore-test') || (! $this->option('manual') && now('America/Lima')->day === 1);
            $id = $runner->run($requestedBy, $restoreTest);
        } finally {
            $lock->release();
        }

        $row = DB::connection('pgsql_platform')->table('platform_backups')->where('id', $id)->first(['status', 'remote_status', 'size_bytes', 'error']);

        if ($row === null || $row->status !== 'ok') {
            $this->error('La copia diaria falló: '.($row->error ?? 'sin detalle'));

            return self::FAILURE;
        }

        $this->info(sprintf('Copia diaria lista (%s, %.1f MB, destino: %s).', $id, ((int) $row->size_bytes) / 1048576, $row->remote_status));

        return self::SUCCESS;
    }
}
