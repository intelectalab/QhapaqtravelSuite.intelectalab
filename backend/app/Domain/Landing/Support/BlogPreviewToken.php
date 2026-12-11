<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Carbon;

final class BlogPreviewToken
{
    public const MINUTES = 30;

    public function issue(string $postId): array
    {
        $expires = now()->addMinutes(self::MINUTES);
        $payload = $this->encode((string) json_encode(['p' => $postId, 'e' => $expires->timestamp]));

        return ['token' => $payload.'.'.$this->encode($this->sign($payload)), 'expires_at' => $expires->toIso8601String()];
    }

    public function verify(string $token): array
    {
        [$payload, $signature] = array_pad(explode('.', $token, 2), 2, '');
        $data = $payload === '' ? null : json_decode($this->decode($payload), true);

        if (! is_array($data) || ! hash_equals($this->encode($this->sign($payload)), $signature) || ! is_string($data['p'] ?? null) || ! is_int($data['e'] ?? null)) {
            throw ApiException::notFound('El enlace de vista previa no es válido.');
        }

        if ($data['e'] < now()->timestamp) {
            throw ApiException::unprocessable('BLOG-PREVIEW-01', 'El enlace de vista previa venció. Pide uno nuevo desde la consola.');
        }

        return ['post_id' => $data['p'], 'expires_at' => Carbon::createFromTimestamp($data['e'])->toIso8601String()];
    }

    private function sign(string $payload): string
    {
        return hash_hmac('sha256', 'blog-preview|'.$payload, (string) config('app.key'), true);
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}
