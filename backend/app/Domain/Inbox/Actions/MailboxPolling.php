<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Support\AgencyInbox;
use App\Domain\Inbox\Support\InboundPayloads;
use App\Domain\Integrations\Contracts\MailboxReader;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

final class MailboxPolling
{
    public const BATCH = 50;

    public function __construct(
        private readonly AgencyInbox $inbox,
        private readonly MailboxReader $reader,
        private readonly InboundPayloads $payloads,
        private readonly InboundMessages $messages,
    ) {}

    public function poll(): array
    {
        $connection = $this->inbox->enabled() ? $this->inbox->connection() : null;

        if ($connection === null) {
            return ['skipped' => true, 'read' => 0, 'received' => 0, 'duplicates' => 0];
        }

        $account = self::account($connection['address']);

        if ($account === null) {
            return $this->failed('La Bandeja no tiene un canal de correo con el buzón '.$connection['address'].'. Revísalo en Bandeja › Canales.');
        }

        $state = $this->inbox->state();
        $since = Carbon::now('America/Lima')->subDays($this->inbox->firstDays())->toDateString();

        try {
            $result = $this->reader->fetch($connection, (int) ($state['last_uid'] ?? 0), isset($state['uidvalidity']) ? (int) $state['uidvalidity'] : null, $since, self::BATCH);
        } catch (Throwable $exception) {
            report($exception);

            return $this->failed(mb_substr($exception->getMessage(), 0, 240) ?: 'No pudimos leer el buzón.');
        }

        $last = (int) ($result['uidvalidity'] ?? null) === (int) ($state['uidvalidity'] ?? 0) ? (int) ($state['last_uid'] ?? 0) : 0;
        $received = 0;
        $duplicates = 0;

        foreach ($result['messages'] as $raw) {
            $last = max($last, (int) $raw['uid']);

            if (mb_strtolower((string) ($this->payloads->recipients([(string) $raw['from']])[0] ?? '')) === $connection['address']) {
                continue;
            }

            $outcome = DB::transaction(fn () => $this->messages->receive('email', (string) $account, $this->payloads->email($raw)));
            $outcome['duplicate'] ? $duplicates++ : $received++;
        }

        $this->inbox->remember([
            'last_uid' => $last,
            'uidvalidity' => $result['uidvalidity'] ?? null,
            'checked_at' => now()->toIso8601String(),
            'last_status' => 'ok',
            'last_error' => null,
            'received_total' => (int) ($state['received_total'] ?? 0) + $received,
            ...($received > 0 ? ['last_received_at' => now()->toIso8601String()] : []),
        ]);

        return ['skipped' => false, 'read' => count($result['messages']), 'received' => $received, 'duplicates' => $duplicates];
    }

    public static function account(string $address): ?string
    {
        $id = DB::table('collab_channel_accounts')->where('channel', 'email')->whereRaw('lower(mailbox) = ?', [mb_strtolower($address)])->where('status', '<>', 'inactivo')->value('id');

        return $id === null ? null : (string) $id;
    }

    private function failed(string $message): array
    {
        $this->inbox->remember(['checked_at' => now()->toIso8601String(), 'last_status' => 'error', 'last_error' => $message]);

        return ['skipped' => false, 'read' => 0, 'received' => 0, 'duplicates' => 0, 'error' => $message];
    }
}
