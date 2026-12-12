<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Mail;

use App\Domain\Integrations\Contracts\MessagingChannel;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Data\OutboundMessage;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\MailSenderName;
use App\Domain\Platform\Support\NotificationThrottler;
use App\Domain\Platform\Support\ProductName;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class RoutedMessagingChannel implements MessagingChannel
{
    public function __construct(
        private readonly MessagingChannel $channels,
        private readonly AgencyMailbox $mailbox,
        private readonly AgencyMailer $mailer,
        private readonly SmtpConnector $smtp,
        private readonly ?NotificationThrottler $throttler = null,
    ) {}

    public function send(OutboundMessage $message): AdapterResult
    {
        if (($reason = ($this->throttler ?? app(NotificationThrottler::class))->reason($message->channel)) !== null) {
            return new AdapterResult(false, 'diferido', null, 'cuota', $reason, ['code' => NotificationThrottler::CODE]);
        }

        if (mb_strtolower($message->channel) !== 'email') {
            return $this->channels->send($message);
        }

        $connection = $this->mailbox->connection();

        if ($connection === null) {
            return IntegrationReadiness::enforced() ? $this->viaPlatform($message) : $this->channels->send($message);
        }

        try {
            return AdapterResult::success('enviado', $this->mailer->deliver($connection, $message->to, null, (string) ($message->subject ?? ''), (string) ($message->body ?? ''), $message->html));
        } catch (Throwable $exception) {
            report($exception);

            return AdapterResult::transient($this->smtp->explain($exception, $connection));
        }
    }

    private function viaPlatform(OutboundMessage $message): AdapterResult
    {
        try {
            $replyTo = $this->mailbox->replyTo();
            $agency = $this->mailbox->agencyName();
            Mail::raw((string) ($message->body ?? ''), function (Message $mail) use ($message, $replyTo, $agency): void {
                $mail->to($message->to)->subject((string) ($message->subject ?? ''));

                if ($message->html !== null) {
                    $mail->getSymfonyMessage()->html($message->html);
                }

                if ($replyTo !== null) {
                    $mail->replyTo($replyTo);
                }

                if ($agency !== null) {
                    $mail->getSymfonyMessage()->getHeaders()->addTextHeader(MailSenderName::HEADER, $agency);
                }
            });

            return AdapterResult::success('enviado', null);
        } catch (Throwable $exception) {
            report($exception);

            return AdapterResult::transient(ProductName::text('No pudimos enviar el correo con la cuenta de {producto}.'));
        }
    }

    public function canSendFreeText(string $to): bool
    {
        return $this->channels->canSendFreeText($to);
    }

    public function healthcheck(): AdapterResult
    {
        return $this->channels->healthcheck();
    }
}
