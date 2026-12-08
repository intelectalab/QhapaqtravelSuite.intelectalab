<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use App\Domain\Admin\Support\TenantBackupPackage;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RestoreRunner
{
    private const PLATFORM = 'pgsql_platform';

    public function __construct(
        private readonly RestoreSandbox $sandbox,
        private readonly RestoreVerifier $verifier,
        private readonly TenantBackupPackage $package,
    ) {}

    public function extract(string $rowId, ?string $privateKey): void
    {
        $row = DB::connection(self::PLATFORM)->table('platform_backups')->where('id', $rowId)->first();
        $details = (array) json_decode((string) $row->details, true);
        $connection = null;

        try {
            $connection = $this->sandbox->open((string) $details['source_id'], $privateKey);
            $directory = rtrim((string) config('backups.extractions_path'), '/');
            if (! is_dir($directory)) {
                mkdir($directory, 0700, true);
            }
            $target = $directory.'/extraccion-'.$rowId.'.zip';
            $result = $this->package->build((string) $row->tenant_id, $target, $connection, $this->sandbox->filesPath($connection));

            $this->finish($rowId, 'ok', [...$details, 'counts' => $result['counts'], 'rows' => $result['rows'], 'files' => ['count' => $result['files']]], [
                'local_path' => $target, 'size_bytes' => $result['size'], 'checksum' => $result['checksum'],
            ]);
        } catch (Throwable $error) {
            $this->finish($rowId, 'fallido', $details, ['error' => mb_substr($error->getMessage(), 0, 1000)]);
        } finally {
            if ($connection !== null) {
                $this->sandbox->close($connection);
            }
        }
    }

    public function test(string $rowId, ?string $privateKey): void
    {
        $row = DB::connection(self::PLATFORM)->table('platform_backups')->where('id', $rowId)->first();
        $details = (array) json_decode((string) $row->details, true);
        $source = DB::connection(self::PLATFORM)->table('platform_backups')->where('id', (string) $details['source_id'])->first();
        $sourceDetails = (array) json_decode((string) ($source->details ?? '{}'), true);
        $expected = (array) ($sourceDetails['counts'] ?? []);
        $expectedRls = isset($sourceDetails['rls']) ? (array) $sourceDetails['rls'] : null;
        $started = microtime(true);
        $connection = null;

        try {
            $connection = $this->sandbox->open((string) $details['source_id'], $privateKey);
            $this->record($rowId, $details, $this->verifier->verify($connection, $expected, $expectedRls), $started, true);
        } catch (Throwable $error) {
            $this->finish($rowId, 'fallido', [...$details, 'result' => ['ok' => false, 'duration_s' => round(microtime(true) - $started, 1), 'differences' => [], 'decrypted' => false]], ['error' => mb_substr($error->getMessage(), 0, 1000)]);
        } finally {
            if ($connection !== null) {
                $this->sandbox->close($connection);
            }
        }
    }

    public function testDump(string $sourceId, string $dumpPath, array $expected, ?array $expectedRls = null): string
    {
        $started = microtime(true);
        $details = ['source_id' => $sourceId, 'automatic' => true];
        $rowId = (string) DB::connection(self::PLATFORM)->table('platform_backups')->insertGetId([
            'kind' => 'prueba', 'status' => 'procesando', 'started_at' => now(), 'remote_status' => 'sin_destino',
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
        ]);
        $connection = null;

        try {
            $connection = $this->sandbox->openFromDump($dumpPath);
            $this->record($rowId, $details, $this->verifier->verify($connection, $expected, $expectedRls), $started, false);
        } catch (Throwable $error) {
            $this->finish($rowId, 'fallido', [...$details, 'result' => ['ok' => false, 'duration_s' => round(microtime(true) - $started, 1), 'differences' => [], 'decrypted' => false]], ['error' => mb_substr($error->getMessage(), 0, 1000)]);
        } finally {
            if ($connection !== null) {
                $this->sandbox->close($connection);
            }
        }

        return $rowId;
    }

    private function record(string $rowId, array $details, array $verification, float $started, bool $decrypted): void
    {
        $result = [...$verification, 'duration_s' => round(microtime(true) - $started, 1), 'decrypted' => $decrypted];
        $count = count($verification['differences']);

        $this->finish($rowId, $verification['ok'] ? 'ok' : 'fallido', [...$details, 'result' => $result], [
            'error' => $verification['ok'] ? null : ($count === 1 ? 'Una diferencia' : "{$count} diferencias").' entre la copia y lo restaurado.',
        ]);
    }

    private function finish(string $rowId, string $status, array $details, array $extra): void
    {
        DB::connection(self::PLATFORM)->table('platform_backups')->where('id', $rowId)->update([
            'status' => $status,
            'finished_at' => now(),
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
            ...$extra,
        ]);
    }
}
