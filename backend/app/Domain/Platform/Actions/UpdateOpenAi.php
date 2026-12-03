<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Integrations\Adapters\OpenAiClient;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\OpenAiSettings;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class UpdateOpenAi
{
    public const ENTITY = 'Inteligencia artificial (OpenAI)';

    private const LABELS = [
        'text_model' => 'Modelo de texto',
        'image_model' => 'Modelo de imágenes',
        'price_in' => 'Precio de entrada (USD por millón de tokens)',
        'price_out' => 'Precio de salida (USD por millón de tokens)',
    ];

    public function __construct(private readonly OpenAiSettings $settings, private readonly OpenAiClient $client, private readonly PlatformSession $session) {}

    public function overview(): array
    {
        return $this->settings->summary($this->simulated());
    }

    public function update(array $data, PlatformUser $actor): array
    {
        $values = [];
        foreach (array_keys(self::LABELS) as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null && trim((string) $data[$field]) !== '') {
                $values[$field] = trim((string) $data[$field]);
            }
        }

        $current = ['text_model' => $this->settings->textModel(), 'image_model' => $this->settings->imageModel(), 'price_in' => $this->settings->priceIn(), 'price_out' => $this->settings->priceOut()];
        $changes = array_filter($values, fn (string $value, string $field): bool => in_array($field, ['price_in', 'price_out'], true) ? (float) $value !== (float) $current[$field] : $value !== $current[$field], ARRAY_FILTER_USE_BOTH);
        $key = filled($data['api_key'] ?? null) ? trim((string) $data['api_key']) : null;
        $keyChanged = $key !== null && $key !== $this->settings->apiKey();

        if ($changes === [] && ! $keyChanged) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        $effectiveKey = $keyChanged ? (string) $key : $this->settings->apiKey();
        $models = array_unique(array_filter([
            $keyChanged || isset($changes['text_model']) ? ($changes['text_model'] ?? $current['text_model']) : null,
            isset($changes['image_model']) ? $changes['image_model'] : null,
        ]));

        foreach ($effectiveKey === '' ? [] : $models as $model) {
            $check = $this->client->verify($effectiveKey, $model);

            if (! $check->ok) {
                throw ApiException::unprocessable('CFG-OPENAI-01', (string) $check->message);
            }
        }

        $hadKey = $this->settings->ready();

        DB::connection('pgsql_platform')->transaction(function () use ($changes, $key, $keyChanged, $current, $hadKey, $actor): void {
            $this->settings->store($changes, $keyChanged ? $key : null, (string) $actor->getKey());

            if ($keyChanged) {
                $this->session->log(self::ENTITY, 'Clave de la API', $hadKey ? 'rotar' : 'actualizar', $hadKey ? 'configurada' : null, 'cambiada · probada con OpenAI', $actor);
            }

            foreach ($changes as $field => $value) {
                $this->session->log(self::ENTITY, self::LABELS[$field], 'actualizar', $current[$field], $value, $actor);
            }
        });

        return $this->overview();
    }

    public function test(PlatformUser $actor): array
    {
        if (! $this->settings->ready()) {
            throw ApiException::unprocessable('CFG-OPENAI-02', 'Guarda la clave de OpenAI antes de probar.');
        }

        $text = $this->client->verify();
        $image = $text->ok ? $this->client->verify(null, $this->settings->imageModel()) : $text;
        $ok = $text->ok && $image->ok;
        $message = $ok ? 'OpenAI reconoció la clave y los dos modelos.' : (string) ($text->ok ? $image->message : $text->message);

        DB::connection('pgsql_platform')->transaction(function () use ($ok, $message, $actor): void {
            $this->settings->recordTest($ok, $message, (string) $actor->getKey());
            $this->session->log(self::ENTITY, 'Prueba de conexión', 'probar', null, $ok ? 'correcta' : 'fallida · '.$message, $actor);
        });

        return [...$this->overview(), 'test' => ['ok' => $ok, 'message' => $message]];
    }

    private function simulated(): bool
    {
        return (string) config('integrations.drivers.sales_ai', 'fake') === 'fake' && (string) config('integrations.drivers.site_content_ai', 'fake') === 'fake';
    }
}
