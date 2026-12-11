<?php

declare(strict_types=1);

namespace App\Domain\Shared\Mail;

use App\Domain\Integrations\Mail\AgencyMailbox;
use App\Jobs\SendPlainMail;
use Throwable;

final class QueuedMail
{
    public function send(string $to, ?string $name, string $subject, string $body): void
    {
        $this->dispatch(new SendPlainMail($to, $name, $subject, $body));
    }

    public function sendAsAgency(string $to, ?string $name, string $subject, string $body): bool
    {
        $mailbox = app(AgencyMailbox::class);
        $sender = $mailbox->connection();

        $this->dispatch(new SendPlainMail($to, $name, $subject, $body, $sender, $sender === null ? $mailbox->replyTo() : null, $sender === null ? $mailbox->agencyName() : null));

        return true;
    }

    private function dispatch(SendPlainMail $job): void
    {
        try {
            dispatch($job)->afterCommit();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
