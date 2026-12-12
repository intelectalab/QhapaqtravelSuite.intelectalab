<?php

declare(strict_types=1);

namespace App\Domain\Admin\Actions;

use App\Domain\Integrations\Data\PaymentRequest;
use App\Domain\Integrations\Payments\ConnectorCatalog;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Platform\Support\SubscriptionGateway;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SubscriptionCards
{
    private const ENTITY = 'Suscripción';

    private const MINUTES = 15;

    public const AMOUNT = '1.00';

    public function __construct(private readonly SubscriptionGateway $gateway, private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public function real(): bool
    {
        if ($this->gateway->active()) {
            return true;
        }

        if (IntegrationReadiness::enforced()) {
            throw ApiException::conflict('BILLING_GATEWAY_OFF', ProductName::text('Todavía no se pueden registrar tarjetas: {producto} activará el cobro con tarjeta en breve. Mientras tanto, tus facturas se pagan por transferencia.'));
        }

        return false;
    }

    public function info(): array
    {
        $provider = $this->gateway->active() ? $this->gateway->provider() : null;

        return $provider === null
            ? ['provider' => 'sandbox', 'label' => 'Pasarela de prueba', 'mode' => 'sandbox', 'embedded' => false, 'sources' => []]
            : ['provider' => $provider, 'label' => ConnectorCatalog::label($provider), 'mode' => (string) ($this->gateway->raw()['mode'] ?? 'sandbox'), 'embedded' => true, 'sources' => ConnectorCatalog::sources($provider, (string) ($this->gateway->raw()['mode'] ?? 'sandbox'))];
    }

    public function open(): array
    {
        $tenant = $this->tenant();
        $connector = $this->gateway->connector() ?? throw ApiException::conflict('BILLING_GATEWAY_OFF', 'El cobro con tarjeta no está disponible por ahora.');
        $result = $connector->createCharge(new PaymentRequest('TARJETA-'.$tenant->code, self::AMOUNT, 'PEN', 'session', (string) $tenant->email, null, ['scope' => 'subscription_card', 'register' => true, 'title' => 'Tarjeta para la suscripción']));

        if (! $result->ok || $result->externalId === null) {
            throw ApiException::conflict('PAYMENT_GATEWAY_UNAVAILABLE', $result->message ?? 'La pasarela no respondió. Intenta de nuevo en unos minutos.');
        }

        $session = 'seti_'.Str::lower(Str::random(24));
        Cache::put("billing-setup:{$session}", ['tenant' => $this->context->idOrFail(), 'provider' => $connector->name()], now()->addMinutes(self::MINUTES));

        return [
            'gateway' => $connector->name(),
            'session' => $session,
            'expires_in' => self::MINUTES * 60,
            'card_session' => [
                'session_id' => $session,
                'gateway' => $connector->name(),
                'amount' => self::AMOUNT,
                'currency' => 'PEN',
                'expires_at' => now()->addMinutes(self::MINUTES)->toIso8601String(),
                'embed' => $result->payload['embed'] ?? null,
            ],
        ];
    }

    public function save(string $session, string $token, ?string $holder, string $userId): array
    {
        $tenantId = $this->context->idOrFail();
        $setup = Cache::pull("billing-setup:{$session}");
        $provider = $this->gateway->provider();

        if (! is_array($setup) || $setup['tenant'] !== $tenantId || $setup['provider'] !== $provider) {
            throw ApiException::unprocessable('SETUP_EXPIRED', 'La sesión de la pasarela venció. Vuelve a abrir el formulario.');
        }

        $tenant = $this->tenant();
        $connector = $this->gateway->connector() ?? throw ApiException::conflict('BILLING_GATEWAY_OFF', 'El cobro con tarjeta no está disponible por ahora.');
        $result = $connector->saveCard($token, (string) $tenant->email, ['name' => $holder ?: $tenant->contact, 'company' => $tenant->name, 'address' => $tenant->address, 'city' => 'Lima', 'country' => 'PE', 'phone' => $tenant->phone]);

        if (! $result->ok || $result->externalId === null) {
            throw ApiException::unprocessable('CARD_NOT_SAVED', $result->message ?? 'La pasarela no guardó la tarjeta. Vuelve a intentarlo.');
        }

        $card = $result->payload;
        $label = $card['brand'].' •••• '.($card['last4'] ?? '····');
        $before = $this->db()->transaction(function () use ($tenantId, $userId, $result, $card, $holder, $provider, $tenant): ?string {
            $current = $this->db()->table('payment_methods')->where('tenant_id', $tenantId)->where('is_default', true)->where('status', '<>', 'removed')->lockForUpdate()->first(['brand', 'last4']);
            $this->db()->table('payment_methods')->where('tenant_id', $tenantId)->where('is_default', true)->update(['is_default' => false, 'status' => 'removed']);
            $this->db()->table('payment_methods')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'gateway_token' => mb_substr((string) $result->externalId, 0, 120),
                'gateway_provider' => $provider,
                'brand' => $card['brand'],
                'last4' => $card['last4'],
                'exp_month' => $card['exp_month'],
                'exp_year' => $card['exp_year'],
                'holder' => Str::upper(trim((string) ($holder ?: $tenant->name))),
                'is_default' => true,
                'status' => 'active',
                'created_by' => $userId,
                'created_at' => now(),
            ]);

            return $current ? "{$current->brand} •••• {$current->last4}" : null;
        });

        $this->audit->log(self::ENTITY, (string) $tenant->subscription, 'metodo_pago', $before, $label.' · '.ConnectorCatalog::label((string) $provider));

        return ['method' => $label, 'gateway' => $provider];
    }

    private function tenant(): object
    {
        $tenantId = $this->context->idOrFail();
        $tenant = $this->db()->table('tenants')->where('id', $tenantId)->first(['code', 'legal_name', 'fiscal_address', 'admin_email', 'legal_rep']);
        $subscription = $this->db()->table('subscriptions')->where('tenant_id', $tenantId)->where('status', '<>', 'canceled')->first(['code', 'billing_email', 'billing_name', 'billing_address', 'billing_contact']);

        return (object) [
            'code' => (string) $tenant->code,
            'subscription' => (string) ($subscription->code ?? $tenant->code),
            'email' => (string) ($subscription->billing_email ?? $tenant->admin_email),
            'name' => (string) ($subscription->billing_name ?? $tenant->legal_name),
            'address' => (string) ($subscription->billing_address ?? $tenant->fiscal_address ?? ''),
            'contact' => (string) ($subscription->billing_contact ?? $tenant->legal_rep ?? $tenant->legal_name),
            'phone' => null,
        ];
    }

    private function db(): ConnectionInterface
    {
        return DB::connection('pgsql_platform');
    }
}
