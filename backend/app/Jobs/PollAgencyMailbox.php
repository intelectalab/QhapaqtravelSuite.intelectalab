<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Inbox\Actions\MailboxPolling;

final class PollAgencyMailbox extends TenantJob
{
    public const QUEUE = 'integrations';

    public int $tries = 1;

    protected function run(): string
    {
        $result = app(MailboxPolling::class)->poll();

        if ($result['skipped']) {
            return 'La agencia no lee su buzón por IMAP';
        }

        if (isset($result['error'])) {
            $this->runWarning = $result['error'];

            return 'No se pudo leer el buzón';
        }

        return $result['received'] === 0 ? 'Sin correos nuevos' : self::plural($result['received'], 'correo nuevo en la bandeja', 'correos nuevos en la bandeja');
    }
}
