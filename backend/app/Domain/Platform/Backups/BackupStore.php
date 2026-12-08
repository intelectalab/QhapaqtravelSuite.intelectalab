<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

interface BackupStore
{
    public function put(string $localPath, string $remoteName): void;

    public function delete(string $remoteName): void;

    public function list(): array;

    public function probe(): void;
}
