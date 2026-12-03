<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Integrations\Data\AdapterResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class MetaGraph
{
    public const BASE = 'https://graph.facebook.com';

    public const TOKEN_EXPIRED = 190;

    public const OUTSIDE_WINDOW = 131047;

    public const NOT_ON_WHATSAPP = 131026;

    private const THROTTLED = [4, 17, 32, 613, 80007, 130429, 131048, 131056];

    private const TEMPORARY = [1, 2, 131000, 131016];

    public static function url(string $version, string $path): string
    {
        return self::BASE.'/'.trim($version, '/').'/'.ltrim($path, '/');
    }

    public static function client(?string $token = null): PendingRequest
    {
        $request = Http::timeout(15)->acceptJson()->asJson();

        return $token === null ? $request : $request->withToken($token);
    }

    public static function call(callable $request): Response|AdapterResult
    {
        try {
            return $request();
        } catch (ConnectionException) {
            return AdapterResult::transient('No pudimos comunicarnos con Meta. Lo volveremos a intentar.');
        }
    }

    public static function failure(Response $response): AdapterResult
    {
        $error = (array) $response->json('error', []);
        $code = (int) ($error['code'] ?? 0);
        $detail = trim((string) ($error['error_user_msg'] ?? $error['error_data']['details'] ?? $error['message'] ?? ''));

        return match (true) {
            $code === self::TOKEN_EXPIRED => AdapterResult::permanent('Meta rechazó el token: venció o fue revocado. Vuelve a conectar WhatsApp.'),
            $code === self::OUTSIDE_WINDOW => AdapterResult::permanent('Pasaron más de 24 horas desde el último mensaje del cliente: en WhatsApp solo puedes enviar una plantilla aprobada.'),
            $code === self::NOT_ON_WHATSAPP => AdapterResult::permanent('Ese número no puede recibir mensajes de WhatsApp.'),
            in_array($code, self::THROTTLED, true), $response->status() === 429 => AdapterResult::transient('Meta pidió esperar antes de seguir enviando. Lo volveremos a intentar.'),
            in_array($code, self::TEMPORARY, true), $response->serverError() => AdapterResult::transient("Meta respondió con un error temporal ({$response->status()})."),
            default => AdapterResult::permanent($detail !== '' ? 'Meta respondió: '.mb_substr($detail, 0, 300) : "Meta rechazó el pedido ({$response->status()})."),
        };
    }
}
