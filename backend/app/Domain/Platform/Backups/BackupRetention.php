<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use App\Domain\Platform\Support\BackupSettings;
use Illuminate\Support\Facades\DB;
use Throwable;

final class BackupRetention
{
    public function __construct(private readonly BackupSettings $settings) {}

    public function prune(LocalBackupStore $local, ?BackupStore $remote): array
    {
        $retention = $this->settings->retention();
        $stale = DB::connection('pgsql_platform')->table('platform_backups')
            ->where('kind', 'diaria')->where('status', 'ok')->whereNotNull('local_path')
            ->orderByDesc('started_at')->offset($retention['daily_local'])->limit(1000)
            ->get(['id', 'local_path', 'details']);

        foreach ($stale as $row) {
            if (str_starts_with((string) $row->local_path, rtrim($local->root(), '/').'/')) {
                @unlink((string) $row->local_path);
            }

            $details = (array) json_decode((string) $row->details, true);
            DB::connection('pgsql_platform')->table('platform_backups')->where('id', $row->id)->update([
                'local_path' => null,
                'details' => json_encode([...$details, 'local_pruned_at' => now()->toIso8601String()], JSON_UNESCAPED_UNICODE),
            ]);
        }

        $remoteDeleted = 0;
        $remoteError = null;

        if ($remote !== null) {
            try {
                $names = collect($remote->list())->pluck('name')
                    ->filter(fn (string $name): bool => str_starts_with($name, DailyBackupRunner::PREFIX))
                    ->sortDesc()->values();

                foreach ($names->slice($retention['daily_remote']) as $name) {
                    $remote->delete($name);
                    $remoteDeleted++;
                }
            } catch (Throwable $error) {
                $remoteError = $error->getMessage();
            }
        }

        return ['local_deleted' => $stale->count(), 'remote_deleted' => $remoteDeleted, 'remote_error' => $remoteError];
    }
}
