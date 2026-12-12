<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Backups\BackupStoreException;
use App\Domain\Platform\Backups\BackupStoreFactory;
use App\Domain\Platform\Backups\PgBackRestConfig;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\BackupSettings;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;

final class ManageBackupDestination
{
    public const ENTITY = 'Respaldos de la plataforma';

    private const RETENTION_LABELS = [
        'daily_local' => 'Copias diarias en el servidor',
        'daily_remote' => 'Copias diarias en el destino externo',
        'pitr_full_local' => 'Copias completas continuas en el servidor',
        'pitr_full_remote' => 'Copias completas continuas en el destino externo',
    ];

    public function __construct(
        private readonly BackupSettings $settings,
        private readonly BackupStoreFactory $stores,
        private readonly PlatformSession $session,
        private readonly PgBackRestConfig $pgbackrest,
    ) {}

    public function overview(): array
    {
        return [...$this->settings->summary(), 'pitr_remote' => $this->pgbackrest->repo2Supported($this->settings->destination()), 'fake_allowed' => BackupStoreFactory::fakeAllowed()];
    }

    public function save(array $data, PlatformUser $actor): array
    {
        $type = (string) $data['type'];

        if ($type === 'fake' && ! BackupStoreFactory::fakeAllowed()) {
            throw ApiException::unprocessable('BACKUP_DESTINATION_INVALID', 'El destino de prueba no se puede usar en producción.');
        }

        $before = $this->describe($this->settings->destination());
        $options = $this->normalize($type, $data);
        $current = $this->settings->type() === $type ? $this->settings->destination() : [];
        $effective = [...$options];

        foreach (BackupSettings::SECRETS[$type] ?? [] as $secret) {
            $effective[$secret] = $options[$secret] ?? ($current[$secret] ?? '');
        }

        $this->ensureComplete($type, $effective);
        $after = $this->describe(['type' => $type, ...$effective]);
        $secretsChanged = collect(BackupSettings::SECRETS[$type] ?? [])->contains(fn (string $secret): bool => ($options[$secret] ?? null) !== null && $options[$secret] !== ($current[$secret] ?? ''));

        if ($before === $after && ! $secretsChanged) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($type, $options, $before, $after, $secretsChanged, $actor): void {
            $this->settings->storeDestination($type, $options, (string) $actor->getKey());
            $this->session->log(self::ENTITY, 'Destino externo', 'destino_respaldo_cambiado', $before, $after.($secretsChanged ? ' · claves cambiadas' : ''), $actor);
        });

        $this->syncConfig();

