<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Integrations\Contracts\SiteContentAi;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use RuntimeException;

final class OpenAiSiteContentAi implements SiteContentAi
{
    private const ROLE = 'Eres redactor web de una agencia de viajes y turismo en Perú. Escribes textos para su sitio: claros, concretos y que invitan a reservar, sin exageraciones ni emojis. '
        .'Usas solo los datos de la ficha que te entregan (nombre, destino, duración, modalidad, descripción, itinerario, lo que incluye y no incluye, punto de encuentro y notas de la agencia). '
        .'Todo dato concreto del texto tiene que estar en esa ficha: no agregues lugares, paradas, atractivos, horarios, alturas, distancias, cantidades, precios, comidas, guías, transporte ni servicios que no figuren en ella, aunque sean habituales en ese destino. '
        .'Si la ficha trae pocos datos, escribe un texto más corto en lugar de completarlo con detalles supuestos. '
        .'El texto se publica tal cual para los viajeros: no incluyas notas para la agencia, avisos sobre datos que faltan ni indicaciones como «consulta con la agencia». Si un dato no está, simplemente no lo menciones.';

    private const TONES = [
        'cercano' => 'cálido y directo, tuteando con respeto',
        'profesional' => 'claro y preciso, de usted',
        'aventurero' => 'enérgico y evocador',
        'lujo' => 'sereno, cuidado y exclusivo, de usted',
        'familiar' => 'tranquilo y tranquilizador, pensado para familias',
    ];

    private const LANGUAGES = ['es' => 'español', 'en' => 'inglés', 'pt' => 'portugués de Brasil'];

    private const STYLES = [
        'fotografico' => 'fotografía de viajes realista, luz natural, composición profesional',
        'ilustracion' => 'ilustración digital limpia y colorida',
        'acuarela' => 'pintura en acuarela con trazos suaves',
        'mapa' => 'mapa ilustrado decorativo, vista aérea estilizada',
        'textil' => 'patrón textil tejido, geométrico y colorido',
    ];

    public function __construct(private readonly OpenAiClient $client) {}

    public function write(string $kind, array $source, array $options): array
    {
        if (! $this->client->ready()) {
            throw new RuntimeException('Falta la clave de OpenAI en la consola.');
        }

        $tone = self::TONES[(string) ($options['tone'] ?? '')] ?? self::TONES['profesional'];
        $language = self::LANGUAGES[(string) ($options['locale'] ?? 'es')] ?? 'español';
        $notes = trim((string) ($options['notes'] ?? ''));
        $attempt = max(0, (int) ($options['attempt'] ?? 0));
        $task = match ($kind) {
            'meta_seo' => 'Escribe el título SEO (máximo 60 caracteres, con el nombre del tour y la agencia) y la meta descripción (máximo 155 caracteres, con un beneficio concreto y una invitación a reservar).',
            'traducir' => "Traduce la descripción al {$language}, natural para un viajero nativo. Conserva nombres propios y no agregues información.",
            'relato_aventura' => 'Escribe un relato corto (120 a 200 palabras) de la experiencia de los viajeros, en tercera persona, a partir de los datos y la cita si existe. Cierra recordando que se cuenta con su permiso.',
            'articulo' => 'Escribe un artículo de blog en Markdown sobre el tema de las notas: un título con #, introducción, 3 a 5 secciones con ##, una sección de preguntas frecuentes y un cierre que mencione los tours de la agencia cuando encajen. Entre 600 y 900 palabras.',
            default => 'Mejora la descripción corta del tour: hasta 110 palabras, con lo que vive el viajero según el itinerario y la descripción de la ficha, lo que incluye y el punto de encuentro si existe. Reescribe y ordena lo que ya dice la ficha; no sumes nada que no esté en ella.',
        };
        $instructions = self::ROLE."\n\nTono: {$tone}. Idioma de salida: ".($kind === 'traducir' ? $language : 'español').".\n\n{$task}"
            .($notes !== '' ? "\n\nIndicaciones de la agencia: {$notes}" : '')
            .($attempt > 0 ? "\n\nEs el intento {$attempt}: escribe una versión distinta de las anteriores." : '');

        $result = $this->client->structured(
            $instructions,
            [['type' => 'input_text', 'text' => json_encode($source, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}']],
            'contenido_'.$kind,
            $this->schema($kind),
        );
        $output = $result['output'];
        $after = match ($kind) {
            'meta_seo' => ['title' => mb_substr(trim((string) ($output['title'] ?? '')), 0, 60), 'desc' => mb_substr(trim((string) ($output['desc'] ?? '')), 0, 155)],
            'articulo' => ['title' => mb_substr(trim((string) ($output['title'] ?? '')), 0, 120), 'text' => trim((string) ($output['text'] ?? ''))],
            default => ['text' => trim((string) ($output['text'] ?? ''))],
        };

        if (implode('', $after) === '') {
            throw new RuntimeException('OpenAI devolvió un texto vacío.');
        }

        return ['after' => $after, 'model' => $result['model'], 'tokens_in' => $result['tokens_in'], 'tokens_out' => $result['tokens_out']];
    }

    public function draw(string $prompt, string $style, int $width, int $height, int $variant): string
    {
        if (! $this->client->ready()) {
            throw IntegrationReadiness::exception('site_content_ai', ProductName::text('Las imágenes con IA todavía no están listas: {producto} debe guardar la clave de OpenAI en la consola.'));
        }

        $full = 'Imagen horizontal para el sitio web de una agencia de viajes. Estilo: '.(self::STYLES[$style] ?? self::STYLES['fotografico']).'. '
            .'Escena: '.$prompt.'. Sin texto, sin letras, sin logotipos y sin personas reconocibles.'
            .($variant > 0 ? ' Variante '.($variant + 1).', con otro encuadre.' : '');

        try {
            return $this->client->image($full, $width >= 2048);
        } catch (RuntimeException $e) {
            throw new ApiException(502, 'AI_PROVIDER_ERROR', 'AI_PROVIDER_ERROR', $e->getMessage().' No se descontaron créditos.');
        }
    }

    public function imageMime(): string
    {
        return 'image/png';
    }

    public function provider(): string
    {
        return 'openai';
    }

    public function healthcheck(): AdapterResult
    {
        return $this->client->ready() ? $this->client->verify(null, $this->client->imageModel()) : AdapterResult::permanent('Falta la clave de OpenAI en la consola.');
    }

    private function schema(string $kind): array
    {
        $properties = match ($kind) {
            'meta_seo' => ['title' => ['type' => 'string'], 'desc' => ['type' => 'string']],
            'articulo' => ['title' => ['type' => 'string'], 'text' => ['type' => 'string']],
            default => ['text' => ['type' => 'string']],
        };

        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }
}
