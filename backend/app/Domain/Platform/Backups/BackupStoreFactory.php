<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\BackupSettings;
use RuntimeException;

final class BackupStoreFactory
{
    public function __construct(private readonly BackupSettings $settings) {}

    public function remote(): ?BackupStore
    {
        return $this->make($this->settings->destination());
    }

    public function make(array $destination): ?BackupStore
    {
        return match ((string) ($destination['type'] ?? 'none')) {
            'none' => null,
            'sftp' => new SftpBackupStore($destination),
            's3' => new S3BackupStore($destination),
            'fake' => self::fake(),
            default => throw new RuntimeException('Tipo de destino de respaldo desconocido.'),
        };
    }

    public function local(): LocalBackupStore
    {
        $root = (string) config('backups.local_path');

        if (! is_dir($root)) {
            mkdir($root, 0700, true);
        }

        return new LocalBackupStore($root);
    }

    public static function fakeAllowed(): bool
    {
        return ! IntegrationReadiness::enforced();
    }

    private static function fake(): FakeBackupStore
    {
        if (! self::fakeAllowed()) {
            throw new RuntimeException('El destino de prueba no se puede usar en producción. Configura un servidor SFTP o un almacenamiento S3 en la consola.');
        }

        return new FakeBackupStore;
    }
}
