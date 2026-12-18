<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Mail;

use Symfony\Component\Mime\Email;

final class MailHeaders
{
    public const TRANSACTIONAL = 'IsTransactional';

    public const UNSUBSCRIBE = 'List-Unsubscribe';

    public static function apply(Email $email, ?string $unsubscribe = null): Email
    {
        $headers = $email->getHeaders();

        if (! $headers->has(self::TRANSACTIONAL)) {
            $headers->addTextHeader(self::TRANSACTIONAL, 'True');
        }

        if ($unsubscribe !== null && trim($unsubscribe) !== '') {
            $headers->remove(self::UNSUBSCRIBE);
            $headers->addTextHeader(self::UNSUBSCRIBE, '<'.trim($unsubscribe).'>');
        }

        return $email;
    }
}
