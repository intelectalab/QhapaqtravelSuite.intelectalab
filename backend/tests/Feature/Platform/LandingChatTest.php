<?php

use App\Domain\Landing\Actions\AnswerLandingChat;
use App\Domain\Landing\Support\LandingChatKnowledge;
use App\Domain\Landing\Support\LandingChatSessions;
use App\Domain\Landing\Support\LandingChatSettings;
use App\Domain\Landing\Support\Visitor;
use App\Domain\Platform\Support\OpenAiSettings;
use App\Domain\Platform\Support\PlatformSettings;
use App\Jobs\ChatHandoff;
use App\Jobs\PurgeChatSessions;
use App\Jobs\SendPlainMail;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

function kipuChatOn(array $values = []): void
{
    PlatformSettings::write(LandingChatSettings::KEY, ['enabled' => true, ...$values], null);
}

function kipuAsk(string $text, ?string $session = null): array
{
    return ['session' => $session ?? (string) Str::uuid(), 'text' => $text, 'page' => '/software/planes'];
}

function kipuSession(string $token): ?object
{
    return app(LandingChatSessions::class)->find($token);
}

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    RateLimiter::clear('landing-chat:'.Visitor::ipHash(request()));
    Cache::forget(LandingChatKnowledge::CACHE_KEY);
});

it('LND-15: apagado por defecto, el widget no se ofrece y no responde', function () {
    $this->getJson('/api/v1/public/landing/chat')->assertOk()->assertExactJson(['data' => ['available' => false]]);

    expect($this->postJson('/api/v1/public/landing/chat', kipuAsk('¿Cuánto cuesta?')))->toBeApiError(409, LandingChatSettings::UNAVAILABLE);
});

it('LND-15: sin la IA conectada no se ofrece aunque esté encendido', function () {
    kipuChatOn();
    config(['integrations.drivers.landing_chat' => 'openai']);

    $this->getJson('/api/v1/public/landing/chat')->assertOk()->assertJsonPath('data.available', false);
    expect($this->postJson('/api/v1/public/landing/chat', kipuAsk('Hola')))->toBeApiError(409, LandingChatSettings::UNAVAILABLE);
});

it('LND-15: responde los precios con los planes vigentes y guarda la conversación en el servidor', function () {
    kipuChatOn();
    $token = (string) Str::uuid();
    $plans = DB::connection('pgsql_platform')->table('plans')->where('status', 'active')->orderBy('rank')->get(['name', 'price_month']);

    $data = $this->postJson('/api/v1/public/landing/chat', kipuAsk('¿Cuánto cuestan los planes?', $token))->assertOk()->json('data');
    $this->postJson('/api/v1/public/landing/chat', kipuAsk('Quiero una demo', $token))->assertOk()->assertJsonPath('data.intent', 'demo')->assertJsonPath('data.remaining', 10);

    expect($data['intent'])->toBe('precios')->and($data['handoff'])->toBeFalse()->and($data['remaining'])->toBe(11);
    foreach ($plans as $plan) {
        expect($data['answer'])->toContain($plan->name.': S/ '.number_format((float) $plan->price_month, 2));
    }

    $session = kipuSession($token);
    $turns = app(LandingChatSessions::class)->turns($session);
    expect($session->questions)->toBe(2)
        ->and($session->page)->toBe('/software/planes')
        ->and($session->code)->toStartWith('CHAT-')
        ->and($session->token_hash)->not->toBe($token)
        ->and($session->tokens_in)->toBeGreaterThan(0)
        ->and(collect($turns)->pluck('role')->all())->toBe(['user', 'assistant', 'user', 'assistant'])
        ->and($turns[3]['intent'])->toBe('demo');
});

it('LND-15: si no sabe ofrece pasar a una persona', function () {
    kipuChatOn();

    expect($this->postJson('/api/v1/public/landing/chat', kipuAsk('¿Se integra con mi central telefónica?'))->assertOk()->json('data.handoff'))->toBeTrue();
});

