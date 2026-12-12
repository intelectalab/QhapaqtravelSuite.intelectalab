<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Http\Controllers;

use App\Domain\Integrations\Contracts\SnsMessageVerifier;
use App\Domain\Marketing\Delivery\DeliveryEventProcessor;
use App\Domain\Marketing\Delivery\SnsEnvelope;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SesEventsController
{
    public function __construct(private readonly SnsMessageVerifier $verifier, private readonly DeliveryEventProcessor $processor) {}

    public function handle(Request $request): JsonResponse
    {
        $envelope = (array) json_decode($request->getContent(), true);

        if (! SnsEnvelope::is($envelope)) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'El aviso de Amazon SNS no tiene el formato esperado.');
        }

        if (! $this->verifier->verify($envelope)) {
            throw ApiException::unauthorized('WEBHOOK_SIGNATURE_INVALID', 'La firma del aviso de Amazon SNS no es válida.');
        }

        $base = ['provider' => 'ses', 'sns_message_id' => (string) $envelope['MessageId'], 'sns_type' => (string) $envelope['Type']];

        if ($envelope['Type'] === 'SubscriptionConfirmation') {
            return response()->json(['data' => [...$base, 'result' => $this->verifier->confirm($envelope) ? 'suscripcion_confirmada' : 'suscripcion_pendiente']]);
        }

        if ($envelope['Type'] !== 'Notification') {
            return response()->json(['data' => [...$base, 'result' => 'ignorado']]);
        }

        $message = json_decode((string) ($envelope['Message'] ?? ''), true);

        if (! is_array($message)) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'El evento de Amazon SES no tiene el formato esperado.');
        }

        return response()->json(['data' => [...$base, ...$this->processor->process($message, (string) $envelope['MessageId'])]]);
    }
}
