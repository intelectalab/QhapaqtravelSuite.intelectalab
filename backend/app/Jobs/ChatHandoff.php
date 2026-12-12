<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Landing\Support\LandingChatSessions;
use App\Domain\Landing\Support\LandingChatSettings;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Mail\QueuedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;

final class ChatHandoff implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const PERSON = 'persona';

    public const LEAD = 'lead';

    public int $tries = 3;

    public function __construct(public readonly string $sessionId, public readonly string $reason)
    {
        $this->onQueue('notifications');
    }

    public static function recipients(LandingChatSettings $settings): array
    {
        $email = $settings->values()['sales_email'];

        if ($email !== null) {
            return [['email' => $email, 'name' => ProductName::text('Equipo comercial de {producto}')]];
        }

        return PlatformUser::query()->where('status', 'activo')->where(fn ($query) => $query->whereNull('role')->orWhere('role', PlatformUser::SUPER_ADMIN))->orderBy('email')->get(['name', 'email'])
            ->map(fn (PlatformUser $user): array => ['email' => (string) $user->email, 'name' => (string) $user->name])->all();
    }

    public function handle(LandingChatSessions $sessions, LandingChatSettings $settings, QueuedMail $mail): void
    {
        $session = $sessions->byId($this->sessionId);

        if ($session === null || ($this->reason === self::PERSON && $session->handoff_notified_at !== null)) {
            return;
        }

        $console = rtrim((string) config('app.frontend_url'), '/');
        $questions = array_values(array_filter($sessions->turns($session), fn (array $turn): bool => $turn['role'] === 'user'));
        $started = Carbon::parse($session->created_at)->setTimezone(LandingChatSettings::TIMEZONE)->locale('es')->isoFormat('D [de] MMMM [a las] HH:mm');
        $subject = $this->reason === self::LEAD
            ? ProductName::text("{asistente}: nuevo contacto comercial desde el chat ({$session->lead_code})")
            : ProductName::text('{asistente}: un visitante pide hablar con una persona');
        $body = implode("\n\n", array_filter([
            $this->reason === self::LEAD
                ? "Un visitante dejó sus datos desde el chat de kipucontrol.com. La solicitud {$session->lead_code} está en la consola: {$console}/plataforma/solicitudes"
                : 'Un visitante del chat de kipucontrol.com pidió hablar con una persona. Dentro del horario se le ofrece escribir por WhatsApp; fuera de él, dejar sus datos. Este es el contexto de su consulta.',
            "Conversación {$session->code}, iniciada el {$started}".($session->page ? " en {$session->page}" : '').'. Preguntas: '.count($questions).'.',
            $questions === [] ? null : "Lo que consultó:\n".implode("\n", array_map(fn (array $turn): string => '- '.mb_substr(preg_replace('/\s+/', ' ', (string) $turn['text']) ?? '', 0, 300), array_slice($questions, -8))),
            "Conversación completa:\n".$sessions->transcript($session, 4000),
            'Compromiso con el visitante: respuesta en menos de 2 horas hábiles ('.mb_strtolower(LandingChatSettings::HOURS_LABEL).').',
        ]));

        foreach (self::recipients($settings) as $recipient) {
            $mail->send($recipient['email'], $recipient['name'], $subject, $body);
        }

        $sessions->update($session, ['handoff_notified_at' => now()]);
    }
}
