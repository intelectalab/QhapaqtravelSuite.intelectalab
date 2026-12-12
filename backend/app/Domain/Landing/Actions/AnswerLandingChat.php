<?php

declare(strict_types=1);

namespace App\Domain\Landing\Actions;

use App\Domain\Integrations\Contracts\LandingChat;
use App\Domain\Landing\Support\LandingChatKnowledge;
use App\Domain\Landing\Support\LandingChatSessions;
use App\Domain\Landing\Support\LandingChatSettings;
use App\Domain\Landing\Support\Visitor;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use App\Jobs\ChatHandoff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

final class AnswerLandingChat
{
    public const LIMIT_CODE = 'LND-15';

    public function __construct(
        private readonly LandingChatSettings $settings,
        private readonly LandingChatKnowledge $knowledge,
        private readonly LandingChatSessions $sessions,
        private readonly LandingChat $chat,
    ) {}

    public static function redact(string $text): string
    {
        return (string) preg_replace('/(?<!\d)(?:\d[ .-]?){12,18}\d(?!\d)/', '[número omitido]', $text);
    }

    public function __invoke(Request $request): array
    {
        $this->ensureAvailable();
        $values = $this->settings->values();
        $data = Validator::make($request->all(), [
            'session' => ['required', 'uuid'],
            'text' => ['required', 'string', 'max:1500'],
            'page' => ['nullable', 'string', 'max:120', 'regex:/^\/[A-Za-z0-9\/_-]*$/'],
            'website' => ['nullable', 'string', 'max:0'],
        ], [
            'session.*' => 'No pudimos identificar la conversación. Recarga la página.',
            'text.required' => 'Escribe tu pregunta.',
            'text.*' => 'Escribe una pregunta de hasta '.LandingChatSettings::MESSAGE_MAX.' caracteres.',
            'page.*' => 'Página no reconocida.',
            'website.max' => 'No pudimos procesar tu mensaje.',
        ])->validate();

        $question = self::redact(trim((string) $data['text']));
        if ($question === '' || mb_strlen($question) > LandingChatSettings::MESSAGE_MAX) {
            throw ApiException::unprocessable(self::LIMIT_CODE, 'Escribe una pregunta de hasta '.LandingChatSettings::MESSAGE_MAX.' caracteres.');
        }

        $session = $this->sessions->open((string) $data['session'], Visitor::fingerprint($request), $data['page'] ?? null);
        if ((int) $session->questions >= $values['max_messages']) {
            throw ApiException::unprocessable(self::LIMIT_CODE, 'Llegaste al límite de preguntas de esta conversación. Deja tus datos y el equipo comercial te escribe.', ['limit' => $values['max_messages']]);
        }

        $key = 'landing-chat:'.Visitor::ipHash($request);
        if (RateLimiter::tooManyAttempts($key, $values['per_ip_hour'])) {
            throw new ApiException(429, 'TOO_MANY_REQUESTS', self::LIMIT_CODE, 'Hiciste muchas preguntas seguidas. Inténtalo de nuevo en un rato o deja tus datos para que te escribamos.', [], ['retry_after' => RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 3600);

        $conversation = [['role' => 'assistant', 'text' => $values['welcome']], ...array_map(fn (array $turn): array => ['role' => (string) $turn['role'], 'text' => (string) $turn['text']], $this->sessions->turns($session)), ['role' => 'user', 'text' => $question]];
        $reply = $this->chat->reply($conversation, $this->knowledge->get());
        $at = now()->toIso8601String();
        $this->sessions->append($session, [
            ['role' => 'user', 'text' => $question, 'at' => $at],
            ['role' => 'assistant', 'text' => $reply['answer'], 'intent' => $reply['intent'], 'handoff' => $reply['handoff'], 'at' => $at],
        ], $reply);

        return [
            'answer' => $reply['answer'],
            'intent' => $reply['intent'],
            'handoff' => $reply['handoff'],
            'remaining' => max(0, $values['max_messages'] - (int) $session->questions - 1),
        ];
    }

    public function handoff(Request $request): array
    {
        $this->ensureAvailable();
        $data = Validator::make($request->all(), ['session' => ['required', 'uuid']], ['session.*' => 'No pudimos identificar la conversación. Recarga la página.'])->validate();
        $session = $this->sessions->find((string) $data['session']) ?? throw ApiException::notFound('La conversación no existe o ya venció.');
        $first = $session->handoff_requested_at === null;

        if ($first) {
            $this->sessions->update($session, ['handoff_requested_at' => now()]);
            ChatHandoff::dispatch((string) $session->id, ChatHandoff::PERSON)->afterCommit();
        }

        return ['notified' => $first, 'code' => (string) $session->code];
    }

    private function ensureAvailable(): void
    {
        if (! $this->settings->available()) {
            throw ApiException::conflict(LandingChatSettings::UNAVAILABLE, ProductName::text(LandingChatSettings::UNAVAILABLE_MESSAGE));
        }
    }
}
