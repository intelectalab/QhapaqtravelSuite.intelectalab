<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Delivery;

final class SnsEnvelope
{
    public const TYPES = ['Notification', 'SubscriptionConfirmation', 'UnsubscribeConfirmation'];

    private const NOTIFICATION = ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'];

    private const SUBSCRIPTION = ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];

    public static function is(array $payload): bool
    {
        return in_array($payload['Type'] ?? null, self::TYPES, true) && isset($payload['MessageId'], $payload['TopicArn']);
    }

    public static function canonical(array $envelope): string
    {
        $keys = ($envelope['Type'] ?? '') === 'Notification' ? self::NOTIFICATION : self::SUBSCRIPTION;
        $text = '';

        foreach ($keys as $key) {
            if (array_key_exists($key, $envelope) && $envelope[$key] !== null) {
                $text .= $key."\n".$envelope[$key]."\n";
            }
        }

        return $text;
    }
}
