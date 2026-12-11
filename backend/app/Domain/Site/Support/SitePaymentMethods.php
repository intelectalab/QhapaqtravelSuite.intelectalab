<?php

declare(strict_types=1);

namespace App\Domain\Site\Support;

use Illuminate\Support\Facades\DB;

final class SitePaymentMethods
{
    public const MODES = ['auto' => 'Automático según lo que aceptas', 'manual' => 'Elegirlos a mano'];

    private const LINK_METHODS = ['card' => 'tarjeta', 'transfer' => 'transferencia', 'yape' => 'yape', 'plin' => 'plin', 'mercadopago' => 'tarjeta', 'pagoefectivo' => 'tarjeta', 'paypal' => 'tarjeta'];

    private ?array $accepted = null;

    public function __construct(private readonly CardPayments $cards) {}

    public function forFooter(array $footer): array
    {
        $payments = (array) ($footer['payments'] ?? []);

        if (($payments['mode'] ?? 'auto') === 'manual') {
            $chosen = array_map('strval', (array) ($payments['methods'] ?? []));

            return array_values(array_filter(array_keys(CheckoutTerms::METHODS), fn (string $method): bool => in_array($method, $chosen, true)));
        }

        return $this->accepted();
    }

    public function checkout(): array
    {
        $accepted = $this->accepted();

        return $accepted === [] ? array_keys(CheckoutTerms::METHODS) : $accepted;
    }

    public function forLink(array $methods): array
    {
        $accepted = $this->checkout();

        return array_values(array_filter($methods, fn (string $method): bool => in_array(self::LINK_METHODS[$method] ?? $method, $accepted, true)));
    }

    public function accepted(): array
    {
        if ($this->accepted !== null) {
            return $this->accepted;
        }

        $active = DB::table('fin_payment_methods')->where('active', true)->pluck('code')->map(fn ($code): string => (string) $code)->all();
        $wallets = DB::table('fin_gateway_accounts')->where('status', 'activa')->whereIn('provider', ['yape', 'plin'])->pluck('provider')->map(fn ($provider): string => (string) $provider)->all();
        $starts = fn (string $prefix): bool => array_filter($active, fn (string $code): bool => str_starts_with($code, $prefix)) !== [];

        $accepted = [
            'tarjeta' => $this->cards->available(),
            'transferencia' => $starts('transferencia'),
            'yape' => $starts('yape') || in_array('yape', $wallets, true),
            'plin' => $starts('plin') || in_array('plin', $wallets, true),
        ];

        return $this->accepted = array_keys(array_filter($accepted));
    }
}
