<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Platform\Support\TravelInventorySettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class HotelbedsClient
{
    public const HOSTS = ['pruebas' => 'https://api.test.hotelbeds.com', 'produccion' => 'https://api.hotelbeds.com'];

    public const BOOKING_API = '/hotel-api/1.0';

    public const MISSING = 'Faltan la clave y el secreto de Hotelbeds en la consola.';

    public function __construct(private readonly TravelInventorySettings $settings) {}

    public function ready(): bool
    {
        return $this->settings->ready();
    }

    public static function signature(string $apiKey, string $secret, int $timestamp): string
    {
        return hash('sha256', $apiKey.$secret.$timestamp);
    }

    public function url(string $path, ?string $environment = null): string
    {
        return self::HOSTS[$environment ?? $this->settings->environment()].self::BOOKING_API.'/'.ltrim($path, '/');
    }

    public function get(string $path, array $query = []): Response|AdapterResult
    {
        return $this->settings->ready() ? $this->send(fn (): Response => $this->client()->get($this->url($path), $query)) : AdapterResult::permanent(self::MISSING);
    }

    public function post(string $path, array $body): Response|AdapterResult
    {
        return $this->settings->ready() ? $this->send(fn (): Response => $this->client()->post($this->url($path), $body)) : AdapterResult::permanent(self::MISSING);
    }

    public function delete(string $path, array $query = []): Response|AdapterResult
    {
        return $this->settings->ready() ? $this->send(fn (): Response => $this->client()->delete($this->url($path).($query === [] ? '' : '?'.http_build_query($query)))) : AdapterResult::permanent(self::MISSING);
    }

    public function status(?string $apiKey = null, ?string $secret = null, ?string $environment = null): AdapterResult
    {
        $apiKey ??= $this->settings->apiKey();
        $secret ??= $this->settings->secret();

        if ($apiKey === '' || $secret === '') {
            return AdapterResult::permanent('Faltan la clave y el secreto de Hotelbeds.');
        }

        $response = $this->send(fn (): Response => $this->client($apiKey, $secret, 20)->get($this->url('status', $environment)));

        if ($response instanceof AdapterResult) {
            return $response;
        }

        return $response->successful() && mb_strtoupper((string) $response->json('status')) === 'OK'
            ? AdapterResult::success('ok', null, ['environment' => $environment ?? $this->settings->environment()])
            : self::failure($response);
    }

    public static function failure(Response $response): AdapterResult
    {
        $detail = trim((string) ($response->json('error.message') ?? $response->json('message') ?? ''));

        return match (true) {
            in_array($response->status(), [401, 403], true) => AdapterResult::permanent('Hotelbeds rechazó la clave o el secreto: revísalos en la consola.'),
            $response->status() === 429 => AdapterResult::transient('Hotelbeds pidió esperar antes de seguir consultando.'),
            $response->serverError() => AdapterResult::transient("Hotelbeds respondió con un error temporal ({$response->status()})."),
            default => AdapterResult::permanent($detail !== '' ? 'Hotelbeds respondió: '.mb_substr($detail, 0, 300) : "Hotelbeds rechazó el pedido ({$response->status()})."),
        };
    }

    private function client(?string $apiKey = null, ?string $secret = null, int $timeout = 30): PendingRequest
    {
        $apiKey ??= $this->settings->apiKey();
        $secret ??= $this->settings->secret();

        return Http::timeout($timeout)->acceptJson()->asJson()->withHeaders([
            'Api-key' => $apiKey,
            'X-Signature' => self::signature($apiKey, $secret, time()),
            'Accept-Encoding' => 'gzip',
        ]);
    }

    private function send(callable $request): Response|AdapterResult
    {
        try {
            return $request();
        } catch (ConnectionException) {
            return AdapterResult::transient('No pudimos comunicarnos con Hotelbeds. Inténtalo de nuevo en unos minutos.');
        }
    }
}
