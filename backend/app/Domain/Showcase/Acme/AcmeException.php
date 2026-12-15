<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Acme;

use Illuminate\Http\Client\Response;
use RuntimeException;

final class AcmeException extends RuntimeException
{
    public static function from(Response $response, string $context): self
    {
        $detail = trim((string) ($response->json('detail') ?? ''));
        $type = (string) ($response->json('type') ?? '');
        $reason = match (true) {
            str_ends_with($type, ':rateLimited') => 'el emisor alcanzó su límite de emisiones; lo intentaremos de nuevo más tarde',
            str_ends_with($type, ':unauthorized'), str_ends_with($type, ':connection'), str_ends_with($type, ':dns') => 'el emisor no pudo comprobar que el dominio apunta a nuestro servidor',
            str_ends_with($type, ':rejectedIdentifier') => 'el emisor no emite certificados para ese dominio',
            default => 'el emisor respondió '.$response->status(),
        };

        return new self(rtrim($context.': '.$reason.($detail !== '' ? ' ('.mb_substr($detail, 0, 240).')' : ''), '.').'.');
    }
}
