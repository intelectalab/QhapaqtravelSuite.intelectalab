<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Inbox\Support\WhatsappAccounts;
use App\Domain\Integrations\Contracts\MessagingChannel;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Data\OutboundMessage;
use App\Domain\Integrations\Support\IntegrationCatalog;
use App\Domain\Platform\Support\WhatsappWebhook;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Throwable;

final class MetaWhatsappChannel implements MessagingChannel
{
    public const CAPTION_LIMIT = 1024;

    public const MEDIA_TYPES = ['image', 'document', 'audio', 'video'];

    private const TEXT_LIMIT = 4096;

    public function __construct(
        private readonly WhatsappAccounts $accounts,
        private readonly WhatsappWebhook $platform,
    ) {}

    public static function digits(string $phone): string
    {
        return (string) preg_replace('/\D+/', '', $phone);
    }

    public function send(OutboundMessage $message): AdapterResult
    {
        if (mb_strtolower($message->channel) !== 'whatsapp') {
            return AdapterResult::permanent("No hay un conector para enviar por {$message->channel}.");
        }

        $sender = $message->sender ?? $this->accounts->sender();

        if ($sender === null || blank($sender['access_token'] ?? null) || blank($sender['phone_number_id'] ?? null)) {
            return AdapterResult::permanent(IntegrationCatalog::missing('whatsapp'));
        }

        $to = self::digits($message->to);

        if (strlen($to) < 8 || strlen($to) > 15) {
            return AdapterResult::permanent('El número de WhatsApp del destinatario no es válido. Escríbelo con el código de país.');
        }

        $payload = match (true) {
            $message->templateCode !== null => $this->template($message),
            $message->media !== null => $this->media($message->media, $to),
            default => $this->text($message, $to),
        };

        if ($payload instanceof AdapterResult) {
            return $payload;
        }

        $response = MetaGraph::call(fn (): Response => MetaGraph::client((string) $sender['access_token'])
            ->post(MetaGraph::url($this->platform->apiVersion(), "{$sender['phone_number_id']}/messages"), ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to, ...$payload]));

        if ($response instanceof AdapterResult) {
            return $response;
        }

        $id = (string) $response->json('messages.0.id', '');

        if (! $response->successful() || $id === '') {
            return $response->successful() ? AdapterResult::transient('Meta no confirmó el envío.') : MetaGraph::failure($response);
        }

        return AdapterResult::success('enviado', $id, ['wa_id' => (string) $response->json('contacts.0.wa_id', '')]);
    }

    public function canSendFreeText(string $to): bool
    {
        $digits = self::digits($to);

        if ($digits === '') {
            return false;
        }

        try {
            return DB::table('collab_conversations')
                ->where('channel', 'whatsapp')
                ->where('last_inbound_at', '>=', now()->subDay())
                ->whereRaw("regexp_replace(coalesce(contact_phone, ''), '\\D', '', 'g') = ?", [$digits])
                ->exists();
        } catch (Throwable) {
            return false;
        }
    }

    public function healthcheck(): AdapterResult
    {
        $sender = $this->accounts->sender();

        if ($sender === null) {
            return AdapterResult::permanent(IntegrationCatalog::missing('whatsapp'));
        }

        $response = MetaGraph::call(fn (): Response => MetaGraph::client((string) $sender['access_token'])
            ->get(MetaGraph::url($this->platform->apiVersion(), (string) $sender['phone_number_id']), ['fields' => 'display_phone_number']));

        if ($response instanceof AdapterResult) {
            return $response;
        }

        return $response->successful() ? AdapterResult::success('ok', (string) $sender['phone_number_id']) : MetaGraph::failure($response);
    }

    private function template(OutboundMessage $message): array
    {
        $template = ['name' => (string) $message->templateCode, 'language' => ['code' => (string) ($message->locale ?: 'es')]];
        $parameters = [];

        foreach ($message->variables as $name => $value) {
            if (is_string($name) && preg_match('/^[a-z0-9_]+$/', $name) === 1) {
                $parameters[] = ['type' => 'text', 'parameter_name' => $name, 'text' => mb_substr(trim((string) $value) ?: '-', 0, 1024)];
            }
        }

        if ($parameters !== []) {
            $template['components'] = [['type' => 'body', 'parameters' => $parameters]];
        }

        return ['type' => 'template', 'template' => $template];
    }

    private function media(array $media, string $to): array|AdapterResult
    {
        $type = (string) ($media['type'] ?? '');
        $id = trim((string) ($media['id'] ?? ''));

        if (! in_array($type, self::MEDIA_TYPES, true) || $id === '') {
            return AdapterResult::permanent('El adjunto no se pudo preparar para WhatsApp.');
        }

        if (! $this->canSendFreeText($to)) {
            return AdapterResult::permanent('Pasaron más de 24 horas desde el último mensaje del cliente: en WhatsApp solo puedes enviar una plantilla aprobada.');
        }

        $caption = trim((string) ($media['caption'] ?? ''));
        $object = ['id' => $id];

        if ($caption !== '' && $type !== 'audio') {
            $object['caption'] = mb_substr($caption, 0, self::CAPTION_LIMIT);
        }

        if ($type === 'document' && filled($media['filename'] ?? null)) {
            $object['filename'] = mb_substr((string) $media['filename'], 0, 240);
        }

        return ['type' => $type, $type => $object];
    }

    private function text(OutboundMessage $message, string $to): array|AdapterResult
    {
        $body = trim((string) $message->body);

        if ($body === '') {
            return AdapterResult::permanent('El mensaje está vacío.');
        }

        if (! $this->canSendFreeText($to)) {
            return AdapterResult::permanent('Pasaron más de 24 horas desde el último mensaje del cliente: en WhatsApp solo puedes enviar una plantilla aprobada.');
        }

        return ['type' => 'text', 'text' => ['preview_url' => true, 'body' => mb_substr($body, 0, self::TEXT_LIMIT)]];
    }
}
