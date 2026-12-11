<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

final class GoogleSignupSettings
{
    public const KEY = 'google_signup';

    public const CALLBACK_PATH = '/software/alta-con-google';

    public const CLIENT_ID_PATTERN = '/^[0-9]{6,20}-[a-z0-9]{8,64}\.apps\.googleusercontent\.com$/';

    public function raw(): array
    {
        return PlatformSettings::read(self::KEY);
    }

    public function enabled(): bool
    {
        return ($this->raw()['enabled'] ?? false) === true;
    }

    public function clientId(): string
    {
        return (string) ($this->raw()['client_id'] ?? '');
    }

    public function secret(): string
    {
        $encrypted = (string) ($this->raw()['client_secret'] ?? '');

        if ($encrypted === '') {
            return '';
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return '';
        }
    }

    public function complete(): bool
    {
        return $this->clientId() !== '' && $this->secret() !== '';
    }

    public function ready(): bool
    {
        return $this->enabled() && $this->complete();
    }

    public function redirectUri(): string
    {
        return rtrim((string) config('app.frontend_url'), '/').self::CALLBACK_PATH;
    }

    public function summary(): array
    {
        $raw = $this->raw();
        $secret = $this->secret();

        return [
            'enabled' => $this->enabled(),
            'client_id' => $this->clientId(),
            'secret_set' => $secret !== '',
            'secret_hint' => $secret === '' ? null : '••••'.mb_substr($secret, -4),
            'status' => $this->ready() ? 'activa' : ($this->enabled() ? 'incompleta' : 'apagada'),
            'redirect_uri' => $this->redirectUri(),
            'javascript_origin' => rtrim((string) config('app.frontend_url'), '/'),
            'last_signup_at' => $raw['last_signup_at'] ?? null,
            'updated_at' => $raw['updated_at'] ?? null,
        ];
    }

    public function store(bool $enabled, string $clientId, ?string $secret, string $actorId): void
    {
        $current = $this->raw();

        PlatformSettings::write(self::KEY, [
            ...$current,
            'enabled' => $enabled,
            'client_id' => $clientId,
            'client_secret' => $secret === null ? ($current['client_secret'] ?? '') : Crypt::encryptString($secret),
            'updated_at' => now()->utc()->toIso8601String(),
        ], $actorId);
    }

    public function recordUse(): void
    {
        PlatformSettings::write(self::KEY, [...$this->raw(), 'last_signup_at' => now()->utc()->toIso8601String()], null);
    }
}
