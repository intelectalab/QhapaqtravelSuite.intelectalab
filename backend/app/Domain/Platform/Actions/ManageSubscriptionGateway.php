<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Integrations\Payments\ConnectorCatalog;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\IntegrationSecrets;
use App\Domain\Platform\Support\SubscriptionGateway;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class ManageSubscriptionGateway
{
    public const ENTITY = 'Cobro de suscripciones';

    public function __construct(private readonly SubscriptionGateway $gateway, private readonly PlatformSession $session) {}

    public function update(array $data, PlatformUser $actor): array
    {
        $provider = (string) $data['provider'];
        $mode = (string) ($data['mode'] ?? 'sandbox');
        $enabled = (bool) ($data['enabled'] ?? false);
        $before = $this->gateway->summary();
        $fields = collect(ConnectorCatalog::fields($provider))->mapWithKeys(fn (array $field): array => [$field['key'] => $field['label']])->all();
        $current = $before['provider'] === $provider ? $this->gateway->secrets() : [];
        $incoming = array_filter((array) ($data['credentials'] ?? []), fn ($value) => is_string($value) && trim($value) !== '');
        $secrets = IntegrationSecrets::merge($current, $incoming, $fields);

        if ($enabled && ! (SubscriptionGateway::RECURRING[$provider] ?? false)) {
            throw ApiException::unprocessable('CFG-GATEWAY-RECURRING', SubscriptionGateway::HOW[$provider] ?? 'Esta pasarela no cobra tarjetas guardadas.', ['field' => 'provider']);
        }

        if (($error = ConnectorCatalog::modeError($provider, $mode, $secrets)) !== null) {
            throw ApiException::unprocessable('VT-GATEWAY-MODE', $error, ['field' => 'credentials']);
        }

        $missing = ConnectorCatalog::missing($provider, $secrets);

        if ($enabled && $missing !== []) {
            throw ApiException::unprocessable('VT-10', 'Para encender el cobro con '.ConnectorCatalog::label($provider).' completa: '.implode(', ', $missing).'. Se guardan cifradas y nunca se muestran.', ['field' => 'credentials']);
        }

        $changedKeys = $incoming !== [] || $before['provider'] !== $provider || $before['mode'] !== $mode;

        DB::connection('pgsql_platform')->transaction(function () use ($provider, $mode, $enabled, $secrets, $changedKeys, $before, $actor): void {
            $this->gateway->store([
                'provider' => $provider,
                'mode' => $mode,
                'enabled' => $enabled,
                'secrets' => IntegrationSecrets::seal($secrets),
                ...($changedKeys ? ['checked_at' => null, 'check_status' => null, 'check_message' => null] : []),
            ], (string) $actor->getKey());
            $this->session->log(self::ENTITY, 'pasarela', 'configurar', $this->label($before['label'], $before['mode'], $before['status']), $this->label(ConnectorCatalog::label($provider), $mode, $enabled ? 'encendido' : 'apagado').($changedKeys ? ' · credenciales actualizadas' : ''), $actor);
        });

        if ($missing === [] && ($changedKeys || ($enabled && ! $before['enabled']))) {
            $check = $this->test($actor);

            if ($enabled && $check['check_status'] !== 'ok') {
                $this->gateway->store(['enabled' => false], (string) $actor->getKey());
                $this->session->log(self::ENTITY, 'pasarela', 'apagar', 'encendido', 'La prueba de conexión falló', $actor);

                throw ApiException::unprocessable('CFG-GATEWAY-TEST', 'Guardamos las credenciales, pero la prueba de conexión falló y el cobro quedó apagado: '.$check['check_message'], ['field' => 'credentials']);
            }
        }

        return $this->gateway->summary();
    }

    public function test(PlatformUser $actor): array
    {
        $connector = $this->gateway->connector();

        if ($connector === null) {
            throw ApiException::unprocessable('VT-10', 'Elige la pasarela y registra todas sus credenciales antes de probar la conexión.', ['field' => 'credentials']);
        }

        $result = $connector->healthcheck();
        $label = ConnectorCatalog::label((string) $this->gateway->provider());
        $status = $result->ok ? 'ok' : 'error';
        $message = $result->ok ? "Conexión correcta con {$label}." : mb_substr((string) $result->message, 0, 200);
        $this->gateway->store(['checked_at' => now()->toIso8601String(), 'check_status' => $status, 'check_message' => $message], (string) $actor->getKey());
        $this->session->log(self::ENTITY, 'pasarela', 'probar_conexion', null, "{$status} · {$message}", $actor);

        return $this->gateway->summary();
    }

    private function label(?string $provider, string $mode, string $status): string
    {
        return ($provider ?? 'Sin pasarela').' · '.($mode === 'produccion' ? 'producción' : 'prueba').' · '.$status;
    }
}
