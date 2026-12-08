<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

final class PgBackRestConfig
{
    public const SFTP_KEY_FILE = 'repo2-sftp.key';

    public const CONF_DIR = '/etc/pgbackrest/conf.d';

    public function render(array $destination, array $retention, string $cipherPass, string $stanza = 'kipucontrol'): string
    {
        $lines = [
            '[global]',
            'repo1-path=/var/lib/pgbackrest',
            'repo1-retention-full='.(int) $retention['pitr_full_local'],
            'compress-type=zst',
            'start-fast=y',
            'process-max=2',
            'log-level-console=info',
            'log-level-file=off',
            'archive-timeout=120',
        ];

        $repo2 = $this->repo2($destination, $retention, $cipherPass);
        if ($repo2 !== []) {
            array_push($lines, ...$repo2);
        }

        array_push($lines, '', "[{$stanza}]", 'pg1-path=/var/lib/postgresql/data', 'pg1-socket-path=/var/run/postgresql', 'pg1-port=5432', 'pg1-user=kipucontrol_owner');

        return implode("\n", $lines)."\n";
    }

    public function files(array $destination, array $retention, string $cipherPass, string $stanza = 'kipucontrol'): array
    {
        $files = [$stanza.'.conf' => $this->render($destination, $retention, $cipherPass, $stanza)];

        if ($this->usesSftpKey($destination)) {
            $files[self::SFTP_KEY_FILE] = rtrim((string) $destination['private_key'])."\n";
        }

        return $files;
    }

    public function repo2Supported(array $destination): bool
    {
        return match ((string) ($destination['type'] ?? 'none')) {
            's3' => true,
            'sftp' => $this->usesSftpKey($destination),
            default => false,
        };
    }

    private function repo2(array $destination, array $retention, string $cipherPass): array
    {
        $type = (string) ($destination['type'] ?? 'none');
        $common = [
            'repo2-retention-full='.(int) $retention['pitr_full_remote'],
            'repo2-cipher-type=aes-256-cbc',
            'repo2-cipher-pass='.$cipherPass,
        ];

        if ($type === 's3') {
            $endpoint = (string) ($destination['endpoint'] ?? '');
            $host = $endpoint === '' ? 's3.'.((string) ($destination['region'] ?? '') ?: 'us-east-1').'.amazonaws.com' : (string) parse_url($endpoint, PHP_URL_HOST);
            $port = $endpoint === '' ? null : parse_url($endpoint, PHP_URL_PORT);
            $prefix = trim((string) ($destination['prefix'] ?? ''), '/');

            return [
                'repo2-type=s3',
                'repo2-path=/'.ltrim(($prefix === '' ? '' : $prefix.'/').'pgbackrest', '/'),
                'repo2-s3-endpoint='.$host,
                ...($port === null ? [] : ['repo2-storage-port='.$port]),
                ...(str_starts_with($endpoint, 'http://') ? ['repo2-storage-verify-tls=n'] : []),
                'repo2-s3-bucket='.$destination['bucket'],
                'repo2-s3-region='.(((string) ($destination['region'] ?? '')) ?: 'us-east-1'),
                'repo2-s3-key='.$destination['access_key'],
                'repo2-s3-key-secret='.$destination['secret_key'],
                'repo2-s3-uri-style='.($endpoint === '' ? 'host' : 'path'),
                ...$common,
            ];
        }

        if ($type === 'sftp' && $this->usesSftpKey($destination)) {
            $password = (string) ($destination['password'] ?? '');

            return [
                'repo2-type=sftp',
                'repo2-path='.rtrim((string) ($destination['path'] ?? '/'), '/').'/pgbackrest',
                'repo2-sftp-host='.$destination['host'],
                'repo2-sftp-host-port='.(int) ($destination['port'] ?? 22),
                'repo2-sftp-host-user='.$destination['username'],
                'repo2-sftp-private-key-file='.self::CONF_DIR.'/'.self::SFTP_KEY_FILE,
                ...($password === '' ? [] : ['repo2-sftp-private-key-passphrase='.$password]),
                'repo2-sftp-host-key-check-type=accept-new',
                'repo2-sftp-known-host='.self::CONF_DIR.'/known_hosts',
                ...$common,
            ];
        }

        return [];
    }

    private function usesSftpKey(array $destination): bool
    {
        return ($destination['type'] ?? 'none') === 'sftp' && (string) ($destination['private_key'] ?? '') !== '';
    }
}
