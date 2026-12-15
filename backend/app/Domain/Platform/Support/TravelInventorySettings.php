<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

final class TravelInventorySettings
{
    public const KEY = 'travel_inventory';

    public const PROVIDERS = ['hotelbeds' => 'Hotelbeds (APItude)'];

    public const ENVIRONMENTS = ['pruebas' => 'Pruebas', 'produccion' => 'Producción'];

    public const FIELDS = ['api_key' => 'Clave de la API', 'secret' => 'Secreto'];

    public const DEFAULTS = ['provider' => 'hotelbeds', 'environment' => 'pruebas', 'offer_minutes' => 30];

    public const MAX_OFFER_MINUTES = 180;

    public function raw(): array
    {
        return PlatformSettings::read(self::KEY);
    }

    public function credentials(): array
    {
        return IntegrationSecrets::open(isset($this->raw()['credentials']) ? (string) $this->raw()['credentials'] : null);
    }

    public function apiKey(): string
    {
        return trim((string) ($this->credentials()['api_key'] ?? ''));
    }

    public function secret(): string
    {
        return trim((string) ($this->credentials()['secret'] ?? ''));
    }

    public function ready(): bool
    {
        return IntegrationSecrets::missing(self::FIELDS, $this->credentials()) === [];
    }

    public function provider(): string
    {
        $value = (string) ($this->raw()['provider'] ?? '');

        return isset(self::PROVIDERS[$value]) ? $value : self::DEFAULTS['provider'];
    }

    public function environment(): string
    {
        $value = (string) ($this->raw()['environment'] ?? '');

        return isset(self::ENVIRONMENTS[$value]) ? $value : self::DEFAULTS['environment'];
    }

    public function offerMinutes(): int
    {
        $value = (int) ($this->raw()['offer_minutes'] ?? 0);

        return $value >= 5 && $value <= self::MAX_OFFER_MINUTES ? $value : self::DEFAULTS['offer_minutes'];
    }

    public function summary(): array
    {
        $raw = $this->raw();
        $credentials = $this->credentials();
        $driver = (string) config('integrations.drivers.travel_inventory', 'fake');

        return [
            'provider' => $this->provider(),
            'provider_label' => self::PROVIDERS[$this->provider()],
            'environment' => $this->environment(),
            'environment_label' => self::ENVIRONMENTS[$this->environment()],
            'offer_minutes' => $this->offerMinutes(),
            'credentials' => IntegrationSecrets::mask(self::FIELDS, $credentials),
            'driver' => $driver,
            'driver_active' => $driver === $this->provider(),
            'checked_at' => $raw['checked_at'] ?? null,
            'check_status' => $raw['check_status'] ?? null,
            'check_message' => $raw['check_message'] ?? null,
            'status' => ! $this->ready() ? 'sin_clave' : (($raw['check_status'] ?? null) === 'error' ? 'con_error' : (($raw['check_status'] ?? null) === 'ok' ? 'lista' : 'sin_probar')),
            'providers' => collect(self::PROVIDERS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            'environments' => collect(self::ENVIRONMENTS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            'defaults' => self::DEFAULTS,
        ];
    }

    public function store(array $values, ?array $credentials, string $actorId): void
    {
        $next = [...$this->raw(), ...$values];

        if ($credentials !== null) {
            $next['credentials'] = IntegrationSecrets::seal(IntegrationSecrets::merge($this->credentials(), $credentials, self::FIELDS));
            unset($next['check_status'], $next['check_message'], $next['checked_at']);
        }

        if (isset($values['environment']) && $values['environment'] !== ($this->raw()['environment'] ?? null)) {
            unset($next['check_status'], $next['check_message'], $next['checked_at']);
        }

        PlatformSettings::write(self::KEY, $next, $actorId);
    }

    public function recordTest(bool $ok, string $message, string $actorId): void
    {
        PlatformSettings::write(self::KEY, [...$this->raw(), 'check_status' => $ok ? 'ok' : 'error', 'check_message' => $message, 'checked_at' => now()->toIso8601String()], $actorId);
    }
}
