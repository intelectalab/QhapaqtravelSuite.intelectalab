<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use Aws\S3\S3Client;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;

final class S3BackupStore extends FlysystemBackupStore
{
    public function __construct(private readonly array $options) {}

    protected function connect(): FilesystemOperator
    {
        $endpoint = (string) ($this->options['endpoint'] ?? '');
        $client = new S3Client(array_filter([
            'version' => 'latest',
            'region' => (string) ($this->options['region'] ?? '') ?: 'us-east-1',
            'endpoint' => $endpoint === '' ? null : $endpoint,
            'use_path_style_endpoint' => $endpoint !== '',
            'credentials' => ['key' => (string) $this->options['access_key'], 'secret' => (string) $this->options['secret_key']],
            'http' => ['connect_timeout' => 15],
        ], fn ($value): bool => $value !== null));

        return new Filesystem(new AwsS3V3Adapter($client, (string) $this->options['bucket'], trim((string) ($this->options['prefix'] ?? ''), '/')));
    }
}