it('LND-16: informa el horario de atención y el WhatsApp solo dentro del horario', function () {
    kipuChatOn(['whatsapp' => '51987654321']);

    Carbon::setTestNow(Carbon::parse('2026-12-09 10:30', 'America/Lima'));
    $open = $this->getJson('/api/v1/public/landing/chat')->assertOk()->json('data.handoff');
    Carbon::setTestNow(Carbon::parse('2026-12-09 20:15', 'America/Lima'));
    $closed = $this->getJson('/api/v1/public/landing/chat')->assertOk()->json('data.handoff');
    Carbon::setTestNow(Carbon::parse('2026-12-12 11:00', 'America/Lima'));
    $saturday = $this->getJson('/api/v1/public/landing/chat')->assertOk()->json('data.handoff');
    Carbon::setTestNow();

    expect($open)->toMatchArray(['open_now' => true, 'whatsapp' => '51987654321'])
        ->and($closed)->toMatchArray(['open_now' => false, 'whatsapp' => null, 'response_time' => 'menos de 2 horas hábiles'])
        ->and($saturday['open_now'])->toBeFalse();
});

it('limita las preguntas por conversación, por IP y por hora, y el largo de cada mensaje', function () {
    kipuChatOn(['max_messages' => 4, 'per_ip_hour' => 10]);
    $token = (string) Str::uuid();

    foreach (range(1, 4) as $i) {
        $this->postJson('/api/v1/public/landing/chat', kipuAsk("Pregunta {$i}", $token))->assertOk();
    }

    expect($this->postJson('/api/v1/public/landing/chat', kipuAsk('Una más', $token)))->toBeApiError(422, AnswerLandingChat::LIMIT_CODE)
        ->and($this->postJson('/api/v1/public/landing/chat', kipuAsk(str_repeat('a', 601))))->toBeApiError(422, AnswerLandingChat::LIMIT_CODE)
        ->and($this->postJson('/api/v1/public/landing/chat', [...kipuAsk('Hola'), 'session' => 'no-es-uuid']))->toBeApiError(422)
        ->and($this->postJson('/api/v1/public/landing/chat', [...kipuAsk('Hola'), 'website' => 'http://spam.example']))->toBeApiError(422);

    foreach (range(1, 6) as $i) {
        $this->postJson('/api/v1/public/landing/chat', kipuAsk("Hola {$i}"))->assertOk();
    }

    expect($this->postJson('/api/v1/public/landing/chat', kipuAsk('Otra')))->toBeApiError(429, AnswerLandingChat::LIMIT_CODE);
});

it('ChatHandoff: pedir una persona avisa una sola vez al correo comercial con el resumen', function () {
    Queue::fake([SendPlainMail::class]);
    kipuChatOn(['sales_email' => 'ventas@kipucontrol.com']);
    $token = (string) Str::uuid();
    $this->postJson('/api/v1/public/landing/chat', kipuAsk('¿Tienen app para guías?', $token))->assertOk();

    $this->postJson('/api/v1/public/landing/chat/handoff', ['session' => $token])->assertOk()->assertJsonPath('data.notified', true);
    $this->postJson('/api/v1/public/landing/chat/handoff', ['session' => $token])->assertOk()->assertJsonPath('data.notified', false);
    $this->postJson('/api/v1/public/landing/chat/handoff', ['session' => (string) Str::uuid()])->assertNotFound();

    $mails = Queue::pushed(SendPlainMail::class);
    expect($mails)->toHaveCount(1)
        ->and($mails->first()->to)->toBe('ventas@kipucontrol.com')
        ->and($mails->first()->body)->toContain('¿Tienen app para guías?')->toContain(kipuSession($token)->code)
        ->and(kipuSession($token)->handoff_notified_at)->not->toBeNull();
});

it('ChatHandoff: sin correo comercial avisa a los Super Admin activos', function () {
    $admins = DB::connection('pgsql_platform')->table('platform_users')->where('status', 'activo')->where(fn ($q) => $q->whereNull('role')->orWhere('role', 'super_admin'))->pluck('email')->sort()->values()->all();

    expect(collect(ChatHandoff::recipients(app(LandingChatSettings::class)))->pluck('email')->sort()->values()->all())->toBe($admins)->and($admins)->not->toBeEmpty();
});