        return $this->overview();
    }

    public function test(PlatformUser $actor): array
    {
        if ($this->settings->type() === 'none') {
            throw ApiException::unprocessable('BACKUP_DESTINATION_MISSING', 'Configura un destino externo antes de probar la conexión.');
        }

        try {
            $store = $this->stores->remote();
            $store?->probe();
            $ok = true;
            $message = ProductName::text('{producto} escribió y borró un archivo de prueba en el destino.');
        } catch (BackupStoreException|RuntimeException $error) {
            $ok = false;
            $message = $error->getMessage();
        }

        DB::connection('pgsql_platform')->transaction(function () use ($ok, $message, $actor): void {
            $this->settings->recordTest($ok, $message, (string) $actor->getKey());
            $this->session->log(self::ENTITY, 'Prueba de conexión del destino', 'probar', null, $ok ? 'correcta' : 'fallida · '.$message, $actor);
        });

        return [...$this->overview(), 'test' => ['ok' => $ok, 'message' => $message]];
    }

    public function generateKeys(PlatformUser $actor, bool $confirmReplace): array
    {
        $previous = $this->settings->publicKey();

        if ($previous !== null && ! $confirmReplace) {
            throw ApiException::unprocessable('BACKUP_KEYS_EXIST', 'Ya hay claves de cifrado. Las copias anteriores solo se abren con la clave privada anterior: confirma que quieres reemplazarlas.');
        }

        $result = Process::timeout(20)->run(['age-keygen']);

        if (! $result->successful() || preg_match('/^(AGE-SECRET-KEY-1[0-9A-Z]+)$/m', $result->output(), $private) !== 1
            || preg_match('/public key: (age1[0-9a-z]+)/', $result->output().$result->errorOutput(), $public) !== 1) {
            throw ApiException::unprocessable('BACKUP_KEYS_FAILED', 'No pude generar las claves de cifrado en el servidor (falta la herramienta age).');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($public, $previous, $actor): void {
            $this->settings->storePublicKey($public[1], (string) $actor->getKey());
            $this->session->log(self::ENTITY, 'Claves de cifrado', 'claves_respaldo_generadas', $previous, $public[1], $actor);
        });

        return [...$this->overview(), 'private_key' => $private[1]];
    }

    public function saveRetention(array $retention, PlatformUser $actor): array
    {
        $before = $this->settings->retention();
        $after = array_replace($before, array_map('intval', array_intersect_key($retention, BackupSettings::RETENTION)));
        $changes = array_filter(self::RETENTION_LABELS, fn (string $label, string $key): bool => $before[$key] !== $after[$key], ARRAY_FILTER_USE_BOTH);

        if ($changes === []) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($after, $before, $changes, $actor): void {
            $this->settings->storeRetention($after, (string) $actor->getKey());
            foreach ($changes as $key => $label) {
                $this->session->log(self::ENTITY, $label, 'actualizar', (string) $before[$key], (string) $after[$key], $actor);
            }
        });

        $this->syncConfig();

        return $this->overview();
    }

    private function normalize(string $type, array $data): array
    {
        $options = [];

        foreach (BackupSettings::FIELDS[$type] ?? [] as $field) {
            $value = $data[$field] ?? null;
            $options[$field] = is_string($value) ? trim($value) : $value;
        }

        if ($type === 'sftp') {
            $options['port'] = (int) ($options['port'] ?: 22);
            $options['path'] = (string) ($options['path'] ?: '/');
        }

        foreach (BackupSettings::SECRETS[$type] ?? [] as $secret) {
            $value = $data[$secret] ?? null;
            $clean = is_string($value) ? trim(str_replace("\r", '', $value)) : '';
            $options[$secret] = $clean === '' ? null : ($secret === 'private_key' ? $clean."\n" : $clean);
        }

        return $options;
    }

    private function ensureComplete(string $type, array $options): void
    {
        $missing = match ($type) {
            'sftp' => array_filter([
                'el servidor' => ($options['host'] ?? '') === '',
                'el usuario' => ($options['username'] ?? '') === '',
                'una clave SSH o una contraseña' => ($options['private_key'] ?? '') === '' && ($options['password'] ?? '') === '',
            ]),
            's3' => array_filter([
                'el bucket' => ($options['bucket'] ?? '') === '',
                'la clave de acceso' => ($options['access_key'] ?? '') === '',
                'la clave secreta' => ($options['secret_key'] ?? '') === '',
            ]),
            default => [],
        };

        if ($missing !== []) {
            throw ApiException::unprocessable('BACKUP_DESTINATION_INCOMPLETE', 'Falta '.implode(', ', array_keys($missing)).'.');
        }
    }

    private function describe(array $destination): string
    {
        return match ((string) ($destination['type'] ?? 'none')) {
            'sftp' => sprintf('SFTP %s@%s:%d%s', $destination['username'] ?? '', $destination['host'] ?? '', (int) ($destination['port'] ?? 22), $destination['path'] ?? '/'),
            's3' => sprintf('S3 %s/%s%s', ($destination['endpoint'] ?? '') ?: 'aws', $destination['bucket'] ?? '', ($destination['prefix'] ?? '') ? '/'.$destination['prefix'] : ''),
            'fake' => 'Destino de prueba',
            default => 'Sin destino externo',
        };
    }

    private function syncConfig(): void
    {
        if (array_key_exists('backups:sync-config', Artisan::all())) {
            Artisan::call('backups:sync-config');
        }
    }
}
