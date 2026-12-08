<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use App\Domain\Admin\Support\TenantBackupPackage;
use App\Domain\Platform\Support\BackupSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Throwable;

final class DailyBackupRunner
{
    public const PREFIX = 'kipucontrol-diaria-';

    private const PLATFORM = 'pgsql_platform';

    private array $steps = [];

    public function __construct(
        private readonly BackupSettings $settings,
        private readonly BackupStoreFactory $stores,
        private readonly BackupRetention $retention,
        private readonly RestoreRunner $restores,
    ) {}

    public function run(?string $requestedBy = null, bool $restoreTest = false, string $kind = 'diaria'): string
    {
        $this->steps = [];
        $startedAt = now();
        $id = (string) DB::connection(self::PLATFORM)->table('platform_backups')->insertGetId([
            'kind' => $kind,
            'status' => 'procesando',
            'started_at' => $startedAt,
            'remote_status' => $this->settings->type() === 'none' ? 'sin_destino' : 'pendiente',
            'requested_by' => $requestedBy,
            'details' => json_encode(['steps' => [], 'manual' => $requestedBy !== null], JSON_UNESCAPED_UNICODE),
        ]);

        $work = rtrim((string) config('backups.work_path'), '/').'/diaria-'.Str::lower(Str::random(8));
        File::ensureDirectoryExists($work.'/bases');
        $details = ['manual' => $requestedBy !== null];

        try {
            $snapshot = $this->dumpMain($work.'/bases/kipucontrol.dump');
            $details['counts'] = $snapshot['counts'];
            $details['rls'] = $snapshot['rls'];
            $details['databases'] = ['kipucontrol' => $snapshot['database']];
            $cms = $this->dumpCms($work.'/bases/rutaslibres_cms.dump');
            if ($cms !== null) {
                $details['databases']['rutaslibres_cms'] = $cms;
            }
            $details['files'] = $this->mirrorFiles($work.'/archivos');

            if ($restoreTest) {
                $details['restore_test_id'] = $this->step('Prueba de restauración', fn (): string => $this->restores->testDump($id, $work.'/bases/kipucontrol.dump', $details['counts'], $details['rls']));
            }

            $publicKey = $this->settings->publicKey();
            $name = self::PREFIX.$startedAt->copy()->utc()->format('Ymd-His').($publicKey === null ? '.tar' : '.tar.age');
            $local = $this->stores->local();
            $target = $local->path($name);
            $this->package($work, $target, $publicKey);
            $details['encrypted'] = $publicKey !== null;
            $details['file_name'] = $name;
            $size = (int) filesize($target);
            $checksum = (string) hash_file('sha256', $target);

            DB::connection(self::PLATFORM)->table('platform_backups')->where('id', $id)->update([
                'local_path' => $target, 'size_bytes' => $size, 'checksum' => $checksum,
                'details' => json_encode([...$details, 'steps' => $this->steps], JSON_UNESCAPED_UNICODE),
            ]);

            $remoteStatus = $this->upload($target, $name, $details);
            $details['retention'] = $this->step('Retención', fn (): array => $this->retention->prune($local, $this->safeRemote()));

            DB::connection(self::PLATFORM)->table('platform_backups')->where('id', $id)->update([
                'status' => 'ok',
                'finished_at' => now(),
                'remote_status' => $remoteStatus,
                'details' => json_encode([...$details, 'steps' => $this->steps], JSON_UNESCAPED_UNICODE),
            ]);
        } catch (Throwable $error) {
            DB::connection(self::PLATFORM)->table('platform_backups')->where('id', $id)->update([
                'status' => 'fallido',
                'finished_at' => now(),
                'remote_status' => $this->settings->type() === 'none' ? 'sin_destino' : 'fallido',
                'error' => mb_substr($error->getMessage(), 0, 1000),
                'details' => json_encode([...$details, 'steps' => $this->steps], JSON_UNESCAPED_UNICODE),
            ]);
        } finally {
            File::deleteDirectory($work);
        }

        return $id;
    }

