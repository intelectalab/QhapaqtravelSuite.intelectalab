<?php

declare(strict_types=1);

namespace App\Domain\Landing\Actions;

use App\Domain\Landing\Support\LandingChatKnowledge;
use App\Domain\Landing\Support\LandingChatSettings;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class UpdateLandingChat
{
    public const ENTITY = 'Chatbot de la landing';

    private const LABELS = [
        'enabled' => 'Chatbot encendido',
        'welcome' => 'Mensaje de bienvenida',
        'max_messages' => 'Preguntas por conversación',
        'per_ip_hour' => 'Preguntas por hora por IP',
        'whatsapp' => 'WhatsApp del equipo comercial',
        'sales_email' => 'Correo del equipo comercial',
        'retention_days' => 'Días que se guardan las conversaciones',
    ];

    public function __construct(private readonly LandingChatSettings $settings, private readonly PlatformSession $session) {}

    public function update(array $data, PlatformUser $actor): array
    {
        $before = $this->settings->values();
        $after = [
            'enabled' => (bool) $data['enabled'],
            'welcome' => trim((string) $data['welcome']),
            'max_messages' => (int) $data['max_messages'],
            'per_ip_hour' => (int) $data['per_ip_hour'],
            'whatsapp' => filled($data['whatsapp'] ?? null) ? preg_replace('/\D/', '', (string) $data['whatsapp']) : null,
            'sales_email' => filled($data['sales_email'] ?? null) ? mb_strtolower(trim((string) $data['sales_email'])) : null,
            'retention_days' => (int) ($data['retention_days'] ?? $before['retention_days']),
        ];

        if ($after['enabled'] && ! $this->settings->aiReady()) {
            throw ApiException::unprocessable('CFG-CHAT-01', ProductName::text('Para encender a {asistente} primero guarda y prueba la clave de OpenAI en Integraciones › Inteligencia artificial.'));
        }

        $changes = array_filter(array_map(fn (string $field): ?array => $before[$field] === $after[$field] ? null : [$this->text($field, $before[$field]), $this->text($field, $after[$field])], array_combine(array_keys(self::LABELS), array_keys(self::LABELS))), fn (?array $change): bool => $change !== null);

        if ($changes === []) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($after, $changes, $actor): void {
            $this->settings->store($after, (string) $actor->getKey());
            foreach ($changes as $field => [$old, $new]) {
                $this->session->log(self::ENTITY, self::LABELS[$field], 'actualizar', $old, $new, $actor);
            }
        });
        Cache::forget(LandingChatKnowledge::CACHE_KEY);

        return $this->settings->summary();
    }

    private function text(string $field, mixed $value): ?string
    {
        return match (true) {
            $field === 'enabled' => $value ? 'encendido' : 'apagado',
            $value === null || $value === '' => null,
            $field === 'welcome' => mb_substr((string) $value, 0, 200),
            default => (string) $value,
        };
    }
}
