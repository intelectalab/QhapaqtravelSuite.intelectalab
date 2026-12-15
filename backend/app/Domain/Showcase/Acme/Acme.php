<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Acme;

final class Acme
{
    public const HOST = '/^(?=.{4,253}$)[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/';

    public static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function pemToDer(string $pem): string
    {
        return (string) base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $pem), true);
    }

    public static function firstCertificate(string $chain): ?string
    {
        return preg_match('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $chain, $match) === 1 ? $match[0] : null;
    }

    public static function validHost(string $host): bool
    {
        return preg_match(self::HOST, $host) === 1;
    }
}
