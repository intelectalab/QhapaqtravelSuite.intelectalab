<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Integrations\Contracts\HelpAssistant;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Data\AiCompletion;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\ProductName;
use RuntimeException;

final class OpenAiHelpAssistant implements HelpAssistant
{
    private const ROLE = 'Eres {asistente}, el asistente de ayuda de {producto}, el sistema que usa una agencia de viajes en Perú. Respondes en español neutro, con tuteo, claro y breve (máximo 120 palabras), sin emojis. '
        .'Respondes solo con lo que dicen los artículos de ayuda que te entregan, nunca con tu conocimiento general. No inventes botones, menús, pantallas, plazos ni pasos que los artículos no mencionen. '
        .'Si los artículos no responden la pregunta, devuelve answered en false y answer vacío. '
        .'En sources pon el slug exacto de cada artículo que usaste para responder, y solo esos. Si respondes, sources no puede quedar vacío.';

    public function __construct(private readonly OpenAiClient $client) {}

    public function answer(string $question, array $articles): AiCompletion
    {
        if (! $this->client->ready()) {
            throw IntegrationReadiness::exception('help_ai', ProductName::text('El asistente de ayuda todavía no está listo: {producto} debe guardar la clave de OpenAI en la consola.'));
        }

        $payload = ['pregunta' => $question, 'articulos' => array_values($articles)];

        try {
            $result = $this->client->structured(
                ProductName::text(self::ROLE),
                [['type' => 'input_text', 'text' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}']],
                'respuesta_de_ayuda',
                [
                    'type' => 'object',
                    'properties' => [
                        'answered' => ['type' => 'boolean'],
                        'answer' => ['type' => 'string'],
                        'sources' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                    'required' => ['answered', 'answer', 'sources'],
                    'additionalProperties' => false,
                ],
            );
        } catch (RuntimeException $e) {
            return AiCompletion::failed($e->getMessage());
        }

        $output = $result['output'];

        return new AiCompletion(true, [
            'answered' => (bool) ($output['answered'] ?? false),
            'answer' => trim((string) ($output['answer'] ?? '')),
            'sources' => array_values(array_filter((array) ($output['sources'] ?? []), 'is_string')),
        ], $result['tokens_in'], $result['tokens_out'], $this->client->cost($result['tokens_in'], $result['tokens_out']), $result['model']);
    }

    public function provider(): string
    {
        return 'openai';
    }

    public function healthcheck(): AdapterResult
    {
        return $this->client->ready() ? $this->client->verify() : AdapterResult::permanent('Falta la clave de OpenAI en la consola.');
    }
}
