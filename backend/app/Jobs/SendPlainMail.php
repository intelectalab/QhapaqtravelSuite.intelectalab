<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Integrations\Mail\AgencyMailer;
use App\Domain\Integrations\Mail\MailFrame;
use App\Domain\Integrations\Mail\MailHeaders;
use App\Domain\Marketing\Support\CampaignTracking;
use App\Domain\Platform\Support\MailSenderName;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Message;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

final class SendPlainMail implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    public function __construct(
        public readonly string $to,
        public readonly ?string $name,
        public readonly string $subject,
        public readonly string $body,
        public readonly ?array $sender = null,
        public readonly ?string $replyTo = null,
        public readonly ?string $agencyName = null,
        public readonly ?string $unsubscribe = null,
        public readonly ?string $agencyId = null,
    ) {
        $this->onQueue('notifications');
    }

    public function backoff(): array
    {
        return [60, 120, 240, 480, 960];
    }

    public function handle(AgencyMailer $agency): void
    {
        if ($this->sender !== null) {
            $agency->deliver($this->sender, $this->to, $this->name, $this->subject, $this->body, agencyId: $this->agencyId);

            return;
        }

        Mail::raw($this->body, function (Message $message): void {
            $message->to($this->to, $this->name)->subject($this->subject);

            if ($this->unsubscribe !== null) {
                $message->getSymfonyMessage()->html(CampaignTracking::labelUnsubscribe(CampaignTracking::html($this->body), $this->unsubscribe));
                MailHeaders::apply($message->getSymfonyMessage(), $this->unsubscribe);
            }

            if ($this->replyTo !== null) {
                $message->replyTo($this->replyTo);
            }

            if ($this->agencyName !== null && trim($this->agencyName) !== '') {
                $message->getSymfonyMessage()->getHeaders()->addTextHeader(MailSenderName::HEADER, trim($this->agencyName));

                if ($this->agencyId !== null) {
                    $message->getSymfonyMessage()->getHeaders()->addTextHeader(MailFrame::HEADER, $this->agencyId);
                }
            }
        });
    }
}
