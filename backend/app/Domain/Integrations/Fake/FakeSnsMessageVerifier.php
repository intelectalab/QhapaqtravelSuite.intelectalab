<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Fake;

use App\Domain\Integrations\Contracts\SnsMessageVerifier;
use App\Domain\Marketing\Delivery\SnsEnvelope;
use App\Domain\Platform\Support\OutgoingMail;
use Illuminate\Support\Facades\Log;

final class FakeSnsMessageVerifier implements SnsMessageVerifier
{
    public array $confirmed = [];

    public function __construct(private readonly OutgoingMail $settings) {}

    public static function sign(array $envelope, string $secret): string
    {
        return base64_encode(hash_hmac('sha256', SnsEnvelope::canonical($envelope), $secret, true));
    }

    public function verify(array $envelope): bool
    {
        $secret = $this->settings->webhookSecret('ses');
        $signature = (string) ($envelope['Signature'] ?? '');

        return $secret !== '' && $signature !== '' && hash_equals(self::sign($envelope, $secret), $signature);
    }

    public function confirm(array $envelope): bool
    {
        $this->confirmed[] = (string) ($envelope['TopicArn'] ?? '');
        Log::channel('stack')->info('fake-sns-subscription', ['topic' => $envelope['TopicArn'] ?? null]);

        return true;
    }
}
