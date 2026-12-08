<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Platform\Backups\RestoreSandbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

final class BackupsCleanup extends Command
{
    public const MAX_HOURS = 6;

    protected $signature = 'backups:cleanup';

    protected $description = 'Borra bases temporales de restauración, carpetas de trabajo huérfanas y extracciones vencidas.';

    public function handle(): int
    {
        $limit = now()->subHours(self::MAX_HOURS)->getTimestamp();
        $databases = collect(DB::connection('pgsql_owner')->select("select datname from pg_database where datname like 'kipu\\_restore\\_%'"))->pluck('datname');
        $dropped = 0;

        foreach ($databases as $database) {
            $created = RestoreSandbox::createdAt((string) $database);
            if ($created !== null && $created < $limit) {
                RestoreSandbox::drop((string) $database);
                $dropped++;
            }
        }

        $work = (string) config('backups.work_path');
        $folders = 0;
        foreach (is_dir($work) ? File::directories($work) : [] as $folder) {
            if (filemtime($folder) < $limit) {
                File::deleteDirectory($folder);
                $folders++;
            }
        }

        $expired = DB::connection('pgsql_platform')->table('platform_backups')->where('kind', 'extraccion')->whereNotNull('local_path')->where('expires_at', '<', now())->get(['id', 'local_path']);
        foreach ($expired as $row) {
            if (str_starts_with((string) $row->local_path, rtrim((string) config('backups.extractions_path'), '/').'/')) {
                @unlink((string) $row->local_path);
            }
            DB::connection('pgsql_platform')->table('platform_backups')->where('id', $row->id)->update(['local_path' => null]);
        }

        $this->info("Bases temporales borradas: {$dropped}. Carpetas de trabajo borradas: {$folders}. Extracciones vencidas: {$expired->count()}.");

        return self::SUCCESS;
    }
}
