<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Admin\Support\AdapterRetryPolicy;
use App\Domain\Admin\Support\IntegrationErrors;
use App\Domain\Inbox\Actions\ConversationAttachments;
use App\Domain\Inbox\Support\MessageCipher;
use App\Domain\Inbox\Support\WhatsappAccounts;
use App\Domain\Integrations\Adapters\MetaWhatsappChannel;
use App\Domain\Integrations\Contracts\MessagingChannel;
use App\Domain\Integrations\Contracts\WhatsappMedia;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Data\OutboundMessage;
use App\Domain\Platform\Support\UsageMeter;
use App\Domain\Shared\Tenancy\Jobs\RestoreTenantContext;
use App\Domain\Shared\Tenancy\Jobs\TenantAware;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class SendInboxReply implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAware;

    public const CHANNELS = ['whatsapp', 'email'];

    public int $tries = AdapterRetryPolicy::TRIES;

    public int $timeout = AdapterRetryPolicy::TIMEOUT_SECONDS;

    public array $delays = [];

    public function __construct(public readonly string $messageId)
    {
        $this->onQueue('notifications');
        $policy = AdapterRetryPolicy::for('whatsapp');
        [$this->tries, $this->delays, $this->timeout] = [$policy['tries'], $policy['backoff'], $policy['timeout']];
    }

    public function backoff(): array
    {
        return $this->delays !== [] ? $this->delays : AdapterRetryPolicy::delays();
    }

    public function middleware(): array
    {
        return [new RestoreTenantContext];
    }

    public function handle(MessagingChannel $channel, WhatsappAccounts $accounts, WhatsappMedia $media): void
    {
        $message = DB::table('collab_messages as m')->join('collab_conversations as c', 'c.id', '=', 'm.conversation_id')
            ->where('m.id', $this->messageId)
            ->first(['m.id', 'm.channel', 'm.body', 'm.delivery_status', 'm.template_id', 'c.code', 'c.subject', 'c.contact_phone', 'c.contact_email', 'c.last_inbound_at']);

        if ($message === null || $message->delivery_status !== 'encolado' || ! in_array($message->channel, self::CHANNELS, true)) {
            return;
        }

        $whatsapp = $message->channel === 'whatsapp';
        $to = (string) ($whatsapp ? $message->contact_phone : $message->contact_email);

        if (trim($to) === '') {
            $this->finish('fallido', null, $whatsapp ? 'La conversación no tiene el número del cliente.' : 'La conversación no tiene el correo del cliente.');

            return;
        }

        $body = MessageCipher::open($message->body);
        $files = $whatsapp ? DB::table('collab_message_attachments')->where('message_id', $message->id)->where('scan_status', 'limpio')->orderBy('created_at')->orderBy('id')->get(['file_name', 'mime', 'storage_path']) : collect();
        $result = match (true) {
            $files->isNotEmpty() => $this->withMedia($channel, $media, $accounts->sender(), $to, $body, $files),
            $whatsapp => $channel->send(new OutboundMessage('whatsapp', $to, null, $body, $this->template($message), [], 'es', $accounts->sender())),
            default => $channel->send(new OutboundMessage('email', $to, 'Re: '.(MessageCipher::open($message->subject) ?: 'Tu consulta'), $body)),
        };

        if ($result->ok) {
            $this->finish('enviado', $result->externalId, null);
            IntegrationErrors::resolve($this->tenantId, 'integration', (string) $message->code);

            if ($whatsapp && $this->tenantId !== null) {
                UsageMeter::record((string) $this->tenantId, 'whatsapp_month');
            }

            return;
        }

        if ($result->errorClass === 'transitorio' || $result->errorClass === 'cuota') {
            DB::table('collab_messages')->where('id', $this->messageId)->update(['failure_reason' => mb_substr((string) $result->message, 0, 500)]);

            throw new RuntimeException((string) $result->message);
        }

        $this->finish('fallido', null, (string) $result->message);
        IntegrationErrors::record($this->tenantId, 'integration', (string) $message->code, ($whatsapp ? 'WhatsApp · ' : 'Correo · ').$message->code, (string) $result->message, 1, 1, true);
    }

    public function failed(Throwable $e): void
    {
        if ($this->tenantId === null) {
            return;
        }

        app(TenantDatabase::class)->run($this->tenantId, function () use ($e): void {
            DB::table('collab_messages')->where('id', $this->messageId)->where('delivery_status', 'encolado')
                ->update(['delivery_status' => 'fallido', 'failure_reason' => mb_substr(IntegrationErrors::describe($e), 0, 500)]);
        });
    }

    private function withMedia(MessagingChannel $channel, WhatsappMedia $media, ?array $sender, string $to, string $body, Collection $files): AdapterResult
    {
        $caption = trim($body);
        $inCaption = $caption !== '' && mb_strlen($caption) <= MetaWhatsappChannel::CAPTION_LIMIT;
        $first = null;

        if ($caption !== '' && ! $inCaption) {
            $text = $channel->send(new OutboundMessage('whatsapp', $to, null, $caption, null, [], 'es', $sender));

            if (! $text->ok) {
                return $text;
            }

            $first = $text->externalId;
        }

        $disk = Storage::disk((string) config('filesystems.default'));

        foreach ($files->values() as $index => $file) {
            if ($file->storage_path === null || ! $disk->exists((string) $file->storage_path)) {
                return AdapterResult::permanent('Un adjunto ya no está en el almacenamiento: vuelve a adjuntarlo.');
            }

            $name = MessageCipher::open($file->file_name) ?: 'adjunto';
            $mime = (string) $file->mime;
            $uploaded = $media->upload($sender, MessageCipher::openFile((string) $disk->get((string) $file->storage_path)), $mime, $name);

            if (! $uploaded->ok || $uploaded->externalId === null) {
                return $uploaded->ok ? AdapterResult::transient('Meta no devolvió el identificador del archivo.') : $uploaded;
            }

            $type = ConversationAttachments::whatsappType($mime);
            $sent = $channel->send(new OutboundMessage('whatsapp', $to, null, null, null, [], 'es', $sender, null, [
                'type' => $type,
                'id' => $uploaded->externalId,
                'caption' => $index === 0 && $inCaption ? $caption : null,
                'filename' => $type === 'document' ? $name : null,
            ]));

            if (! $sent->ok) {
                return $sent;
            }

            $first ??= $sent->externalId;
        }

        return AdapterResult::success('enviado', $first);
    }

    private function template(object $message): ?string
    {
        if ($message->template_id === null || ($message->last_inbound_at !== null && now()->subDay()->lte($message->last_inbound_at))) {
            return null;
        }

        $code = DB::table('collab_reply_templates')->where('id', $message->template_id)->value('code');

        return $code === null ? null : DB::table('collab_whatsapp_templates')->where('status', 'aprobada')->where('name', $code)->value('name');
    }

    private function finish(string $status, ?string $externalId, ?string $reason): void
    {
        DB::table('collab_messages')->where('id', $this->messageId)->update([
            'delivery_status' => $status,
            'external_message_id' => $externalId,
            'failure_reason' => $reason === null ? null : mb_substr($reason, 0, 500),
        ]);
    }
}
