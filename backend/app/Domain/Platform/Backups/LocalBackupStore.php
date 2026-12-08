<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;

final class LocalBackupStore extends FlysystemBackupStore
{
    public function __construct(private readonly string $root) {}

    public function root(): string
    {
        return $this->root;
    }

    public function path(string $name): string
    {
        return rtrim($this->root, '/').'/'.$name;
    }

    protected function connect(): FilesystemOperator
    {
        return new Filesystem(new LocalFilesystemAdapter($this->root));
    }
}
