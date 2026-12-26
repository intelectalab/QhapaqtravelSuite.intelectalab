<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Growth\Assistant\AssistantDraft;
use App\Domain\Integrations\Contracts\SalesAssistant;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Data\AiCompletion;
use App\Domain\Integrations\Support\DocumentText;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\ProductName;
use Illuminate\Support\Str;
use RuntimeException;

final class OpenAiSalesAssistant implements SalesAssistant
{
    private const ROLE = 'Eres el asistente de ventas de una agencia de viajes y turismo en Perú que usa {producto}. Escribes en español neutro, claro y cordial, sin emojis. '
        .'Trabajas solo con los datos que te entregan: el catálogo activo de la agencia, sus destinos y, si existe, el registro de origen (cotización, consulta o conversación). '
        .'Nunca inventas precios, horarios, disponibilidad ni productos. Si falta un dato, lo pones en pending o en las notas en lugar de suponerlo. '
        .'Todo lo que produces es un borrador que una persona de la agencia revisa antes de usarlo. '
        .'Escribe para el vendedor en español claro: en los textos no repitas códigos de producto ni nombres de campos técnicos (como travel_from o pax); los códigos van solo en product_code.';

    private const TASKS = [
        'itinerary' => 'Arma un itinerario día por día para el pedido. Usa productos del catálogo cuando encajen y pon su código exacto en product_code; si un día no usa un producto, deja product_code en null y describe la actividad libre o el traslado. En detail cuenta en dos o tres frases qué se hace ese día. El número de días sale del pedido; si no lo dice, propone 3. title es el nombre corto del viaje, sin la palabra «Borrador». En pending pon lo que falta confirmar con el cliente, una pregunta corta por elemento (máximo 6). notes queda para una observación breve o vacío.',
        'quote_draft' => 'Propón los productos del catálogo que conviene cotizar para el pedido, con la cantidad (normalmente el número de pasajeros). Usa solo códigos que existan en el catálogo. pax es el número de pasajeros del pedido o del cliente; si no se sabe, 2. title es el nombre corto de la propuesta, sin la palabra «Borrador». En pending pon lo que falta decidir con el cliente, una pregunta corta por elemento (máximo 6). notes queda para una observación breve o vacío.',
        'reply_draft' => 'Redacta la respuesta que la agencia enviaría al cliente por WhatsApp o correo, a partir del pedido y de la conversación o el registro de origen. Breve (máximo 120 palabras), cálida y con una pregunta o siguiente paso concreto al final.',
        'summary' => 'Resume el registro o el texto del pedido para alguien del equipo que lo retoma: qué quiere el cliente, fechas, pasajeros, presupuesto, lo acordado y lo pendiente. Máximo 150 palabras.',
    ];

    private const IMPORT_TASK = 'Extrae los productos turísticos (tours, paquetes, traslados, excursiones) que se ofrecen en el material. Para cada uno: name es el nombre comercial; '
        .'destination es el destino del catálogo de la agencia donde se vende el producto, escrito exactamente como aparece en la lista de destinos de la agencia: elige la ciudad o el departamento desde donde se opera (un tour al Cañón del Colca va en Arequipa; uno a Machu Picchu, en Cusco) y usa el atractivo solo si la lista no tiene su ciudad; si ningún destino de la lista encaja, null. Nunca escribas un destino que no esté en la lista; '
        .'place es el lugar o atractivo tal como lo nombra el material (por ejemplo, Cañón del Colca), o null; '
        .'duration_days los días que dura (1 si es un tour de horas o de un día) y duration_stated true solo si el material dice la duración; '
        .'price el precio por persona solo con números y punto decimal, o null si no aparece; currency el código ISO de la moneda (PEN si dice S/ o soles, USD si dice US$ o dólares) y currency_stated true solo si el material muestra la moneda. '
        .'No inventes productos, precios, duraciones ni destinos. Ignora menús, avisos legales y textos que no sean productos.';

    public function __construct(private readonly OpenAiClient $client, private readonly DocumentText $documents) {}

