<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use App\Domain\Integrations\Mail\AgencyMailbox;
use App\Jobs\SendPlainMail;
use Illuminate\Support\Carbon;
use Throwable;

final class LockoutNotice
{
    public function __construct(private readonly LockoutPolicy $policy) {}

    public function send(string $email, ?string $name, int $minutes, bool $agency): void
    {
        if (! $this->policy->platform()['notify'] || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        $subject = 'Tu cuenta quedó bloqueada por intentos fallidos';
        $body = implode("\n\n", [
            'Hola'.($name ? ' '.$name : '').',',
            'Hubo varios intentos fallidos de entrar a tu cuenta, así que la bloqueamos por '.$minutes.' minutos ('.Carbon::now('America/Lima')->format('d/m/Y H:i').', hora de Lima).',
            'Si fuiste tú, espera ese tiempo y vuelve a intentarlo, o usa «Olvidé mi contraseña».',
            'Si no fuiste tú, cambia tu contraseña en cuanto puedas y avisa a quien administra tu cuenta.',
        ]);

        $mailbox = app(AgencyMailbox::class);
        $sender = $agency ? $mailbox->connection() : null;
        $job = $agency && $sender === null
            ? new SendPlainMail($email, $name, $subject, $body, null, $mailbox->replyTo(), $mailbox->agencyName())
            : new SendPlainMail($email, $name, $subject, $body, $sender);

        try {
            dispatch($job)->beforeCommit();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
