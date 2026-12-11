<?php

declare(strict_types=1);

namespace App\Domain\Landing\Adapters;

use App\Domain\Landing\Contracts\GoogleIdentity;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class GoogleOAuthIdentity implements GoogleIdentity
{
    private const AUTHORIZE = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN = 'https://oauth2.googleapis.com/token';

    private const ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    public function authorizationUrl(string $clientId, string $redirectUri, string $state, string $nonce): string
    {
        return self::AUTHORIZE.'?'.http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'prompt' => 'select_account',
            'access_type' => 'online',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange(string $code, string $clientId, string $clientSecret, string $redirectUri, string $nonce): array
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(10)->post(self::TOKEN, [
                'code' => $code,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
            ]);
        } catch (ConnectionException) {
            throw $this->failed();
        }

        $idToken = (string) $response->json('id_token', '');

        if (! $response->successful() || substr_count($idToken, '.') !== 2) {
            throw $this->failed();
        }

        $claims = json_decode((string) base64_decode(strtr(explode('.', $idToken)[1], '-_', '+/'), true), true);

        if (! is_array($claims)
            || ($claims['aud'] ?? null) !== $clientId
            || ! in_array($claims['iss'] ?? null, self::ISSUERS, true)
            || (int) ($claims['exp'] ?? 0) < time()
            || ! hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) {
            throw $this->failed();
        }

        return [
            'subject' => (string) ($claims['sub'] ?? ''),
            'email' => mb_strtolower(trim((string) ($claims['email'] ?? ''))),
            'email_verified' => ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? null) === 'true',
            'name' => trim((string) ($claims['name'] ?? '')),
            'hosted_domain' => isset($claims['hd']) ? (string) $claims['hd'] : null,
        ];
    }

    private function failed(): ApiException
    {
        return ApiException::unprocessable('GOOGLE_SIGNUP_FAILED', 'Google no confirmó tu cuenta. Vuelve a intentarlo o completa el formulario.');
    }
}
