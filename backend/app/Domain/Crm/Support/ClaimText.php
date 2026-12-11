<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use App\Domain\Inbox\Support\MessageCipher;

final class ClaimText
{
    public const COLUMNS = ['subject', 'description', 'detail', 'request', 'consumer'];

    private const EMAIL = '/([^\s@<>()\[\]:;,"\']+)@([A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,})/u';

    public static function seal(array $values): array
    {
        foreach (self::COLUMNS as $column) {
            if (isset($values[$column]) && is_string($values[$column])) {
                $values[$column] = MessageCipher::seal($values[$column]);
            }
        }

        return $values;
    }

    public static function open(?object $row): ?object
    {
        if ($row === null) {
            return null;
        }

        foreach (self::COLUMNS as $column) {
            if (property_exists($row, $column) && $row->{$column} !== null) {
                $row->{$column} = MessageCipher::open($row->{$column});
            }
        }

        return $row;
    }

    public static function event(string $message): string
    {
        return MessageCipher::seal($message);
    }

    public static function sealResponse(array $response): array
    {
        if (isset($response['sent_to']) && is_string($response['sent_to'])) {
            $response['sent_to'] = MessageCipher::seal($response['sent_to']);
        }

        return $response;
    }

    public static function openResponse(?array $response): ?array
    {
        if (isset($response['sent_to']) && is_string($response['sent_to'])) {
            $response['sent_to'] = MessageCipher::open($response['sent_to']);
        }

        return $response;
    }

    public static function mask(string $text): string
    {
        return (string) preg_replace_callback(self::EMAIL, fn (array $match): string => mb_substr($match[1], 0, 1).'***@'.$match[2], $text);
    }

    public static function text(mixed $value): ?string
    {
        return $value === null ? null : MessageCipher::open($value);
    }

    public static function consumer(mixed $value): array
    {
        return $value === null ? [] : ((array) json_decode(MessageCipher::open($value), true));
    }
}
