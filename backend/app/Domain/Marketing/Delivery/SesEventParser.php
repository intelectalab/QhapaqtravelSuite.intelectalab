<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Delivery;

use App\Domain\Marketing\Support\WhatsappDeliveries;

final class SesEventParser
{
    private const TYPES = ['bounce' => 'bounce', 'complaint' => 'complaint', 'delivery' => 'delivery', 'open' => 'open', 'click' => 'click', 'reject' => 'reject'];

    public function parse(array $message): ?DeliveryEvent
    {
        $kind = strtolower((string) ($message['eventType'] ?? $message['notificationType'] ?? ''));
        $type = self::TYPES[$kind] ?? null;
        $messageId = trim((string) ($message['mail']['messageId'] ?? ''));

        if ($type === null || $messageId === '') {
            return null;
        }

        $body = (array) ($message[$kind] ?? []);
        $at = WhatsappDeliveries::moment($body['timestamp'] ?? $message['mail']['timestamp'] ?? null);

        return match ($type) {
            'bounce' => new DeliveryEvent(
                type: 'bounce',
                messageId: $messageId,
                occurredAt: $at,
                addresses: $this->addresses($body['bouncedRecipients'] ?? []),
                permanent: ($body['bounceType'] ?? '') === 'Permanent',
                detail: $this->bounceDetail($body),
            ),
            'complaint' => new DeliveryEvent(
                type: 'complaint',
                messageId: $messageId,
                occurredAt: $at,
                addresses: $this->addresses($body['complainedRecipients'] ?? []),
                permanent: true,
                detail: isset($body['complaintFeedbackType']) ? 'Queja: '.$body['complaintFeedbackType'] : 'El destinatario marcó el correo como no deseado.',
            ),
            'delivery' => new DeliveryEvent(type: 'delivery', messageId: $messageId, occurredAt: $at, addresses: array_map('strval', (array) ($body['recipients'] ?? $message['mail']['destination'] ?? []))),
            'open' => new DeliveryEvent(type: 'open', messageId: $messageId, occurredAt: $at, addresses: array_map('strval', (array) ($message['mail']['destination'] ?? [])), userAgent: $body['userAgent'] ?? null),
            'click' => new DeliveryEvent(type: 'click', messageId: $messageId, occurredAt: $at, addresses: array_map('strval', (array) ($message['mail']['destination'] ?? [])), link: $body['link'] ?? null, userAgent: $body['userAgent'] ?? null),
            default => new DeliveryEvent(type: 'reject', messageId: $messageId, occurredAt: $at, addresses: array_map('strval', (array) ($message['mail']['destination'] ?? [])), permanent: true, detail: (string) ($body['reason'] ?? 'El proveedor rechazó el correo.')),
        };
    }

    private function addresses(array $recipients): array
    {
        return array_values(array_filter(array_map(fn (mixed $recipient): string => is_array($recipient) ? trim((string) ($recipient['emailAddress'] ?? '')) : trim((string) $recipient), $recipients)));
    }

    private function bounceDetail(array $body): string
    {
        $first = (array) (($body['bouncedRecipients'] ?? [])[0] ?? []);
        $reason = trim((string) ($first['diagnosticCode'] ?? ''));
        $type = ($body['bounceType'] ?? '') === 'Permanent' ? 'Rebote definitivo' : 'Rebote temporal';

        return $reason !== '' ? "{$type}: {$reason}" : $type.(isset($body['bounceSubType']) ? " ({$body['bounceSubType']})" : '');
    }
}
