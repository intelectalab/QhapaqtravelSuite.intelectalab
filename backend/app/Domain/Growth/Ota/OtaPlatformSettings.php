<?php

declare(strict_types=1);

namespace App\Domain\Growth\Ota;

use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\IntegrationSecrets;
use App\Domain\Platform\Support\PlatformSettings;

final class OtaPlatformSettings
{
    public const KEY = 'ota_channels';

    public const MODES = ['sandbox' => 'Pruebas (sandbox)', 'produccion' => 'Producción'];

    public const SECRETS = [
        'getyourguide' => [
            'inbound_user' => 'Usuario que usa GetYourGuide para llamarnos',
            'inbound_password' => 'Contraseña que usa GetYourGuide para llamarnos',
            'outbound_user' => 'Usuario de la API de GetYourGuide',
            'outbound_password' => 'Contraseña de la API de GetYourGuide',
        ],
    ];

    private ?array $values = null;

    public function raw(): array
    {
        return $this->values ??= PlatformSettings::read(self::KEY);
    }

    public function enabled(string $ota): bool
    {
        return (bool) ($this->raw()[$ota]['enabled'] ?? false);
    }

    public function mode(string $ota): string
    {
        $mode = (string) ($this->raw()[$ota]['mode'] ?? 'sandbox');

        return isset(self::MODES[$mode]) ? $mode : 'sandbox';
    }

    public function secrets(string $ota): array
    {
        return IntegrationSecrets::open($this->raw()[$ota]['secrets'] ?? null);
    }

    public function secret(string $ota, string $field): string
    {
        return trim((string) ($this->secrets($ota)[$field] ?? ''));
    }

    public function missing(string $ota): array
    {
        return IntegrationSecrets::missing(self::SECRETS[$ota] ?? [], $this->secrets($ota));
    }

    public function ready(string $ota): bool
    {
        if (! OtaCatalog::real($ota)) {
            return true;
        }

        if (! IntegrationReadiness::enforced()) {
            return true;
        }

        return IntegrationReadiness::real('ota') && $this->enabled($ota) && $this->missing($ota) === [];
    }

    public function baseUrl(string $ota): ?string
    {
        $definition = OtaCatalog::protocol($ota);

        return $definition === null ? null : ($this->mode($ota) === 'produccion' ? $definition['production'] : $definition['sandbox']);
    }

    public function summary(string $inboundBase): array
    {
        return array_map(function (string $ota) use ($inboundBase): array {
            $definition = OtaCatalog::protocol($ota);
            $fields = self::SECRETS[$ota] ?? [];
            $complete = $this->missing($ota) === [];
            $state = ! $this->enabled($ota) ? 'sin_configurar' : ($complete ? 'activa' : 'incompleta');

            return [
                'ota' => $ota,
                'label' => $definition['label'],
                'protocol' => $definition['protocol'],
                'credentials' => $definition['credentials'],
                'enabled' => $this->enabled($ota),
                'mode' => $this->mode($ota),
                'state' => $state,
                'state_label' => ['sin_configurar' => 'Sin configurar', 'incompleta' => 'Faltan claves', 'activa' => 'Activa'][$state],
                'fields' => IntegrationSecrets::mask($fields, $this->secrets($ota)),
                'endpoint' => OtaCatalog::guide($ota, '{token}', $inboundBase)['endpoint'],
                'activation' => $definition['activation'],
                'last_test' => $this->raw()[$ota]['last_test'] ?? null,
            ];
        }, OtaCatalog::REAL);
    }

    public function store(string $ota, bool $enabled, string $mode, array $secrets, ?array $test, string $actorId): void
    {
        $current = $this->raw();
        $entry = (array) ($current[$ota] ?? []);
        $merged = IntegrationSecrets::merge($this->secrets($ota), $secrets, self::SECRETS[$ota] ?? []);

        PlatformSettings::write(self::KEY, [
            ...$current,
            $ota => [
                ...$entry,
                'enabled' => $enabled,
                'mode' => $mode,
                'secrets' => IntegrationSecrets::seal($merged),
                'last_test' => $test ?? ($entry['last_test'] ?? null),
                'updated_at' => now()->utc()->toIso8601String(),
            ],
        ], $actorId);

        $this->values = null;
    }
}
