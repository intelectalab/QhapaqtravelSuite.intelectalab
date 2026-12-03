<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

final class OpenAiSettings
{
    public const KEY = 'openai';

    public const DEFAULTS = [
        'text_model' => 'gpt-5-mini',
        'image_model' => 'gpt-image-1',
        'price_in' => '0.25',
        'price_out' => '2.00',
    ];

    public function raw(): array
    {
        return PlatformSettings::read(self::KEY);
    }

    public function apiKey(): string
    {
        $encrypted = (string) ($this->raw()['api_key'] ?? '');

        if ($encrypted === '') {
            return '';
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return '';
        }
    }

    public function ready(): bool
    {
        return $this->apiKey() !== '';
    }

    public function textModel(): string
    {
        return $this->value('text_model');
    }

    public function imageModel(): string
    {
        return $this->value('image_model');
    }

    public function priceIn(): string
    {
        return $this->value('price_in');
    }

    public function priceOut(): string
    {
        return $this->value('price_out');
    }

    public function cost(int $tokensIn, int $tokensOut): string
    {
        return (string) BigDecimal::of($tokensIn)->multipliedBy($this->priceIn())
            ->plus(BigDecimal::of($tokensOut)->multipliedBy($this->priceOut()))
            ->dividedBy(1_000_000, 4, RoundingMode::HALF_UP);
    }

    public function summary(bool $simulated): array
    {
        $raw = $this->raw();
        $key = $this->apiKey();

        return [
            'provider' => 'openai',
            'simulated' => $simulated,
            'key_set' => $key !== '',
            'key_hint' => $key === '' ? null : '••••'.mb_substr($key, -4),
            'text_model' => $this->textModel(),
            'image_model' => $this->imageModel(),
            'price_in' => $this->priceIn(),
            'price_out' => $this->priceOut(),
            'checked_at' => $raw['checked_at'] ?? null,
            'check_status' => $raw['check_status'] ?? null,
            'check_message' => $raw['check_message'] ?? null,
            'status' => $key === '' ? 'sin_clave' : (($raw['check_status'] ?? null) === 'error' ? 'con_error' : 'lista'),
            'defaults' => self::DEFAULTS,
        ];
    }

    public function store(array $values, ?string $apiKey, string $actorId): void
    {
        $current = $this->raw();
        $next = [...$current, ...$values];

        if ($apiKey !== null) {
            $next['api_key'] = Crypt::encryptString($apiKey);
            unset($next['check_status'], $next['check_message'], $next['checked_at']);
        }

        PlatformSettings::write(self::KEY, $next, $actorId);
    }

    public function recordTest(bool $ok, string $message, string $actorId): void
    {
        PlatformSettings::write(self::KEY, [...$this->raw(), 'check_status' => $ok ? 'ok' : 'error', 'check_message' => $message, 'checked_at' => now()->toIso8601String()], $actorId);
    }

    private function value(string $field): string
    {
        $value = trim((string) ($this->raw()[$field] ?? ''));

        return $value === '' ? self::DEFAULTS[$field] : $value;
    }
}
