<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use App\Domain\Integrations\Contracts\PaymentConnector;
use App\Domain\Integrations\Contracts\SavesCards;
use App\Domain\Integrations\Payments\ConnectorCatalog;
use App\Domain\Integrations\Payments\GatewayAccount;

final class SubscriptionGateway
{
    public const KEY = 'subscription_gateway';

    public const RECURRING = ['culqi' => true, 'mercadopago' => true, 'izipay' => true, 'niubiz' => false];

    public const HOW = [
        'culqi' => 'La tarjeta se guarda como cliente y tarjeta de Culqi; cada factura se cobra con esa tarjeta.',
        'mercadopago' => 'La tarjeta se guarda en el cliente de Mercado Pago; cada factura pide un token nuevo de la tarjeta guardada.',
        'izipay' => 'Izipay entrega un token de la tarjeta al registrarla; cada factura se cobra con ese token sin pedir datos.',
        'niubiz' => 'Necesita que Niubiz habilite la tokenización para pagos recurrentes en el comercio.',
    ];

    public function raw(): array
    {
        return PlatformSettings::read(self::KEY);
    }

    public function provider(): ?string
    {
        $provider = (string) ($this->raw()['provider'] ?? '');

        return ConnectorCatalog::has($provider) ? $provider : null;
    }

    public function secrets(): array
    {
        return IntegrationSecrets::open($this->raw()['secrets'] ?? null);
    }

    public function complete(): bool
    {
        $provider = $this->provider();

        return $provider !== null && ConnectorCatalog::missing($provider, $this->secrets()) === [];
    }

    public function active(): bool
    {
        return ($this->raw()['enabled'] ?? false) === true && $this->complete() && (self::RECURRING[$this->provider()] ?? false);
    }

    public function account(): ?GatewayAccount
    {
        $provider = $this->provider();

        return $provider === null || ! $this->complete() ? null : new GatewayAccount('plataforma', '', $provider, (string) ($this->raw()['mode'] ?? 'sandbox'), 'PEN', $this->secrets());
    }

    public function connector(): (PaymentConnector&SavesCards)|null
    {
        $account = $this->account();

        if ($account === null) {
            return null;
        }

        $class = ConnectorCatalog::CONNECTORS[$account->provider]['class'];

        return new $class($account);
    }

    public function summary(): array
    {
        $raw = $this->raw();
        $provider = $this->provider();
        $fields = $provider === null ? [] : collect(ConnectorCatalog::CONNECTORS[$provider]['fields'])->mapWithKeys(fn (array $field): array => [$field['key'] => $field['label']])->all();

        return [
            'provider' => $provider,
            'label' => $provider === null ? null : ConnectorCatalog::label($provider),
            'mode' => (string) ($raw['mode'] ?? 'sandbox'),
            'enabled' => ($raw['enabled'] ?? false) === true,
            'status' => $this->active() ? 'encendido' : (($raw['enabled'] ?? false) === true ? 'incompleto' : 'apagado'),
            'credentials' => IntegrationSecrets::mask($fields, $this->secrets()),
            'checked_at' => $raw['checked_at'] ?? null,
            'check_status' => $raw['check_status'] ?? null,
            'check_message' => $raw['check_message'] ?? null,
            'providers' => array_map(fn (string $code): array => [
                'value' => $code,
                'label' => ConnectorCatalog::label($code),
                'recurring' => self::RECURRING[$code] ?? false,
                'how' => self::HOW[$code] ?? null,
                'fields' => ConnectorCatalog::CONNECTORS[$code]['fields'],
            ], ConnectorCatalog::providers()),
        ];
    }

    public function store(array $values, ?string $actorId): void
    {
        PlatformSettings::write(self::KEY, [...$this->raw(), ...$values], $actorId);
    }
}
