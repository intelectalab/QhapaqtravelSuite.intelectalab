<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters\Ota;

use App\Domain\Integrations\Data\AdapterResult;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

final class OtaHttp
{
    public const TIMEOUT = 20;

    public static function call(string $label, Closure $send, Closure $success): AdapterResult
    {
        try {
            $response = $send();
        } catch (ConnectionException) {
            return AdapterResult::transient("{$label} no respondió a tiempo. Se reintentará en la próxima sincronización.");
        }

        return $response->successful() ? $success($response) : self::failure($label, $response);
    }

    public static function failure(string $label, Response $response): AdapterResult
    {
        return match (true) {
            in_array($response->status(), [401, 403], true) => AdapterResult::permanent("{$label} rechazó las credenciales de la conexión."),
            $response->status() === 429 => AdapterResult::transient("{$label} pidió bajar el ritmo de envíos. Se reintentará en unos minutos."),
            $response->serverError() => AdapterResult::transient("{$label} tuvo un error temporal ({$response->status()}). Se reintentará en la próxima sincronización."),
            default => AdapterResult::permanent("{$label} rechazó el envío ({$response->status()}): ".mb_substr(self::message($response), 0, 200)),
        };
    }

    private static function message(Response $response): string
    {
        $body = $response->json();

        if (is_array($body)) {
            return (string) ($body['errorMessage'] ?? $body['message'] ?? $body['error'] ?? json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        return trim($response->body()) ?: 'sin detalle';
    }
}
