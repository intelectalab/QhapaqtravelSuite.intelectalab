<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\OpenAiSettings;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Platform\Support\ProductName;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final class LandingChatSettings
{
    public const KEY = 'landing_chat';

    public const UNAVAILABLE = 'LANDING_CHAT_UNAVAILABLE';

    public const UNAVAILABLE_MESSAGE = '{asistente} no está disponible en este momento. Escríbenos desde el formulario de contacto.';

    public const DEFAULTS = [
        'enabled' => false,
        'welcome' => 'Hola, soy {asistente}. Te cuento cómo {producto} ordena las ventas, la operación y los cobros de tu agencia, y qué plan te conviene.',
        'max_messages' => 12,
        'per_ip_hour' => 40,
        'whatsapp' => null,
        'sales_email' => null,
        'retention_days' => 90,
    ];

    public const LIMITS = ['max_messages' => [4, 40], 'per_ip_hour' => [10, 300], 'retention_days' => [30, 365]];

    public const OPENS = 9;

    public const CLOSES = 19;

    public const TIMEZONE = 'America/Lima';

    public const HOURS_LABEL = 'Lunes a viernes de 9:00 a 19:00 (hora de Lima)';

    public const MESSAGE_MAX = 600;

    public function __construct(private readonly OpenAiSettings $openAi, private readonly LandingChatSessions $sessions) {}

    public function values(): array
    {
        $raw = PlatformSettings::read(self::KEY);

        return [
            'enabled' => ($raw['enabled'] ?? false) === true,
            'welcome' => ProductName::text(trim((string) ($raw['welcome'] ?? '')) ?: self::DEFAULTS['welcome']),
            'max_messages' => (int) ($raw['max_messages'] ?? self::DEFAULTS['max_messages']),
            'per_ip_hour' => (int) ($raw['per_ip_hour'] ?? self::DEFAULTS['per_ip_hour']),
            'whatsapp' => filled($raw['whatsapp'] ?? null) ? (string) $raw['whatsapp'] : null,
            'sales_email' => filled($raw['sales_email'] ?? null) ? (string) $raw['sales_email'] : null,
            'retention_days' => (int) ($raw['retention_days'] ?? self::DEFAULTS['retention_days']),
        ];
    }

    public function aiReady(): bool
    {
        return match ((string) config('integrations.drivers.landing_chat', 'fake')) {
            'openai' => $this->openAi->ready(),
            'fake' => ! IntegrationReadiness::enforced(),
            default => false,
        };
    }

    public function available(): bool
    {
        return $this->values()['enabled'] && $this->aiReady();
    }

    public function open(?CarbonInterface $at = null): bool
    {
        $local = Carbon::instance($at ?? now())->setTimezone(self::TIMEZONE);

        return $local->isWeekday() && $local->hour >= self::OPENS && $local->hour < self::CLOSES;
    }

    public function public(): array
    {
        if (! $this->available()) {
            return ['available' => false];
        }

        $values = $this->values();
        $open = $this->open();

        return [
            'available' => true,
            'welcome' => $values['welcome'],
            'max_messages' => $values['max_messages'],
            'message_max' => self::MESSAGE_MAX,
            'handoff' => [
                'open_now' => $open,
                'hours' => self::HOURS_LABEL,
                'whatsapp' => $open ? $values['whatsapp'] : null,
                'response_time' => 'menos de 2 horas hábiles',
            ],
            'privacy_href' => '/software/legal/privacidad',
        ];
    }

    public function summary(): array
    {
        $values = $this->values();
        $ready = $this->aiReady();
        $raw = PlatformSettings::read(self::KEY);

        return [
            ...$values,
            'ai_ready' => $ready,
            'ai_status' => $this->openAi->summary()['status'],
            'status' => ! $values['enabled'] ? 'apagado' : ($ready ? 'activo' : 'sin_ia'),
            'hours' => self::HOURS_LABEL,
            'limits' => self::LIMITS,
            'defaults' => [...self::DEFAULTS, 'welcome' => ProductName::text(self::DEFAULTS['welcome'])],
            'updated_at' => $raw['updated_at'] ?? null,
            'usage' => $this->sessions->usage(),
        ];
    }

    public function store(array $values, string $actorId): void
    {
        PlatformSettings::write(self::KEY, [...PlatformSettings::read(self::KEY), ...$values, 'updated_at' => now()->toIso8601String()], $actorId);
    }
}