it('el lead del chat se enlaza a la conversación, usa la transcripción del servidor y avisa a ventas', function () {
    Queue::fake([SendPlainMail::class]);
    kipuChatOn(['sales_email' => 'ventas@kipucontrol.com']);
    $token = (string) Str::uuid();
    $this->postJson('/api/v1/public/landing/chat', kipuAsk('Quiero una demo', $token))->assertOk();
    $body = ['full_name' => 'Rosa Mamani', 'email' => 'rosa.chat@viajesaltiplano.pe', 'company' => 'Viajes Altiplano', 'business_type' => 'Agencia de viajes minorista', 'team_size' => '6-15', 'intent' => 'demo', 'source' => 'chatbot', 'transcript' => 'texto del navegador', 'chat_session' => $token, 'consent' => true];

    $code = $this->postJson('/api/v1/public/sales-leads', $body, critical())->assertCreated()->json('data.code');

    expect(kipuSession($token)->lead_code)->toBe($code)
        ->and(DB::connection('pgsql_platform')->table('platform_demo_requests')->where('code', $code)->value('message'))->toContain('Visitante: Quiero una demo')->not->toContain('texto del navegador')
        ->and(Queue::pushed(SendPlainMail::class)->first()->subject)->toContain($code);
});

it('PurgeChatSessions borra las conversaciones más antiguas que la retención configurada', function () {
    kipuChatOn(['retention_days' => 30]);
    $old = (string) Str::uuid();
    $recent = (string) Str::uuid();
    $sessions = app(LandingChatSessions::class);
    $sessions->update($sessions->open($old, 'v', null), ['last_message_at' => now()->subDays(31)]);
    $sessions->open($recent, 'v', null);

    PurgeChatSessions::dispatchSync();

    expect(kipuSession($old))->toBeNull()->and(kipuSession($recent))->not->toBeNull();
});

it('con OpenAI envía solo la información publicada, oculta números de tarjeta y registra el consumo', function () {
    kipuChatOn();
    config(['integrations.drivers.landing_chat' => 'openai']);
    app(OpenAiSettings::class)->store(['price_in' => '0.25', 'price_out' => '2.00'], 'sk-proj-ClaveDePruebaKipu1234567890abcd', (string) DB::connection('pgsql_platform')->table('platform_users')->value('id'));
    Http::fake(['api.openai.com/v1/responses' => Http::response([
        'status' => 'completed',
        'model' => 'gpt-5-mini-2025-08-07',
        'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => json_encode(['answer' => 'Starter cuesta S/ 490 al mes, sin IGV.', 'intent' => 'precios', 'handoff' => false])]]]],
        'usage' => ['input_tokens' => 1000000, 'output_tokens' => 1000],
    ])]);
    $token = (string) Str::uuid();

    $data = $this->postJson('/api/v1/public/landing/chat', kipuAsk('Mi tarjeta es 4111 1111 1111 1111, ¿cuánto cuesta Starter?', $token))->assertOk()->json('data');

    expect($data)->toMatchArray(['answer' => 'Starter cuesta S/ 490 al mes, sin IGV.', 'intent' => 'precios', 'handoff' => false]);
    Http::assertSent(function (Request $request): bool {
        $body = json_encode($request->data(), JSON_UNESCAPED_UNICODE);

        return str_ends_with($request->url(), '/responses') && str_contains($body, 'Professional') && str_contains($body, '[número omitido]') && ! str_contains($body, '4111');
    });

    $session = kipuSession($token);
    expect($session->tokens_in)->toBe(1000000)->and($session->tokens_out)->toBe(1000)->and((string) $session->cost_usd)->toBe('0.2520')->and($session->model)->toBe('gpt-5-mini-2025-08-07')
        ->and(json_encode(app(LandingChatSessions::class)->turns($session)))->not->toContain('4111');

    actingAsPlatform();
    $usage = $this->getJson('/api/v1/platform/landing/chat')->assertOk()->json('data.usage');
    expect($usage)->toMatchArray(['conversations' => 1, 'questions' => 1, 'tokens_in' => 1000000, 'tokens_out' => 1000, 'cost_usd' => '0.2520']);
});