    private function dumpMain(string $target): array
    {
        return $this->step('Base de datos principal', function () use ($target): array {
            $config = (array) config('database.connections.pgsql_owner');
            $pdo = new PDO(sprintf('pgsql:host=%s;port=%s;dbname=%s', $config['host'], $config['port'], $config['database']), (string) $config['username'], (string) $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('begin transaction isolation level repeatable read read only');
            $snapshot = (string) $pdo->query('select pg_export_snapshot()')->fetchColumn();

            $this->pgDump($config, (string) $config['database'], $target, $snapshot);

            $tables = $pdo->query("select c.relname from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relkind in ('r', 'p') and not c.relispartition order by c.relname")->fetchAll(PDO::FETCH_COLUMN);
            $counts = [];
            foreach ($tables as $table) {
                $counts[(string) $table] = (int) $pdo->query('select count(*) from public.'.$this->quote((string) $table))->fetchColumn();
            }
            $rls = $pdo->query("select c.relname from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relkind in ('r', 'p') and not c.relispartition and c.relrowsecurity order by c.relname")->fetchAll(PDO::FETCH_COLUMN);
            $pdo->exec('commit');

            return ['counts' => $counts, 'rls' => array_map('strval', $rls), 'database' => ['size' => (int) filesize($target), 'tables' => count($counts)]];
        });
    }

    private function dumpCms(string $target): ?array
    {
        $config = (array) config('database.connections.pgsql_owner');
        $name = (string) config('backups.cms_database');
        $exists = $name !== '' && DB::connection('pgsql_owner')->selectOne('select 1 as ok from pg_database where datname = ?', [$name]) !== null;

        if (! $exists) {
            $this->steps[] = ['step' => 'Base del blog', 'ok' => true, 'detail' => "Se saltó: no existe la base {$name} en este servidor.", 'seconds' => 0];

            return null;
        }

        return $this->step('Base del blog', function () use ($config, $name, $target): array {
            $this->pgDump($config, $name, $target, null);

            return ['size' => (int) filesize($target)];
        });
    }

    private function pgDump(array $config, string $database, string $target, ?string $snapshot): void
    {
        $command = ['pg_dump', '-Fc', '--no-owner', '-h', (string) $config['host'], '-p', (string) $config['port'], '-U', (string) $config['username'], '-d', $database, '-f', $target];
        if ($snapshot !== null) {
            $command[] = '--snapshot='.$snapshot;
        }

        $result = Process::timeout(3600)->env(['PGPASSWORD' => (string) $config['password']])->run($command);

        if (! $result->successful()) {
            throw new RuntimeException("pg_dump de {$database} falló: ".trim(mb_substr($result->errorOutput(), 0, 400)));
        }
    }

    private function mirrorFiles(string $root): array
    {
        return $this->step('Archivos', function () use ($root): array {
            $disks = array_values(array_unique([(string) config('filesystems.default'), 'local']));
            $files = 0;
            $bytes = 0;

            foreach ($disks as $disk) {
                $prefixes = $disk === (string) config('filesystems.default') ? [''] : TenantBackupPackage::LOCAL_PREFIXES;
                foreach ($prefixes as $prefix) {
                    foreach (Storage::disk($disk)->allFiles($prefix) as $path) {
                        $target = $root.'/'.$path;
                        if (is_file($target)) {
                            continue;
                        }
                        File::ensureDirectoryExists(dirname($target));
                        $in = Storage::disk($disk)->readStream($path);
                        $out = fopen($target, 'wb');
                        if (! is_resource($in) || $out === false) {
                            throw new RuntimeException("No pude copiar el archivo {$path}.");
                        }
                        $bytes += (int) stream_copy_to_stream($in, $out);
                        fclose($in);
                        fclose($out);
                        $files++;
                    }
                }
            }

            return ['count' => $files, 'bytes' => $bytes];
        });
    }

    private function package(string $work, string $target, ?string $publicKey): void
    {
        $this->step($publicKey === null ? 'Empaquetado sin cifrar' : 'Empaquetado y cifrado', function () use ($work, $target, $publicKey): array {
            $partial = $target.'.parcial';
            $script = $publicKey === null
                ? 'tar -cf "$2" -C "$1" .'
                : 'tar -cf - -C "$1" . | age -r "$3" -o "$2"';
            $result = Process::timeout(3600)->run(['bash', '-o', 'pipefail', '-c', $script, 'empaquetar', $work, $partial, (string) $publicKey]);

            if (! $result->successful()) {
                @unlink($partial);
                throw new RuntimeException('No pude empaquetar la copia: '.trim(mb_substr($result->errorOutput(), 0, 400)));
            }

            rename($partial, $target);
            chmod($target, 0600);

            return ['encrypted' => $publicKey !== null];
        });
    }

    private function upload(string $target, string $name, array &$details): string
    {
        if ($this->settings->type() === 'none') {
            $this->steps[] = ['step' => 'Destino externo', 'ok' => true, 'detail' => 'Sin destino externo: la copia quedó solo en el servidor.', 'seconds' => 0];

            return 'sin_destino';
        }

        $started = microtime(true);

        try {
            $this->stores->remote()?->put($target, $name);
            $this->steps[] = ['step' => 'Destino externo', 'ok' => true, 'detail' => 'Copia subida al destino externo.', 'seconds' => round(microtime(true) - $started, 1)];

            return 'subido';
        } catch (Throwable $error) {
            $details['remote_error'] = $error->getMessage();
            $this->steps[] = ['step' => 'Destino externo', 'ok' => false, 'detail' => $error->getMessage(), 'seconds' => round(microtime(true) - $started, 1)];

            return 'fallido';
        }
    }

    private function safeRemote(): ?BackupStore
    {
        try {
            return $this->stores->remote();
        } catch (Throwable) {
            return null;
        }
    }

    private function step(string $label, callable $work): mixed
    {
        $started = microtime(true);

        try {
            $result = $work();
            $this->steps[] = ['step' => $label, 'ok' => true, 'detail' => null, 'seconds' => round(microtime(true) - $started, 1)];

            return $result;
        } catch (Throwable $error) {
            $this->steps[] = ['step' => $label, 'ok' => false, 'detail' => $error->getMessage(), 'seconds' => round(microtime(true) - $started, 1)];
            throw $error;
        }
    }

    private function quote(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
}