    public function complete(string $kind, string $prompt, array $context): AiCompletion
    {
        $this->ensureReady('sales_ai');

        $payload = [
            'pedido' => $prompt,
            'cliente' => $context['client'] ?? [],
            'registro_de_origen' => $context['record'] ?? null,
            'destinos' => array_values($context['destinations'] ?? []),
            'catalogo' => array_values($context['products'] ?? []),
        ];

        try {
            $result = $this->client->structured(
                ProductName::text(self::ROLE)."\n\n".(self::TASKS[$kind] ?? self::TASKS['summary']),
                [['type' => 'input_text', 'text' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}']],
                'borrador_'.$kind,
                $this->schema($kind),
            );
        } catch (RuntimeException $e) {
            return AiCompletion::failed($e->getMessage());
        }

        return $this->completion($result, $this->clean($kind, $result['output'], $context));
    }

    public function extractProducts(string $sourceType, string $source, array $context): AiCompletion
    {
        $this->ensureReady('catalog_import');

        try {
            $content = [
                ['type' => 'input_text', 'text' => "Destinos de la agencia (ruta y tipo):\n".(implode("\n", array_values($context['destination_tree'] ?? $context['destinations'] ?? [])) ?: 'ninguno todavía')],
                ...$this->material($sourceType, $source, $context),
            ];
            $result = $this->client->structured(ProductName::text(self::ROLE)."\n\n".self::IMPORT_TASK, $content, 'productos_importados', $this->productsSchema(array_values($context['destinations'] ?? [])));
        } catch (RuntimeException $e) {
            return AiCompletion::failed($e->getMessage());
        }

        $products = [];
        foreach (array_slice((array) ($result['output']['products'] ?? []), 0, 200) as $index => $item) {
            $name = Str::limit(trim((string) ($item['name'] ?? '')), 150, '');

            if ($name === '') {
                continue;
            }

            $price = $item['price'] === null ? null : preg_replace('/[^0-9.]/', '', (string) $item['price']);
            $currency = Str::upper(trim((string) ($item['currency'] ?? '')));
            $products[] = [
                'key' => 'P'.($index + 1),
                'name' => $name,
                'destination' => filled($item['destination'] ?? null) ? trim((string) $item['destination']) : null,
                'place' => filled($item['place'] ?? null) ? Str::limit(trim((string) $item['place']), 120, '') : null,
                'duration_days' => max(1, min(60, (int) ($item['duration_days'] ?? 1))),
                'duration_stated' => (bool) ($item['duration_stated'] ?? false),
                'price' => $price !== null && $price !== '' && is_numeric($price) ? $price : null,
                'currency' => preg_match('/^[A-Z]{3}$/', $currency) === 1 ? $currency : 'PEN',
                'currency_stated' => (bool) ($item['currency_stated'] ?? false),
            ];
        }

        return $products === []
            ? AiCompletion::failed('No encontramos productos en el material. Revisa que muestre nombre, destino, duración y precio de cada tour.')
            : $this->completion($result, ['products' => $products]);
    }

    public function provider(): string
    {
        return 'openai';
    }

    public function healthcheck(): AdapterResult
    {
        return $this->client->ready() ? $this->client->verify() : AdapterResult::permanent('Falta la clave de OpenAI en la consola.');
    }

    private function material(string $sourceType, string $source, array $context): array
    {
        $file = $context['file']['path'] ?? null;

        return match ($sourceType) {
            'csv' => [['type' => 'input_text', 'text' => "Planilla CSV:\n".mb_substr($source, 0, DocumentText::MAX_CHARS)]],
            'url' => [['type' => 'input_text', 'text' => "Texto de la página {$source}:\n".$this->documents->page($source)]],
            'xlsx' => [['type' => 'input_text', 'text' => "Planilla de Excel convertida a CSV:\n".$this->documents->spreadsheet($this->existing($file))]],
            'pdf' => [['type' => 'input_file', 'filename' => (string) ($context['file']['name'] ?? 'catalogo.pdf'), 'file_data' => 'data:application/pdf;base64,'.base64_encode((string) file_get_contents($this->existing($file)))]],
            default => throw new RuntimeException('Ese tipo de archivo no se puede importar.'),
        };
    }

    private function existing(?string $path): string
    {
        if ($path === null || ! is_file($path)) {
            throw new RuntimeException('No encontramos el archivo subido. Vuelve a subirlo.');
        }

        return $path;
    }

    private function clean(string $kind, array $output, array $context): array
    {
        $catalog = collect($context['products'] ?? [])->keyBy('code');

        if ($kind === 'itinerary') {
            $days = collect(array_slice(array_values((array) ($output['days'] ?? [])), 0, 30))->map(fn (array $day, int $index): array => [
                'day' => $index + 1,
                'title' => trim((string) ($day['title'] ?? '')) ?: 'Día '.($index + 1),
                'product_code' => $catalog->has($day['product_code'] ?? '') ? (string) $day['product_code'] : null,
                'detail' => trim((string) ($day['detail'] ?? '')),
            ])->all();

            return ['title' => trim((string) ($output['title'] ?? '')) ?: 'Itinerario', 'days' => $days, 'pending' => $this->pending($output), 'notes' => trim((string) ($output['notes'] ?? ''))];
        }

        if ($kind === 'quote_draft') {
            $items = collect((array) ($output['items'] ?? []))
                ->filter(fn (array $item): bool => $catalog->has($item['product_code'] ?? ''))
                ->map(fn (array $item): array => ['product_code' => (string) $item['product_code'], 'name' => (string) $catalog->get($item['product_code'])['name'], 'quantity' => max(1, min(99, (int) ($item['quantity'] ?? 1)))])
                ->unique('product_code')->take(15)->values()->all();

            return ['title' => trim((string) ($output['title'] ?? '')) ?: 'Propuesta', 'pax' => max(1, min(99, (int) ($output['pax'] ?? 2))), 'items' => $items, 'pending' => $this->pending($output), 'notes' => trim((string) ($output['notes'] ?? ''))];
        }

        return ['text' => trim((string) ($output['text'] ?? ''))];
    }

    private function pending(array $output): array
    {
        return collect((array) ($output['pending'] ?? []))->map(fn ($line): string => mb_substr(trim((string) $line), 0, 300))->filter()->take(AssistantDraft::MAX_PENDING)->values()->all();
    }

    private function schema(string $kind): array
    {
        $nullableText = ['type' => ['string', 'null']];

        return match ($kind) {
            'itinerary' => $this->object([
                'title' => ['type' => 'string'],
                'days' => ['type' => 'array', 'items' => $this->object(['day' => ['type' => 'integer'], 'title' => ['type' => 'string'], 'product_code' => $nullableText, 'detail' => ['type' => 'string']])],
                'pending' => ['type' => 'array', 'items' => ['type' => 'string']],
                'notes' => ['type' => 'string'],
            ]),
            'quote_draft' => $this->object([
                'title' => ['type' => 'string'],
                'pax' => ['type' => 'integer'],
                'items' => ['type' => 'array', 'items' => $this->object(['product_code' => ['type' => 'string'], 'name' => ['type' => 'string'], 'quantity' => ['type' => 'integer']])],
                'pending' => ['type' => 'array', 'items' => ['type' => 'string']],
                'notes' => ['type' => 'string'],
            ]),
            default => $this->object(['text' => ['type' => 'string']]),
        };
    }

    private function productsSchema(array $destinations): array
    {
        $nullableText = ['type' => ['string', 'null']];

        return $this->object(['products' => ['type' => 'array', 'items' => $this->object([
            'name' => ['type' => 'string'],
            'destination' => $destinations === [] ? $nullableText : ['type' => ['string', 'null'], 'enum' => [...array_map('strval', $destinations), null]],
            'place' => $nullableText,
            'duration_days' => ['type' => 'integer'],
            'duration_stated' => ['type' => 'boolean'],
            'price' => $nullableText,
            'currency' => ['type' => 'string'],
            'currency_stated' => ['type' => 'boolean'],
        ])]]);
    }

    private function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }

    private function completion(array $result, array $output): AiCompletion
    {
        return new AiCompletion(true, $output, $result['tokens_in'], $result['tokens_out'], $this->client->cost($result['tokens_in'], $result['tokens_out']), $result['model']);
    }

    private function ensureReady(string $feature): void
    {
        if (! $this->client->ready()) {
            throw IntegrationReadiness::exception($feature, ProductName::text('La IA todavía no está lista: {producto} debe guardar la clave de OpenAI en la consola.'));
        }
    }
}
