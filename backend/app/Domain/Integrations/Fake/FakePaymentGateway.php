<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Fake;

use App\Domain\Integrations\Contracts\PaymentGateway;
use App\Domain\Integrations\Contracts\WalletPayments;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Data\PaymentRequest;
use App\Domain\Integrations\Support\IntegrationReadiness;
use Illuminate\Support\Str;

final class FakePaymentGateway implements PaymentGateway, WalletPayments
{
    public const NAME = 'sandbox';

    public const SIGNATURE_HEADER = 'X-Gateway-Signature';

    private const DECLINES = ['51' => 'Fondos insuficientes. Prueba con otra tarjeta u otro medio de pago.', '14' => 'La tarjeta no es válida. Revisa el número o usa otro medio de pago.'];

    public array $charges = [];

    public function createCharge(PaymentRequest $request): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::unavailable('payments')) !== null) {
            return $unavailable;
        }

        $this->charges[] = $request;

        if ($request->method === 'session') {
            return AdapterResult::success('sesion', 'SBX-SES-'.Str::upper(Str::random(16)), ['expires_at' => now()->addMinutes(30)->toIso8601String(), 'three_ds' => 'si_el_emisor_lo_exige', 'embed' => 'sandbox']);
        }

        if ($request->method === 'transfer') {
            return AdapterResult::success('pago_por_validar', 'FAKE-PAY-'.Str::upper(Str::random(10)), ['simulated' => true]);
        }

        $token = (string) ($request->metadata['card_token'] ?? '');

        if (preg_match('/^tok_(ok|51|14)_(\d{4})$/', $token, $match) !== 1) {
            return new AdapterResult(false, 'rechazado', null, 'permanente', self::DECLINES['14'], ['code' => '14', 'masked' => null]);
        }

        $masked = "•••• {$match[2]}";

        if ($match[1] !== 'ok') {
            return new AdapterResult(false, 'rechazado', null, 'permanente', self::DECLINES[$match[1]], ['code' => $match[1], 'masked' => $masked, 'three_ds' => 'autenticado']);
        }

        return AdapterResult::success('aprobado', 'SBX-'.Str::upper(Str::random(12)), ['code' => '00', 'masked' => $masked, 'three_ds' => 'autenticado', 'simulated' => true]);
    }

    public function walletMethods(string $currency): array
    {
        return $currency === 'PEN' ? ['yape'] : [];
    }

    public function payWallet(string $method, PaymentRequest $request, string $phone, string $code): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::unavailable('payments')) !== null) {
            return $unavailable;
        }

        $this->charges[] = $request;

        if ($method !== 'yape' || $request->currency !== 'PEN') {
            return new AdapterResult(false, 'rechazado', null, 'permanente', 'Yape cobra solo en soles. Elige otro medio de pago.', ['code' => 'metodo', 'masked' => null]);
        }

        if ($code === '000000') {
            return new AdapterResult(false, 'rechazado', null, 'permanente', 'Yape no aceptó el código de aprobación. Genera uno nuevo en tu app e inténtalo otra vez.', ['code' => 'yape_codigo', 'masked' => null]);
        }

        return AdapterResult::success('aprobado', 'SBX-YAPE-'.Str::upper(Str::random(10)), ['code' => '00', 'masked' => null, 'three_ds' => 'no_requerido', 'simulated' => true]);
    }

    public function refund(string $externalId, string $amount, string $currency, string $reason): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::unavailable('payments')) !== null) {
            return $unavailable;
        }

        return AdapterResult::success('reembolsado', 'FAKE-REF-'.$externalId, ['simulated' => true]);
    }

    public function verifyWebhook(string $rawBody, string $signature): bool
    {
        if (IntegrationReadiness::enforced()) {
            return false;
        }

        return $signature !== '' && hash_equals(self::sign($rawBody), $signature);
    }

    public static function sign(string $rawBody): string
    {
        return hash_hmac('sha256', $rawBody, (string) config('services.fake_payments.secret', 'local-only'));
    }

    public function healthcheck(): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::health('payments')) !== null) {
            return $unavailable;
        }

        return AdapterResult::success('ok', null, ['simulated' => true]);
    }
}
