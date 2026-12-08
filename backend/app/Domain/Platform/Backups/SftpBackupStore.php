<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\PhpseclibV3\SftpAdapter;
use League\Flysystem\PhpseclibV3\SftpConnectionProvider;

final class SftpBackupStore extends FlysystemBackupStore
{
    public function __construct(private readonly array $options) {}

    protected function connect(): FilesystemOperator
    {
        $key = (string) ($this->options['private_key'] ?? '');
        $password = (string) ($this->options['password'] ?? '');

        $provider = new SftpConnectionProvider(
            host: (string) $this->options['host'],
            username: (string) $this->options['username'],
            password: $key === '' && $password !== '' ? $password : null,
            privateKey: $key === '' ? null : $key,
            passphrase: $key !== '' && $password !== '' ? $password : null,
            port: (int) ($this->options['port'] ?? 22),
            timeout: 15,
            maxTries: 2,
        );

        return new Filesystem(new SftpAdapter($provider, rtrim((string) ($this->options['path'] ?? '') ?: '.', '/') ?: '/'));
    }
}
