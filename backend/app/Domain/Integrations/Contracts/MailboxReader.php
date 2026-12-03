<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\Mail\ImapMailboxReader;
use Illuminate\Container\Attributes\Bind;

#[Bind(ImapMailboxReader::class)]
interface MailboxReader
{
    public function problem(array $connection): ?string;

    public function fetch(array $connection, int $afterUid, ?int $uidValidity, string $since, int $limit): array;
}
