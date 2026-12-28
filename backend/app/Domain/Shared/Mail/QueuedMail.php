<?php

declare(strict_types=1);

namespace App\Domain\Shared\Mail;

use App\Domain\Integrations\Mail\AgencyMailbox;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;
use App\Jobs\SendPlainMail;
use Throwable;

final class QueuedMail
{
    public function send(string $to, ?string $name, string $subject, string $body, ?string $unsubscribe = null): void
    {
        $this->dispatch(new SendPlainMail($to, $name, $subject, $body, unsubscribe: $unsubscribe));
    }

    public function sendAsAgency(string $to, ?string $name, string $subject, string $body): bool
    {
        $mailbox = app(AgencyMailbox::class);
        $sender = $mailbox->connection();

        $this->dispatch(new SendPlainMail($to, $name, $subject, $body, $sender, $sender === null ? $mailbox->replyTo() : null, $sender === null ? $mailbox->agencyName() : null, agencyId: app(TenantContext::class)->id()));

        return true;
    }

    public function sendAsAgencyOf(Tenant|string $tenant, string $to, ?string $name, string $subject, string $body): bool
    {
        $context = app(TenantContext::class);
        $previous = $context->id();

        try {
            return app(TenantDatabase::class)->run($tenant instanceof Tenant ? (string) $tenant->getKey() : $tenant, function () use ($tenant, $context, $to, $name, $subject, $body): bool {
                if ($tenant instanceof Tenant) {
                    $context->set($tenant);
                }

                return $this->sendAsAgency($to, $name, $subject, $body);
            });
        } finally {
            $previous === null ? $context->clear() : $context->set($previous);
        }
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
