<?php

declare(strict_types=1);

namespace App\Domain\Site\Support;

use App\Domain\Integrations\Contracts\WalletPayments;
use App\Domain\Integrations\Data\PaymentRequest;
use App\Domain\Integrations\Payments\AgencyPaymentGateways;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;

final class WalletCharges
{
    public const WALLETS = ['yape', 'plin', 'pagoefectivo'];

    public const HINTS = [
        'yape' => 'Abre Yape, toca «Código de aprobación» y escribe aquí el código de 6 dígitos junto con tu celular.',
    ];

    public function __construct(
        private readonly AgencyPaymentGateways $gateways,
        private readonly CardPayments $cards,
        private readonly TenantContext $context,
    ) {}

    public function supports(string $method, string $currency): bool
    {
        if (! in_array($method, self::WALLETS, true) || ! $this->cards->available()) {
            return false;
        }

        $gateway = $this->gateways->gateway($currency);

        return $gateway instanceof WalletPayments && in_array($method, $gateway->walletMethods($currency), true);
    }

    public function flow(string $method, string $currency): string
    {
        return match (true) {
            $method === 'card' => 'tarjeta',
            $this->supports($method, $currency) => 'codigo',
            default => 'externo',
        };
    }

    public function charge(string $method, string $scope, string $subject, string $amount, string $currency, string $email, string $phone, string $code): array
    {
        $gateway = $this->gateways->gateway($currency);

        if (! $this->supports($method, $currency) || ! $gateway instanceof WalletPayments) {
            throw ApiException::unprocessable('PAYMENT_METHOD_NOT_ALLOWED', 'La pasarela de la agencia no cobra con ese medio de pago.');
        }

        $result = $gateway->payWallet($method, new PaymentRequest($subject, $amount, $currency, $method, $email, null, ['tenant_id' => $this->context->idOrFail(), 'scope' => $scope, 'client_ip' => request()->ip()]), $phone, $code);

        if ($result->ok && $result->externalId !== null) {
            return ['approved' => true, 'txn' => $result->externalId, 'code' => (string) ($result->payload['code'] ?? '00'), 'message' => null];
        }

        if ($result->errorClass === 'transitorio') {
            throw ApiException::conflict('PAYMENT_GATEWAY_UNAVAILABLE', (string) ($result->message ?? 'La pasarela no respondió. Intenta de nuevo en unos minutos.'));
        }

        return ['approved' => false, 'txn' => null, 'code' => (string) ($result->payload['code'] ?? 'rechazado'), 'message' => (string) ($result->message ?? 'El pago no fue aprobado.')];
    }
}
