<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

final class BackupSettings
{
    public const KEY = 'backups';

    public const TYPES = ['none', 'sftp', 's3'];

    public const RETENTION = ['daily_local' => 14, 'daily_remote' => 30, 'pitr_full_local' => 2, 'pitr_full_remote' => 4];

    public const SECRETS = ['sftp' => ['private_key', 'password'], 's3' => ['secret_key'], 'fake' => []];

    public const FIELDS = [
        'sftp' => ['host', 'port', 'username', 'path'],
        's3' => ['endpoint', 'bucket', 'region', 'access_key', 'prefix'],
        'fake' => ['label'],
    ];

    public function raw(): array
    {
        return PlatformSettings::read(self::KEY);
    }

    public function type(): string
    {
        return (string) ($this->raw()['destination']['type'] ?? 'none');
    }

    public function destination(): array
    {
        $stored = (array) ($this->raw()['destination'] ?? []);
        $type = (string) ($stored['type'] ?? 'none');
        $options = (array) ($stored['options'] ?? []);
        $values = ['type' => $type];

        foreach (self::FIELDS[$type] ?? [] as $field) {
            $values[$field] = $options[$field] ?? null;
        }

        foreach (self::SECRETS[$type] ?? [] as $secret) {
            $values[$secret] = $this->decrypt((string) ($options[$secret] ?? ''));
        }

        return $values;
    }

    public function summary(): array
    {
        $raw = $this->raw();
        $destination = $this->destination();
        $type = $destination['type'];
        $public = [];

        foreach (self::FIELDS[$type] ?? [] as $field) {
            $public[$field] = $destination[$field];
        }

        foreach (self::SECRETS[$type] ?? [] as $secret) {
            $value = (string) $destination[$secret];
            $public[$secret.'_set'] = $value !== '';
            $public[$secret.'_hint'] = $value === '' || $secret === 'private_key' ? null : '••••'.mb_substr($value, -4);
        }

        $keys = (array) ($raw['keys'] ?? []);

        return [
            'type' => $type,
            'configured' => $type !== 'none',
            'options' => $public,
            'verified_at' => $raw['destination']['verified_at'] ?? null,
            'last_test' => $raw['destination']['last_test'] ?? null,
            'retention' => $this->retention(),
            'keys' => [
                'configured' => ($keys['public_key'] ?? '') !== '',
                'public_key' => $keys['public_key'] ?? null,
                'generated_at' => $keys['generated_at'] ?? null,
            ],
        ];
    }

    public function storeDestination(string $type, array $options, string $actorId): void
    {
        $current = (array) ($this->raw()['destination'] ?? []);
        $previous = (string) ($current['type'] ?? 'none') === $type ? (array) ($current['options'] ?? []) : [];
        $stored = [];

        foreach (self::FIELDS[$type] ?? [] as $field) {
            $stored[$field] = $options[$field] ?? null;
        }

        foreach (self::SECRETS[$type] ?? [] as $secret) {
            $value = $options[$secret] ?? null;
            $stored[$secret] = $value === null ? ($previous[$secret] ?? '') : ($value === '' ? '' : Crypt::encryptString((string) $value));
        }

        $this->patch(['destination' => ['type' => $type, 'options' => $stored, 'verified_at' => null, 'last_test' => null]], $actorId);
    }

    public function recordTest(bool $ok, string $message, string $actorId): void
    {
        $destination = (array) ($this->raw()['destination'] ?? []);
        $now = now()->toIso8601String();
        $destination['last_test'] = ['ok' => $ok, 'message' => $message, 'at' => $now];
        $destination['verified_at'] = $ok ? $now : null;

        $this->patch(['destination' => $destination], $actorId);
    }

    public function retention(): array
    {
        $stored = (array) ($this->raw()['retention'] ?? []);

        return array_map('intval', array_replace(self::RETENTION, array_intersect_key($stored, self::RETENTION)));
    }

    public function storeRetention(array $retention, string $actorId): void
    {
        $this->patch(['retention' => array_map('intval', array_replace($this->retention(), array_intersect_key($retention, self::RETENTION)))], $actorId);
    }

    public function publicKey(): ?string
    {
        $key = (string) ($this->raw()['keys']['public_key'] ?? '');

        return $key === '' ? null : $key;
    }

    public function storePublicKey(string $publicKey, string $actorId): void
    {
        $this->patch(['keys' => ['public_key' => $publicKey, 'generated_at' => now()->toIso8601String(), 'generated_by' => $actorId]], $actorId);
    }

    public function cipherPass(): string
    {
        $current = $this->decrypt((string) ($this->raw()['cipher_pass'] ?? ''));

        if ($current !== '') {
            return $current;
        }

        $generated = Str::random(64);
        $this->patch(['cipher_pass' => Crypt::encryptString($generated)], null);

        return $generated;
    }

    public function alerts(): array
    {
        return (array) ($this->raw()['alerts'] ?? []);
    }

    public function storeAlerts(array $alerts): void
    {
        $this->patch(['alerts' => $alerts], null);
    }

    private function patch(array $changes, ?string $actorId): void
    {
        PlatformSettings::write(self::KEY, array_replace($this->raw(), $changes), $actorId);
    }

    private function decrypt(string $encrypted): string
    {
        if ($encrypted === '') {
            return '';
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return '';
        }
    }
}
