<?php

declare(strict_types=1);

namespace App\Domain\Landing\Fake;

use App\Domain\Landing\Contracts\GoogleIdentity;
use App\Domain\Shared\Errors\ApiException;

final class FakeGoogleIdentity implements GoogleIdentity
{
    public const DEFAULT_EMAIL = 'gerencia@agenciademo.pe';

    public static function code(string $email, string $name, bool $verified = true): string
    {
        return 'fake.'.rtrim(strtr(base64_encode((string) json_encode(['email' => $email, 'name' => $name, 'verified' => $verified])), '+/', '-_'), '=');
    }

    public function authorizationUrl(string $clientId, string $redirectUri, string $state, string $nonce): string
    {
        return $redirectUri.'?'.http_build_query(['code' => self::code(self::DEFAULT_EMAIL, 'Gerencia Agencia Demo'), 'state' => $state], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange(string $code, string $clientId, string $clientSecret, string $redirectUri, string $nonce): array
    {
        $data = str_starts_with($code, 'fake.') ? json_decode((string) base64_decode(strtr(substr($code, 5), '-_', '+/'), true), true) : null;

        if (! is_array($data) || ! filter_var($data['email'] ?? null, FILTER_VALIDATE_EMAIL)) {
            throw ApiException::unprocessable('GOOGLE_SIGNUP_FAILED', 'Google no confirmó tu cuenta. Vuelve a intentarlo o completa el formulario.');
        }

        $email = mb_strtolower((string) $data['email']);

        return [
            'subject' => 'fake-'.substr(hash('sha256', $email), 0, 16),
            'email' => $email,
            'email_verified' => ($data['verified'] ?? true) === true,
            'name' => (string) ($data['name'] ?? ''),
            'hosted_domain' => substr($email, strpos($email, '@') + 1),
        ];
    }
}
