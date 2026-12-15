<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Integrations\Adapters\HotelbedsClient;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\TravelInventorySettings;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class UpdateTravelInventory
{
    public const ENTITY = 'Inventario de terceros';

    private const LABELS = ['provider' => 'Proveedor', 'environment' => 'Entorno', 'offer_minutes' => 'Vigencia de las ofertas (min)'];

    public function __construct(private readonly TravelInventorySettings $settings, private readonly HotelbedsClient $client, private readonly PlatformSession $session) {}

    public function overview(): array
    {
        return $this->settings->summary();
    }

    public function update(array $data, PlatformUser $actor): array
    {
        $current = ['provider' => $this->settings->provider(), 'environment' => $this->settings->environment(), 'offer_minutes' => (string) $this->settings->offerMinutes()];
        $values = [];

        foreach (array_keys(self::LABELS) as $field) {
            if (isset($data[$field]) && trim((string) $data[$field]) !== '' && (string) $data[$field] !== $current[$field]) {
                $values[$field] = $field === 'offer_minutes' ? (int) $data[$field] : trim((string) $data[$field]);
            }
        }

        $incoming = array_filter(['api_key' => trim((string) ($data['api_key'] ?? '')), 'secret' => trim((string) ($data['secret'] ?? ''))], fn (string $value): bool => $value !== '');
        $credentials = $this->settings->credentials();
        $changedKeys = array_keys(array_filter($incoming, fn (string $value, string $field): bool => $value !== (string) ($credentials[$field] ?? ''), ARRAY_FILTER_USE_BOTH));

        if ($values === [] && $changedKeys === []) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        $apiKey = $incoming['api_key'] ?? (string) ($credentials['api_key'] ?? '');
        $secret = $incoming['secret'] ?? (string) ($credentials['secret'] ?? '');

        if ($changedKeys !== [] && $apiKey !== '' && $secret !== '') {
            $check = $this->client->status($apiKey, $secret, (string) ($values['environment'] ?? $current['environment']));

            if (! $check->ok) {
                throw ApiException::unprocessable('CFG-INV-01', (string) $check->message);
            }
        }

        DB::connection('pgsql_platform')->transaction(function () use ($values, $incoming, $changedKeys, $current, $credentials, $actor): void {
            $this->settings->store($values, $changedKeys === [] ? null : $incoming, (string) $actor->getKey());

            foreach ($changedKeys as $field) {
                $had = trim((string) ($credentials[$field] ?? '')) !== '';
                $this->session->log(self::ENTITY, TravelInventorySettings::FIELDS[$field], $had ? 'rotar' : 'actualizar', $had ? 'configurada' : null, 'cambiada', $actor);
            }

            foreach ($values as $field => $value) {
                $this->session->log(self::ENTITY, self::LABELS[$field], 'actualizar', $current[$field], (string) $value, $actor);
            }
        });

        return $this->overview();
    }

    public function test(PlatformUser $actor): array
    {
        if (! $this->settings->ready()) {
            throw ApiException::unprocessable('CFG-INV-02', 'Guarda la clave y el secreto de Hotelbeds antes de probar.');
        }

        $result = $this->client->status();
        $message = $result->ok ? 'Hotelbeds respondió en el entorno de '.mb_strtolower(TravelInventorySettings::ENVIRONMENTS[$this->settings->environment()]).'.' : (string) $result->message;

        DB::connection('pgsql_platform')->transaction(function () use ($result, $message, $actor): void {
            $this->settings->recordTest($result->ok, $message, (string) $actor->getKey());
            $this->session->log(self::ENTITY, 'Prueba de conexión', 'probar', null, $result->ok ? 'correcta' : 'fallida · '.$message, $actor);
        });

        return [...$this->overview(), 'test' => ['ok' => $result->ok, 'message' => $message]];
    }
}
