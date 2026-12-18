<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

final class OutgoingMail
{
    public const KEY = 'outgoing_mail';

    public const ENCRYPTIONS = ['ssl', 'tls', 'none'];

    public const WEBHOOK_PROVIDERS = ['ses' => 'Secreto de acuses del correo'];

    public const PROVIDERS = [
        'propio' => ['label' => 'Servidor propio', 'host' => null, 'port' => null, 'encryption' => null, 'help' => 'Un buzón de tu hosting o cPanel. Sirve para pruebas y poco volumen.'],
        'elasticemail' => ['label' => 'Elastic Email', 'host' => 'smtp.elasticemail.com', 'port' => 2525, 'encryption' => 'tls', 'help' => 'En Elastic Email entra a Comenzar › Conéctese via SMTP API y crea una credencial: copia el usuario y la contraseña que muestra, porque la contraseña solo se ve una vez. El remitente debe ser de un dominio verificado en Comenzar › Verificar un dominio.'],
    ];

    public function provider(?array $raw = null): string
    {
        $raw ??= $this->raw();
        $stored = (string) ($raw['provider'] ?? '');

        if (array_key_exists($stored, self::PROVIDERS)) {
            return $stored;
        }

        foreach (self::PROVIDERS as $key => $preset) {
            if ($preset['host'] !== null && $preset['host'] === mb_strtolower(trim((string) ($raw['host'] ?? '')))) {
                return $key;
            }
        }

        return 'propio';
    }

    public function providers(): array
    {
        return collect(self::PROVIDERS)->map(fn (array $preset, string $value): array => ['value' => $value, ...$preset])->values()->all();
    }

    public function raw(): array
    {
        return PlatformSettings::read(self::KEY);
    }

    public function password(): string
    {
        return $this->decrypt((string) ($this->raw()['password'] ?? ''));
    }

    public function webhookSecret(string $provider): string
    {
        return $this->decrypt((string) ($this->raw()['webhook_secrets'][$provider] ?? ''));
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

    public function complete(array $values, string $password): bool
    {
        return trim((string) ($values['host'] ?? '')) !== ''
            && (int) ($values['port'] ?? 0) > 0
            && trim((string) ($values['username'] ?? '')) !== ''
            && trim((string) ($values['from_address'] ?? '')) !== ''
            && $password !== '';
    }

    public function active(): bool
    {
        $raw = $this->raw();

        return ($raw['enabled'] ?? false) === true && $this->complete($raw, $this->password());
    }

    public function connection(): ?array
    {
        if (! $this->active()) {
            return null;
        }

        return $this->connectionFrom($this->raw(), $this->password());
    }

    public function redirect(): ?array
    {
        if (app()->isProduction() || config('mail.mailers.platform.send_real') === true) {
            return null;
        }

        $to = trim((string) config('mail.mailers.platform.redirect_to'));

        return ['to' => filter_var($to, FILTER_VALIDATE_EMAIL) === false ? null : mb_strtolower($to)];
    }

    public function connectionFrom(array $values, string $password): array
    {
        return [
            'host' => trim((string) $values['host']),
            'port' => (int) $values['port'],
            'encryption' => in_array($values['encryption'] ?? null, self::ENCRYPTIONS, true) ? (string) $values['encryption'] : 'ssl',
            'username' => trim((string) $values['username']),
            'password' => $password,
            'from_address' => trim((string) $values['from_address']),
            'from_name' => trim((string) ($values['from_name'] ?? '')),
        ];
    }

    public function summary(): array
    {
        $raw = $this->raw();
        $enabled = ($raw['enabled'] ?? false) === true;

        return [
            'enabled' => $enabled,
            'provider' => $this->provider($raw),
            'providers' => $this->providers(),
            'host' => (string) ($raw['host'] ?? ''),
            'port' => isset($raw['port']) ? (int) $raw['port'] : null,
            'encryption' => in_array($raw['encryption'] ?? null, self::ENCRYPTIONS, true) ? (string) $raw['encryption'] : 'ssl',
            'username' => (string) ($raw['username'] ?? ''),
            'password_set' => $this->password() !== '',
            'from_address' => (string) ($raw['from_address'] ?? ''),
            'from_name' => (string) ($raw['from_name'] ?? ''),
            'verified_at' => $raw['verified_at'] ?? null,
            'last_test' => isset($raw['last_test']) ? (array) $raw['last_test'] : null,
            'status' => $this->active() ? 'activa' : ($enabled ? 'incompleta' : 'apagada'),
            'redirect' => $this->redirect(),
            'webhook_secrets' => collect(array_keys(self::WEBHOOK_PROVIDERS))->mapWithKeys(fn (string $provider): array => [$provider => $this->webhookSecret($provider) !== ''])->all(),
        ];
    }

    public function store(array $values, ?string $password, ?string $verifiedAt, string $actorId, array $webhookSecrets = []): void
    {
        $current = $this->raw();

        PlatformSettings::write(self::KEY, [
            ...$current,
            ...$values,
            'password' => $password === null ? ($current['password'] ?? '') : Crypt::encryptString($password),
            'verified_at' => $verifiedAt ?? ($current['verified_at'] ?? null),
            'webhook_secrets' => [...(array) ($current['webhook_secrets'] ?? []), ...array_map(fn (string $secret): string => Crypt::encryptString($secret), $webhookSecrets)],
        ], $actorId);
    }

    public function recordTest(string $to, bool $ok, string $actorId): void
    {
        PlatformSettings::write(self::KEY, [...$this->raw(), 'last_test' => ['to' => $to, 'ok' => $ok, 'at' => now()->toIso8601String()]], $actorId);
    }
}
