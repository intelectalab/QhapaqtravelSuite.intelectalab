<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

final class FakeBackupStore implements BackupStore
{
    public static array $files = [];

    public static ?string $failOn = null;

    public static function reset(): void
    {
        self::$files = [];
        self::$failOn = null;
    }

    public function put(string $localPath, string $remoteName): void
    {
        $this->failIf('put', 'subir la copia');
        self::$files[$remoteName] = ['name' => $remoteName, 'size' => (int) filesize($localPath), 'modified' => now()->toAtomString()];
    }

    public function delete(string $remoteName): void
    {
        $this->failIf('delete', 'borrar la copia');
        unset(self::$files[$remoteName]);
    }

    public function list(): array
    {
        $this->failIf('list', 'listar las copias');

        return array_values(self::$files);
    }

    public function probe(): void
    {
        $this->failIf('probe', 'escribir un archivo de prueba');
    }

    private function failIf(string $operation, string $action): void
    {
        if (self::$failOn === $operation || self::$failOn === 'all') {
            throw new BackupStoreException("No pude {$action} en el destino externo: el destino de prueba está configurado para fallar.");
        }
    }
}
