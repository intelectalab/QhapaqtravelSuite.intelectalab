<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use App\Domain\Platform\Support\ProductName;
use Illuminate\Support\Str;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemOperator;
use Throwable;

abstract class FlysystemBackupStore implements BackupStore
{
    private ?FilesystemOperator $filesystem = null;

    abstract protected function connect(): FilesystemOperator;

    public function put(string $localPath, string $remoteName): void
    {
        $stream = fopen($localPath, 'rb');

        if ($stream === false) {
            throw new BackupStoreException("No pude leer la copia local {$localPath}.");
        }

        try {
            $this->filesystem()->writeStream($remoteName, $stream);
        } catch (Throwable $error) {
            throw BackupStoreException::from($error, 'subir la copia');
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function delete(string $remoteName): void
    {
        try {
            $this->filesystem()->delete($remoteName);
        } catch (Throwable $error) {
            throw BackupStoreException::from($error, 'borrar la copia');
        }
    }

    public function list(): array
    {
        try {
            return collect($this->filesystem()->listContents('', false)->toArray())
                ->filter(fn ($item): bool => $item instanceof FileAttributes)
                ->map(fn (FileAttributes $file): array => [
                    'name' => $file->path(),
                    'size' => (int) $file->fileSize(),
                    'modified' => date(DATE_ATOM, (int) $file->lastModified()),
                ])
                ->sortBy('name')
                ->values()
                ->all();
        } catch (Throwable $error) {
            throw BackupStoreException::from($error, 'listar las copias');
        }
    }

    public function probe(): void
    {
        $name = 'kipu-prueba-'.Str::uuid()->toString();

        try {
            $this->filesystem()->write($name, ProductName::text('{producto} comprobó que puede escribir aquí.'));
            $this->filesystem()->delete($name);
        } catch (Throwable $error) {
            throw BackupStoreException::from($error, 'escribir un archivo de prueba');
        }
    }

    protected function filesystem(): FilesystemOperator
    {
        return $this->filesystem ??= $this->connect();
    }
}
