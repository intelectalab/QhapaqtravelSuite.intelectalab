<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Mail;

use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\MailSenderName;
use App\Domain\Platform\Support\OutgoingMail;
use App\Domain\Platform\Support\ProductName;
use Illuminate\Mail\MailManager;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class PlatformMailTransport implements TransportInterface
{
    public function __construct(
        private readonly OutgoingMail $settings,
        private readonly SmtpConnector $smtp,
        private readonly MailManager $mail,
        private readonly string $fallback,
        private readonly ?MailSenderName $sender = null,
    ) {}

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $connection = $this->settings->connection();
        $redirect = $this->settings->redirect();

        if ($connection === null && IntegrationReadiness::enforced()) {
            throw new TransportException(ProductName::text('El correo de {producto} no está configurado en la consola (Integraciones › Correo de salida): el mensaje no se envió.'));
        }

        $agency = $message instanceof Email ? MailSenderName::agencyOf($message) : null;
        $agencyId = $message instanceof Email ? MailFrame::agencyIdOf($message) : null;

        if ($connection === null || ($redirect !== null && ($redirect['to'] === null || ! $message instanceof Email))) {
            if ($agency !== null && ($from = $message->getFrom()[0] ?? null) !== null) {
                $message->from(new Address($from->getAddress(), $this->senderName($from->getName() === (string) config('mail.from.name') ? '' : $from->getName(), $agency)));
            }

            return $this->mail->mailer($this->fallback)->getSymfonyTransport()->send($message, $envelope);
        }

        if ($message instanceof Email) {
            MailHeaders::apply($message);
            $agency === null ? MailFrame::platform($message) : MailFrame::agency($message, $agency, $agencyId);
            $message->from(new Address($connection['from_address'], $this->senderName($connection['from_name'], $agency)));

            if ($redirect !== null) {
                $this->redirectTo($message, (string) $redirect['to']);
            }

            $envelope = Envelope::create($message);
        }

        return $this->smtp->make($connection)->send($message, $envelope);
    }

    private function senderName(string $platform, ?string $agency): string
    {
        $sender = $this->sender ?? app(MailSenderName::class);

        return $sender->name($sender->mode(), $platform, $agency);
    }

    private function redirectTo(Email $message, string $to): void
    {
        $original = implode(', ', array_map(fn (Address $address): string => $address->getAddress(), [...$message->getTo(), ...$message->getCc(), ...$message->getBcc()]));
        $headers = $message->getHeaders();
        $headers->remove('Cc');
        $headers->remove('Bcc');
        $headers->remove('X-Original-To');
        $headers->addTextHeader('X-Original-To', $original);
        $message->to($to)->subject("[Para {$original}] ".(string) $message->getSubject());
    }

    public function __toString(): string
    {
        return 'platform';
    }
}
