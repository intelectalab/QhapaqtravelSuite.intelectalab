<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Jobs;

use App\Domain\Inbox\Actions\ConversationAttachments;
use App\Domain\Inbox\Support\AttachmentAudit;
use App\Domain\Inbox\Support\MessageCipher;
use App\Domain\Inbox\Support\WhatsappAccounts;
use App\Domain\Integrations\Contracts\WhatsappMedia;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class FetchWhatsappMedia implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly string $messageId,
        public readonly string $tenantId,
        public readonly string $accountId,
        public readonly array $media,
    ) {
        $this->onQueue('integrations');
    }

    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(TenantDatabase $database, WhatsappMedia $gateway, WhatsappAccounts $accounts, ConversationAttachments $attachments, AuditLogger $audit): void
    {
        $retry = $database->run($this->tenantId, fn (): ?string => $this->fetch($gateway, $accounts, $attachments, $audit));

        if ($retry !== null) {
            throw new RuntimeException($retry);
        }
    }

    private function fetch(WhatsappMedia $gateway, WhatsappAccounts $accounts, ConversationAttachments $attachments, AuditLogger $audit): ?string
    {
        $message = DB::table('collab_messages as m')->join('collab_conversations as c', 'c.id', '=', 'm.conversation_id')
            ->where('m.id', $this->messageId)->first(['m.id', 'm.conversation_id', 'm.channel', 'c.code']);
        $mediaId = (string) ($this->media['id'] ?? '');
        $flag = "inbox:wa-media:{$this->tenantId}:{$mediaId}";

        if ($message === null || $mediaId === '' || Cache::has($flag)) {
            return null;
        }

        $name = trim((string) ($this->media['file_name'] ?? '')) ?: 'archivo-del-cliente';
        $account = DB::table('collab_channel_accounts')->where('id', $this->accountId)->first();
        $result = $gateway->download($accounts->sender($account), $mediaId);

        if (! $result->ok) {
            if ($result->errorClass === 'transitorio' && $this->attempts() < $this->tries) {
                return (string) $result->message;
            }

            $this->note($message, "No pudimos traer el archivo {$name} que envió el cliente: {$result->message} Pídele que lo reenvíe.");

            return null;
        }

        $mime = ConversationAttachments::baseMime((string) (($result->payload['mime'] ?? '') ?: ($this->media['mime'] ?? '')));

        try {
            $stored = $attachments->storeInbound((string) ($result->payload['contents'] ?? ''), $name, $mime, (string) $message->code);
        } catch (ApiException $refused) {
            if ($refused->ruleCode === 'FILE_SCAN_UNAVAILABLE' && $this->attempts() < $this->tries) {
                return (string) $refused->getMessage();
            }

            $this->note($message, $refused->ruleCode === 'FILE_INFECTED'
                ? "Bloqueamos el archivo {$name} que envió el cliente: no pasó la revisión antivirus y no se guardó."
                : "El archivo {$name} que envió el cliente no se guardó: {$refused->getMessage()}");
            Cache::put($flag, true, now()->addDays(2));

            return null;
        }

        DB::table('collab_message_attachments')->insert([
            'id' => (string) Str::uuid7(),
            'message_id' => $message->id,
            'file_name' => MessageCipher::sealLabel((string) $stored['file_name'], 'file_name'),
            'mime' => $stored['mime'],
            'size_bytes' => $stored['size'],
            'storage_path' => $stored['path'],
            'sha256' => $stored['sha256'],
            'scan_status' => 'limpio',
        ]);
        $audit->logOutsideTransaction('Conversación', (string) $message->code, 'adjuntar', null, AttachmentAudit::summary([(string) $stored['file_name']]).' · recibido por WhatsApp');
        Cache::put($flag, true, now()->addDays(2));

        return null;
    }

    private function note(object $message, string $text): void
    {
        DB::table('collab_messages')->insert([
            'id' => (string) Str::uuid7(),
            'conversation_id' => $message->conversation_id,
            'channel' => $message->channel,
            'direction' => 'system',
            'body' => MessageCipher::seal($text),
            'sent_at' => now(),
        ]);
    }
}
