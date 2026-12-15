<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Acme;

use App\Domain\Platform\Support\PlatformSettings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use OpenSSLAsymmetricKey;

final class AcmeSettings
{
    public const KEY = 'certificates';

    public const PROBE_KEY = 'certificates_probe';

    public const DIRECTORIES = ['letsencrypt', 'letsencrypt_staging', 'otro'];

    public const WILDCARD_MODES = ['dns_api', 'manual'];

    public const ALERT_DAYS = [3, 60];

    public const DEFAULTS = ['directory' => 'letsencrypt', 'directory_url' => '', 'email' => '', 'alert_days' => 14, 'wildcard_mode' => 'manual', 'wildcard_provider' => '', 'wildcard_owner' => ''];

    private ?OpenSSLAsymmetricKey $key = null;

    private ?array $stored = null;

    private ?array $probed = null;

    public function raw(): array
    {
        return $this->stored ??= PlatformSettings::read(self::KEY);
    }

    public function values(): array
    {
        $raw = $this->raw();
        $values = [];

        foreach (self::DEFAULTS as $field => $default) {
            $values[$field] = $raw[$field] ?? $default;
        }

        $values['directory'] = in_array($values['directory'], self::DIRECTORIES, true) ? $values['directory'] : self::DEFAULTS['directory'];
        $values['wildcard_mode'] = in_array($values['wildcard_mode'], self::WILDCARD_MODES, true) ? $values['wildcard_mode'] : self::DEFAULTS['wildcard_mode'];
        $values['alert_days'] = max(self::ALERT_DAYS[0], min(self::ALERT_DAYS[1], (int) $values['alert_days']));

        return $values;
    }

    public function directoryUrl(): string
    {
        $values = $this->values();

        return $values['directory'] === 'otro' ? (string) $values['directory_url'] : (string) config('certificates.directories.'.$values['directory']);
    }

    public function email(): string
    {
        return trim((string) $this->values()['email']);
    }

    public function alertDays(): int
    {
        return (int) $this->values()['alert_days'];
    }

    public function version(): int
    {
        return (int) (DB::connection('pgsql_platform')->table('platform_settings')->where('key', self::KEY)->value('lock_version') ?? 0);
    }

    public function save(array $changes, ?string $actorId): void
    {
        PlatformSettings::write(self::KEY, [...$this->raw(), ...$changes], $actorId);
        $this->stored = null;
    }

    public function recordTest(bool $ok, string $message, ?string $actorId): void
    {
        $this->save(['tested_at' => now()->toIso8601String(), 'test_ok' => $ok, 'test_message' => $message], $actorId);
    }

    public function account(): ?string
    {
        $raw = $this->raw();

        return ($raw['account_directory'] ?? null) === $this->directoryUrl() && is_string($raw['account_url'] ?? null) && $raw['account_url'] !== '' ? $raw['account_url'] : null;
    }

    public function rememberAccount(string $url): void
    {
        $this->save(['account_url' => $url, 'account_directory' => $this->directoryUrl()], null);
    }

    public function privateKey(): OpenSSLAsymmetricKey
    {
        if ($this->key !== null) {
            return $this->key;
        }

        $stored = (string) ($this->raw()['account_key'] ?? '');

        if ($stored !== '') {
            try {
                $key = openssl_pkey_get_private(Crypt::decryptString($stored));
                if ($key !== false) {
                    return $this->key = $key;
                }
            } catch (DecryptException) {
            }
        }

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);

        if ($key === false || ! openssl_pkey_export($key, $pem)) {
            throw new AcmeException('No pudimos crear la llave de la cuenta del emisor en este servidor.');
        }

        $this->save(['account_key' => Crypt::encryptString($pem), 'account_url' => null, 'account_directory' => null], null);

        return $this->key = $key;
    }

    public function jwk(): array
    {
        $details = openssl_pkey_get_details($this->privateKey());

        return ['e' => Acme::b64((string) $details['rsa']['e']), 'kty' => 'RSA', 'n' => Acme::b64((string) $details['rsa']['n'])];
    }

    public function thumbprint(): string
    {
        $jwk = $this->jwk();

        return Acme::b64(hash('sha256', json_encode(['e' => $jwk['e'], 'kty' => 'RSA', 'n' => $jwk['n']], JSON_UNESCAPED_SLASHES), true));
    }

    public function sign(string $data): string
    {
        if (! openssl_sign($data, $signature, $this->privateKey(), OPENSSL_ALGO_SHA256)) {
            throw new AcmeException('No pudimos firmar la solicitud al emisor.');
        }

        return $signature;
    }

    public function probe(): array
    {
        return $this->probed ??= PlatformSettings::read(self::PROBE_KEY);
    }

    public function storeProbe(array $result): void
    {
        PlatformSettings::write(self::PROBE_KEY, $result, null);
        $this->probed = null;
    }
}
