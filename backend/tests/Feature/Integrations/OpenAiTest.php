<?php

use App\Domain\Growth\Assistant\AssistantDraft;
use App\Domain\Integrations\Adapters\OpenAiClient;
use App\Domain\Integrations\Contracts\SalesAssistant;
use App\Domain\Integrations\Support\DocumentText;
use App\Domain\Platform\Actions\UpdateOpenAi;
use App\Domain\Platform\Support\OpenAiSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

const OPENAI_TEST_KEY = 'sk-proj-ClaveDePruebaKipu1234567890abcd';

function openAiStored(): array
{
    return (array) json_decode((string) DB::connection('pgsql_platform')->table('platform_settings')->where('key', OpenAiSettings::KEY)->value('value'), true);
}

function openAiReady(): void
{
    config(['integrations.drivers.sales_ai' => 'openai', 'integrations.drivers.site_content_ai' => 'openai']);
    app(OpenAiSettings::class)->store([], OPENAI_TEST_KEY, (string) DB::connection('pgsql_platform')->table('platform_users')->value('id'));
}

function openAiAnswer(array $output, int $in = 1200, int $out = 300): array
{
    return [
        'id' => 'resp_prueba',
        'status' => 'completed',
        'model' => 'gpt-5-mini-2025-08-07',
        'output' => [
            ['type' => 'reasoning', 'summary' => []],
            ['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => json_encode($output, JSON_UNESCAPED_UNICODE)]]],
        ],
        'usage' => ['input_tokens' => $in, 'output_tokens' => $out],
    ];
}

beforeEach(fn () => $this->withoutMiddleware(ThrottleRequests::class));

it('el Super Admin guarda la clave de OpenAI: se prueba, se guarda cifrada, no se devuelve y queda en la auditoría', function () {
    actingAsPlatform();
    Http::fake(['api.openai.com/v1/models/*' => Http::response(['id' => 'gpt-5-mini', 'object' => 'model'])]);

    $summary = $this->putJson('/api/v1/platform/integrations/openai', ['api_key' => OPENAI_TEST_KEY, 'text_model' => 'gpt-5-mini', 'price_in' => '0.25'])->assertOk()->json('data');

    expect($summary)->toMatchArray(['status' => 'lista', 'key_set' => true, 'key_hint' => '••••abcd', 'text_model' => 'gpt-5-mini', 'image_model' => 'gpt-image-2'])
        ->and(json_encode($summary))->not->toContain('ClaveDePrueba')
        ->and(openAiStored()['api_key'])->not->toContain('ClaveDePrueba')
        ->and(app(OpenAiSettings::class)->apiKey())->toBe(OPENAI_TEST_KEY)
        ->and(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity_id', 'Clave de la API')->value('after_value'))->toBe('cambiada · probada con OpenAI');

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/models/gpt-5-mini') && $request->hasHeader('Authorization', 'Bearer '.OPENAI_TEST_KEY));
    $this->getJson('/api/v1/platform/integrations/openai')->assertOk()->assertJsonPath('data.key_set', true)->assertJsonMissingPath('data.api_key');

    $tested = $this->postJson('/api/v1/platform/integrations/openai/test')->assertOk()->json('data');
    expect($tested['test'])->toBe(['ok' => true, 'message' => 'OpenAI reconoció la clave y los dos modelos.'])
        ->and($tested['check_status'])->toBe('ok');

    expect($this->putJson('/api/v1/platform/integrations/openai', ['api_key' => OPENAI_TEST_KEY]))->toBeApiError(422, 'CFG-BR-01');
});

it('rechaza una clave que OpenAI no reconoce o un modelo sin acceso, y no guarda nada', function () {
    actingAsPlatform();
    Http::fake(['api.openai.com/v1/models/*' => Http::sequence()
        ->push(['error' => ['message' => 'Incorrect API key provided', 'code' => 'invalid_api_key']], 401)
        ->push(['error' => ['message' => 'not found']], 404)]);

    expect($this->putJson('/api/v1/platform/integrations/openai', ['api_key' => OPENAI_TEST_KEY]))->toBeApiError(422, 'CFG-OPENAI-01')
        ->and(openAiStored())->toBe([]);

    $response = $this->putJson('/api/v1/platform/integrations/openai', ['api_key' => OPENAI_TEST_KEY, 'text_model' => 'gpt-inexistente']);

    expect($response)->toBeApiError(422, 'CFG-OPENAI-01')
        ->and($response->json('message'))->toContain('gpt-inexistente')
        ->and($this->postJson('/api/v1/platform/integrations/openai/test'))->toBeApiError(422, 'CFG-OPENAI-02');

    $this->putJson('/api/v1/platform/integrations/openai', ['api_key' => 'clave mala'])->assertStatus(422)->assertJsonPath('errors.api_key.0', 'Pega la clave tal como la muestra OpenAI: empieza con «sk-» y no lleva espacios.');
});

it('una agencia no puede ver ni tocar la conexión con OpenAI', function () {
    actingAsSeed('U01');

    $this->getJson('/api/v1/platform/integrations/openai')->assertStatus(403);
    $this->putJson('/api/v1/platform/integrations/openai', ['api_key' => OPENAI_TEST_KEY])->assertStatus(403);
});

it('el asistente de ventas pide a OpenAI un itinerario con esquema estricto y descarta códigos que no están en el catálogo', function () {
    openAiReady();
    actingAsSeed('U01');
    Http::fake(['api.openai.com/v1/responses' => Http::response(openAiAnswer([
        'title' => '2 días en Cusco',
        'days' => [
            ['day' => 1, 'title' => 'Machu Picchu full day', 'product_code' => 'CUS-MAPI-FD', 'detail' => 'Salida temprano en tren.'],
            ['day' => 2, 'title' => 'Tour inventado', 'product_code' => 'NO-EXISTE', 'detail' => 'Día libre.'],
        ],
        'notes' => 'Confirmar fechas.',
    ]))]);

    $data = $this->postJson('/api/v1/ai/requests', ['kind' => 'itinerary', 'prompt' => 'Itinerario de 2 días a Cusco para 2 personas'], critical())->assertStatus(202)->json('data');

    expect($data['status'])->toBe('completed')
        ->and($data['provider'])->toBe('openai')
        ->and($data['output']['days'][0]['product_code'])->toBe('CUS-MAPI-FD')
        ->and($data['output']['days'][1]['product_code'])->toBeNull()
        ->and($data['text'])->toContain('Día 1: Machu Picchu full day');

    $row = withinTenant(tenantA(), fn () => DB::table('sys_ai_requests')->where('id', $data['id'])->first());
    expect($row->model)->toBe('gpt-5-mini-2025-08-07')
        ->and((int) $row->tokens_in)->toBe(1200)
        ->and((string) $row->cost_usd)->toBe('0.0009');

    Http::assertSent(function (Request $request): bool {
        $catalog = (string) $request['input'][0]['content'][0]['text'];

        return $request['model'] === 'gpt-5-mini'
            && $request['store'] === false
            && $request['text']['format']['strict'] === true
            && $request['text']['format']['schema']['properties']['days']['items']['additionalProperties'] === false
            && str_contains($catalog, 'CUS-MAPI-FD')
            && str_contains((string) $request['instructions'], 'Nunca inventas precios');
    });
});

it('si OpenAI falla, el pedido queda fallido con un mensaje claro y no descuenta del cupo del mes', function () {
    openAiReady();
    actingAsSeed('U01');
    Http::fake(['api.openai.com/v1/responses' => Http::response(['error' => ['message' => 'quota', 'code' => 'insufficient_quota']], 429)]);
    $usage = fn (): array => $this->getJson('/api/v1/ai/usage')->assertOk()->json('data');
    $metered = fn (): int => (int) DB::connection('pgsql_platform')->table('usage_events')->where('tenant_id', tenantA()->getKey())->where('metric', 'ai_requests')->sum('value');
    $before = $usage();
    $meteredBefore = $metered();

    $data = $this->postJson('/api/v1/ai/requests', ['kind' => 'summary', 'prompt' => 'Resume la conversación con el cliente'], critical())->assertStatus(202)->json('data');
    $import = $this->postJson('/api/v1/catalog/imports', ['source_type' => 'csv', 'content' => "nombre;precio\nCity tour;85"], critical())->assertSuccessful()->json('data');

    expect($data['status'])->toBe('failed')
        ->and($data['error'])->toContain('se quedó sin saldo')
        ->and($import['status'])->toBe('fallido')
        ->and($usage()['used'])->toBe($before['used'])
        ->and($usage()['remaining'])->toBe($before['remaining'])
        ->and($metered())->toBe($meteredBefore);
});

it('sin clave guardada, la IA con OpenAI avisa que falta configurarla', function () {
    config(['integrations.drivers.sales_ai' => 'openai']);
    Http::fake();

    expect(fn () => app(SalesAssistant::class)->complete('summary', 'Hola', []))->toThrow(Exception::class, 'KipuControl debe guardar la clave de OpenAI');
    Http::assertNothingSent();
});

it('importa el catálogo desde una planilla con OpenAI y normaliza lo que devuelve', function () {
    openAiReady();
    actingAsSeed('U01');
    Http::fake(['api.openai.com/v1/responses' => Http::response(openAiAnswer(['products' => [
        ['name' => 'City tour Arequipa', 'destination' => 'Arequipa', 'place' => null, 'duration_days' => 1, 'duration_stated' => true, 'price' => 'S/ 85.00', 'currency' => 'pen', 'currency_stated' => true],
        ['name' => 'Colca 2 días', 'destination' => null, 'place' => 'Cañón del Colca', 'duration_days' => 2, 'duration_stated' => true, 'price' => null, 'currency' => 'USD', 'currency_stated' => false],
    ]]))]);

    $import = $this->postJson('/api/v1/catalog/imports', ['source_type' => 'csv', 'content' => "nombre;destino;dias;precio\nCity tour Arequipa;Arequipa;1;85\nColca 2 días;Arequipa;2;"], critical())->assertSuccessful()->json('data');

    expect($import['status'])->toBe('revision')
        ->and($import['products'][0])->toMatchArray(['key' => 'P1', 'name' => 'City tour Arequipa', 'destination' => 'Arequipa', 'price' => '85.00', 'currency' => 'PEN', 'confidence' => 1])
        ->and($import['products'][1])->toMatchArray(['key' => 'P2', 'destination' => 'Arequipa', 'place' => 'Cañón del Colca', 'price' => null, 'duration_days' => 2, 'confidence' => 0.65]);

    Http::assertSent(fn (Request $request): bool => in_array('Arequipa', $request['text']['format']['schema']['properties']['products']['items']['properties']['destination']['enum'] ?? [], true));

    Http::assertSent(fn (Request $request): bool => str_contains((string) $request['input'][0]['content'][1]['text'], 'City tour Arequipa;Arequipa;1;85'));
});

it('convierte una planilla de Excel a texto y no abre direcciones de la red interna', function () {
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Nombre</t></si><si><t>Precio</t></si><si><r><t>Tour </t></r><r><t>Valle, Sagrado</t></r></si></sst>');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row><row r="2"><c r="A2" t="s"><v>2</v></c><c r="C2"><v>120</v></c></row></sheetData></worksheet>');
    $zip->close();

    expect(app(DocumentText::class)->spreadsheet($path))->toBe("Nombre,Precio\n\"Tour Valle, Sagrado\",,120")
        ->and(fn () => app(DocumentText::class)->page('http://127.0.0.1/tours'))->toThrow(RuntimeException::class, 'red interna')
        ->and(fn () => app(DocumentText::class)->page('ftp://operador.pe/tours'))->toThrow(RuntimeException::class, 'http://');

    unlink($path);
});

it('el contenido del sitio y las imágenes salen de OpenAI', function () {
    lockPlatformBilling();
    openAiReady();
    Storage::fake((string) config('filesystems.default'));
    actingAsSeed('U01');
    Http::fake([
        'api.openai.com/v1/responses' => Http::response(openAiAnswer(['title' => str_repeat('Machu Picchu en un día ', 5), 'desc' => 'Tren, guía y entradas. Reserva en línea.'])),
        'api.openai.com/v1/images/generations' => Http::response(['data' => [['b64_json' => base64_encode("\x89PNG\r\n\x1a\nimagen")]]]),
    ]);

    $job = $this->postJson('/api/v1/cms/ai/jobs', ['kind' => 'meta_seo', 'target_type' => 'producto', 'target_id' => 'CUS-MAPI-FD'], critical())->assertStatus(202)->json('data');

    expect($job['status'])->toBe('listo')
        ->and(mb_strlen($job['after']['title']))->toBe(60)
        ->and($job['after']['desc'])->toBe('Tren, guía y entradas. Reserva en línea.');

    $images = $this->postJson('/api/v1/cms/ai/images', ['prompt' => 'Cañón del Colca al amanecer con cóndores', 'style' => 'acuarela', 'count' => 1, 'quality' => 'std'], critical())->assertSuccessful()->json('data');
    $file = (string) withinTenant(tenantA(), fn () => DB::table('cms_ai_images')->where('id', $images['images'][0]['id'])->value('file_path'));

    expect($file)->toEndWith('.png')
        ->and(Storage::disk((string) config('filesystems.default'))->get($file))->toStartWith("\x89PNG");
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/images/generations') && $request['model'] === 'gpt-image-2' && $request['quality'] === 'medium' && str_contains((string) $request['prompt'], 'acuarela'));
});

it('fuera de las pruebas la IA de las agencias usa OpenAI sin interruptor en el .env', function () {
    $original = $_SERVER['APP_ENV'];

    try {
        foreach (['local', 'staging', 'production'] as $environment) {
            $_SERVER['APP_ENV'] = $environment;
            $drivers = (require config_path('integrations.php'))['drivers'];

            expect($drivers['sales_ai'])->toBe('openai')->and($drivers['site_content_ai'])->toBe('openai');
        }
    } finally {
        $_SERVER['APP_ENV'] = $original;
    }

    expect(app(UpdateOpenAi::class)->overview())->not->toHaveKey('simulated');
});

it('el borrador de OpenAI llega ordenado: título limpio, días con detalle, productos del catálogo y lo que falta confirmar', function () {
    openAiReady();
    actingAsSeed('U01');
    Http::fake(['api.openai.com/v1/responses' => Http::response(openAiAnswer([
        'title' => 'Borrador: 2 días en Cusco',
        'days' => [
            ['day' => 1, 'title' => 'Machu Picchu full day', 'product_code' => 'CUS-MAPI-FD', 'detail' => 'Salida temprano en tren.'],
            ['day' => 2, 'title' => 'Día libre', 'product_code' => null, 'detail' => 'Paseo por San Blas.'],
        ],
        'pending' => ['¿Qué categoría de hotel prefieren?', '  ', '¿Llegan en vuelo de la mañana?'],
        'notes' => '',
    ]))]);

    $data = $this->postJson('/api/v1/ai/requests', ['kind' => 'itinerary', 'prompt' => 'Itinerario de 2 días a Cusco para 2 personas'], critical())->assertStatus(202)->json('data');

    expect($data['draft']['title'])->toBe('2 días en Cusco')
        ->and($data['draft']['days'][0]['detail'])->toBe('Salida temprano en tren.')
        ->and($data['draft']['pending'])->toBe(['¿Qué categoría de hotel prefieren?', '¿Llegan en vuelo de la mañana?'])
        ->and($data['draft']['products'])->toHaveKey('CUS-MAPI-FD')
        ->and($data['draft']['products']['CUS-MAPI-FD']['name'])->not->toBe('')
        ->and($data['text'])->toContain('Salida temprano en tren.')
        ->and($data['text'])->toContain('Por confirmar con el cliente:')
        ->and($data['text'])->not->toContain('Borrador: 2 días');

    Http::assertSent(fn (Request $request): bool => $request['text']['format']['schema']['properties']['pending']['items']['type'] === 'string'
        && in_array('pending', $request['text']['format']['schema']['required'], true));
});

it('los borradores anteriores con las preguntas numeradas en las notas se muestran como lista por confirmar', function () {
    $draft = app(AssistantDraft::class)->present('quote_draft', [
        'title' => 'borrador: agregar una noche',
        'pax' => 4,
        'items' => [],
        'notes' => 'Se propone el paquete. Falta confirmar antes de emitir: 1) ¿Solo la noche o la excursión? 2) Fechas nuevas (hoy 2026-12-31 al 2027-01-03). 3) Categoría de hotel. Además, se necesita disponibilidad de trenes.',
    ]);

    expect($draft['title'])->toBe('Agregar una noche')
        ->and($draft['pending'])->toBe(['¿Solo la noche o la excursión?', 'Fechas nuevas (hoy 2026-12-31 al 2027-01-03).', 'Categoría de hotel.'])
        ->and($draft['notes'])->toBe('Se propone el paquete. Además, se necesita disponibilidad de trenes.');
});

it('la prueba de la consola avisa cuando OpenAI ya retiró el modelo aunque siga en su lista', function () {
    Http::fake([
        'api.openai.com/v1/models/gpt-image-1' => Http::response(['id' => 'gpt-image-1', 'object' => 'model', 'shutdown_date' => '2026-10-23']),
        'api.openai.com/v1/models/gpt-image-2' => Http::response(['id' => 'gpt-image-2', 'object' => 'model']),
    ]);
    $this->travelTo('2026-12-03 10:00:00');
    $client = app(OpenAiClient::class);

    $retired = $client->verify(OPENAI_TEST_KEY, 'gpt-image-1');
    expect($retired->ok)->toBeFalse()
        ->and($retired->message)->toContain('OpenAI retiró el modelo «gpt-image-1» el 23 de octubre de 2026')
        ->and($client->verify(OPENAI_TEST_KEY, 'gpt-image-2')->ok)->toBeTrue();
});
