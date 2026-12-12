<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use App\Domain\Integrations\Payments\ConnectorCatalog;
use App\Domain\Integrations\Support\IntegrationReadiness;
use Illuminate\Support\Facades\DB;

final class SubscriptionCharger
{
    private const MESSAGES = [
        'no_payment_method' => 'La agencia no tiene una tarjeta registrada',
        'expired_card' => 'Tarjeta vencida (54)',
        'other_gateway' => 'La tarjeta se registró con otra pasarela; la agencia debe registrarla de nuevo',
        'gateway_off' => 'El cobro automático con tarjeta está apagado en la consola',
    ];

    public function __construct(private readonly SubscriptionGateway $gateway, private readonly LocalGateway $local) {}

    public function charge(object $invoice): array
    {
        if (! $this->gateway->active()) {
            return IntegrationReadiness::enforced() ? $this->declined('gateway_off', null) : $this->local->charge($invoice);
        }

        $db = DB::connection('pgsql_platform');
        $method = $db->table('payment_methods')->where('tenant_id', $invoice->tenant_id)->where('is_default', true)->first();

        if ($method === null || $method->status === 'removed') {
            return $this->declined('no_payment_method', null);
        }

        if ($method->status === 'expired') {
            return $this->declined('expired_card', $method);
        }

        $provider = (string) $this->gateway->provider();

        if ($method->gateway_provider !== $provider) {
            return $this->declined('other_gateway', $method);
        }

        $connector = $this->gateway->connector();
        $tenant = $db->table('tenants')->where('id', $invoice->tenant_id)->first(['admin_email', 'code']);
        $number = PlatformSequence::format(trim((string) $invoice->series), (int) $invoice->number);
        $result = $connector->chargeSaved((string) $method->gateway_token, (string) $invoice->total, (string) $invoice->currency, (string) ($tenant->admin_email ?? ''), $number, ProductName::text("{producto} {$number}"));

        if ($result->ok) {
            return ['result' => 'succeeded', 'code' => '00', 'message' => 'Aprobado por '.ConnectorCatalog::label($provider), 'method' => $this->local->label($method), 'reference' => $result->externalId];
        }

        return [
            'result' => $result->errorClass === 'transitorio' ? 'error' : 'declined',
            'code' => mb_substr((string) ($result->payload['code'] ?? $result->status), 0, 40),
            'message' => mb_substr((string) ($result->message ?? 'Cobro rechazado'), 0, 300),
            'method' => $this->local->label($method),
        ];
    }

    private function declined(string $code, ?object $method): array
    {
        return ['result' => 'declined', 'code' => $code, 'message' => self::MESSAGES[$code], 'method' => $this->local->label($method)];
    }
}
