<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Platform\Support\OpenAiSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class OpenAiClient
{
    public const BASE = 'https://api.openai.com/v1';

    public const MAX_OUTPUT_TOKENS = 12000;

    public function __construct(private readonly OpenAiSettings $settings) {}

    public function ready(): bool
    {
        return $this->settings->ready();
    }

    public function textModel(): string
    {
        return $this->settings->textModel();
    }

    public function imageModel(): string
    {
        return $this->settings->imageModel();
    }

    public function cost(int $tokensIn, int $tokensOut): string
    {
        return $this->settings->cost($tokensIn, $tokensOut);
    }

    public function verify(?string $apiKey = null, ?string $model = null): AdapterResult
    {
        $model ??= $this->settings->textModel();

        try {
            $response = $this->client($apiKey ?? $this->settings->apiKey(), 20)->get(self::BASE.'/models/'.rawurlencode($model));
        } catch (ConnectionException) {
            return AdapterResult::transient('No pudimos comunicarnos con OpenAI. Revisa la conexión del servidor e inténtalo de nuevo.');
        }

        if ($response->successful()) {
            $shutdown = $response->json('shutdown_date');

            if (is_string($shutdown) && $shutdown !== '' && Carbon::parse($shutdown)->startOfDay()->lessThanOrEqualTo(now())) {
                return AdapterResult::permanent("OpenAI retiró el modelo «{$model}» el ".Carbon::parse($shutdown)->locale('es')->isoFormat('D [de] MMMM [de] YYYY').'. Elige un modelo vigente.');
            }

            return AdapterResult::success('ok', $model);
        }

        return $response->status() === 404
            ? AdapterResult::permanent("La cuenta de OpenAI no tiene acceso al modelo «{$model}». Elige otro modelo o revisa el proyecto de la clave.")
            : $this->failure($response);
    }

    public function structured(string $instructions, array $content, string $schemaName, array $schema): array
    {
        $response = $this->send(fn (): Response => $this->client($this->settings->apiKey(), 180)->post(self::BASE.'/responses', [
            'model' => $this->settings->textModel(),
            'instructions' => $instructions,
            'input' => [['role' => 'user', 'content' => $content]],
            'text' => ['format' => ['type' => 'json_schema', 'name' => $schemaName, 'strict' => true, 'schema' => $schema]],
            'max_output_tokens' => self::MAX_OUTPUT_TOKENS,
            'store' => false,
        ]));

        if ($response->json('status') === 'incomplete') {
            throw new RuntimeException('La respuesta de OpenAI quedó incompleta. Pide un texto más corto o inténtalo de nuevo.');
        }

        $text = null;

        foreach ((array) $response->json('output', []) as $item) {
            foreach ((array) ($item['content'] ?? []) as $part) {
                if (($part['type'] ?? null) === 'refusal') {
                    throw new RuntimeException('OpenAI no quiso responder este pedido. Reformúlalo e inténtalo de nuevo.');
                }

                if (($part['type'] ?? null) === 'output_text') {
                    $text = (string) $part['text'];
                }
            }
        }

        $decoded = $text === null ? null : json_decode($text, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('OpenAI devolvió una respuesta que no pudimos leer. Inténtalo de nuevo.');
        }

        return [
            'output' => $decoded,
            'tokens_in' => (int) $response->json('usage.input_tokens', 0),
            'tokens_out' => (int) $response->json('usage.output_tokens', 0),
            'model' => (string) $response->json('model', $this->settings->textModel()),
        ];
    }

    public function image(string $prompt, bool $hd): string
    {
        $response = $this->send(fn (): Response => $this->client($this->settings->apiKey(), 240)->post(self::BASE.'/images/generations', [
            'model' => $this->settings->imageModel(),
            'prompt' => $prompt,
            'size' => '1536x1024',
            'quality' => $hd ? 'high' : 'medium',
            'n' => 1,
        ]));

        $binary = base64_decode((string) $response->json('data.0.b64_json', ''), true);

        if ($binary === false || $binary === '') {
            throw new RuntimeException('OpenAI no devolvió la imagen. Inténtalo de nuevo.');
        }

        return $binary;
    }

    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new RuntimeException('OpenAI no respondió a tiempo. Inténtalo de nuevo en unos minutos.');
        }

        if (! $response->successful()) {
            throw new RuntimeException((string) $this->failure($response)->message);
        }

        return $response;
    }

    private function failure(Response $response): AdapterResult
    {
        $code = (string) $response->json('error.code', '');

        return match (true) {
            $response->status() === 401 => AdapterResult::permanent('OpenAI no reconoció la clave. Copia una clave vigente desde platform.openai.com → API keys.'),
            $code === 'insufficient_quota' => AdapterResult::permanent('La cuenta de OpenAI se quedó sin saldo. Recárgala en platform.openai.com → Billing.'),
            $response->status() === 429 => AdapterResult::transient('OpenAI está recibiendo demasiados pedidos de esta cuenta. Inténtalo de nuevo en un momento.'),
            $code === 'content_policy_violation' || $code === 'moderation_blocked' => AdapterResult::permanent('OpenAI rechazó el pedido por sus políticas de contenido. Reformúlalo.'),
            $response->serverError() => AdapterResult::transient('OpenAI tiene problemas en este momento. Inténtalo de nuevo en unos minutos.'),
            default => AdapterResult::permanent('OpenAI rechazó el pedido: '.mb_substr((string) $response->json('error.message', 'error '.$response->status()), 0, 200)),
        };
    }

    private function client(string $apiKey, int $timeout): PendingRequest
    {
        return Http::withToken($apiKey)->acceptJson()->asJson()->connectTimeout(10)->timeout($timeout);
    }
}
