<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Payments\Adapters;

use App\Domain\Integrations\Contracts\SavesCards;
use App\Domain\Integrations\Contracts\WalletPayments;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Data\PaymentEvent;
use App\Domain\Integrations\Data\PaymentRequest;
use App\Domain\Integrations\Data\PaymentWebhook;
use App\Domain\Platform\Support\ProductName;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

final class CulqiGateway extends GatewayAdapter implements SavesCards, WalletPayments
{
    public const API = 'https://api.culqi.com/v2';

    public const SCRIPT = 'https://checkout.culqi.com/js/v4';

    public const SCRIPT_3DS = 'https://3ds.culqi.com';

    public const YAPE_TOKENS = 'https://secure.culqi.com/v2/tokens/yape';

    public const AUTH_FIELDS = ['eci', 'xid', 'cavv', 'protocolVersion', 'directoryServerTransactionId'];

    private const MESSAGES = [
        'insufficient_funds' => 'Fondos insuficientes. Prueba con otra tarjeta u otro medio de pago.',
        'stolen_card' => 'El banco no autorizó la tarjeta. Usa otro medio de pago.',
        'lost_card' => 'El banco no autorizó la tarjeta. Usa otro medio de pago.',
        'expired_card' => 'La tarjeta está vencida. Prueba con otra tarjeta.',
        'incorrect_cvv' => 'El código de seguridad no es correcto. Revísalo y vuelve a intentarlo.',
        'invalid_cvv' => 'El código de seguridad no es correcto. Revísalo y vuelve a intentarlo.',
        'card_declined' => 'El banco rechazó la tarjeta. Prueba con otra tarjeta u otro medio de pago.',
        'contact_issuer' => 'El banco pide que lo contactes antes de usar la tarjeta. Prueba con otra tarjeta.',
        'issuer_not_available' => 'El banco de la tarjeta no respondió. Intenta de nuevo en unos minutos.',
        'fraudulent' => 'El banco no autorizó la tarjeta. Usa otro medio de pago.',
    ];

    public function createCharge(PaymentRequest $request): AdapterResult
    {
        if ($request->method === 'session') {
            return $this->session($this->sessionId('CUL'), [
                'script' => self::SCRIPT,
                'public_key' => $this->account->secret('public_key'),
                'amount' => self::cents($request->amount),
                'currency' => $request->currency,
                'title' => mb_substr((string) ($request->metadata['title'] ?? 'Pago con tarjeta'), 0, 60),
                'email' => $request->customerEmail,
                'three_ds_script' => self::SCRIPT_3DS,
            ]);
        }

        [$token, $authentication, $device] = self::source((string) ($request->metadata['card_token'] ?? ''));

        if ($token === null) {
            return $this->declined('token_invalido', 'No recibimos los datos de la tarjeta. Vuelve a ingresarlos.');
        }

        return $this->call(function () use ($request, $token, $authentication, $device): AdapterResult {
            $response = $this->client()->post(self::API.'/charges', [
                'amount' => self::cents($request->amount),
                'currency_code' => $request->currency,
                'email' => $request->customerEmail,
                'source_id' => $token,
                'capture' => true,
                'description' => mb_substr('Pago '.$request->reference, 0, 80),
                'metadata' => $this->metadata([...$request->metadata, 'reference' => $request->reference]),
                ...($authentication === null ? [] : ['authentication_3DS' => $authentication]),
                ...($device === null ? [] : ['antifraud_details' => ['device_finger_print_id' => $device]]),
            ]);

            if ($response->status() === 201) {
                $charge = (array) $response->json();

                return $this->approved((string) $charge['id'], (string) ($charge['source']['card_number'] ?? $charge['source']['last_four'] ?? ''), ['reference_code' => $charge['reference_code'] ?? null, 'three_ds' => $authentication === null ? 'no_requerido' : 'autenticado']);
            }

            if ($response->status() === 200) {
                return $authentication === null
                    ? new AdapterResult(false, 'autenticacion', null, 'permanente', 'Tu banco pide verificar esta compra. Sigue los pasos de la ventana segura para terminar el pago.', ['code' => '3ds', 'three_ds' => 'requerido'])
                    : $this->declined('3ds_fallido', 'Tu banco no pudo verificar la compra. Prueba con otra tarjeta u otro medio de pago.');
            }

            return $this->failure($response);
        });
    }

    public function walletMethods(string $currency): array
    {
        return $currency === 'PEN' ? ['yape'] : [];
    }

    public function payWallet(string $method, PaymentRequest $request, string $phone, string $code): AdapterResult
    {
        if ($method !== 'yape' || $request->currency !== 'PEN') {
            return $this->declined('metodo', 'Con Culqi, Yape cobra solo en soles. Elige otro medio de pago.');
        }

        return $this->call(function () use ($request, $phone, $code): AdapterResult {
            $token = $this->http()->withToken($this->account->secret('public_key'))->post(self::YAPE_TOKENS, [
                'amount' => (string) self::cents($request->amount),
                'fingerprint' => hash('sha256', $request->reference.'|'.$phone),
                'number_phone' => $phone,
                'otp' => $code,
            ]);
            $id = (string) $token->json('id', '');

            if (! $token->successful() || preg_match('/^ype_(test|live)_[A-Za-z0-9]+$/', $id) !== 1) {
                return $token->serverError()
                    ? AdapterResult::transient(self::UNREACHABLE)
                    : $this->declined('yape_codigo', 'Yape no aceptó el código de aprobación. Genera uno nuevo en tu app e inténtalo otra vez.');
            }

            return $this->createCharge(new PaymentRequest($request->reference, $request->amount, $request->currency, 'yape', $request->customerEmail, null, [...$request->metadata, 'card_token' => $id]));
        });
    }

    public function saveCard(string $token, string $email, array $holder): AdapterResult
    {
        if (preg_match('/^tkn_(test|live)_[A-Za-z0-9]+$/', trim($token)) !== 1) {
            return $this->declined('token_invalido', 'No recibimos los datos de la tarjeta. Vuelve a ingresarlos.');
        }

        return $this->call(function () use ($token, $email, $holder): AdapterResult {
            $found = $this->client()->get(self::API.'/customers', ['email' => $email]);
            $customer = $found->successful() ? (string) ($found->json('data.0.id') ?? '') : '';

            if ($customer === '') {
                [$first, $last] = array_pad(explode(' ', trim((string) ($holder['name'] ?? '')), 2), 2, '');
                $created = $this->client()->post(self::API.'/customers', [
                    'first_name' => mb_substr($first !== '' ? $first : 'Agencia', 0, 50),
                    'last_name' => mb_substr($last !== '' ? $last : (string) ($holder['company'] ?? ProductName::text('{producto}')), 0, 50),
                    'email' => $email,
                    'address' => mb_substr((string) ($holder['address'] ?? ''), 0, 100),
                    'address_city' => mb_substr((string) ($holder['city'] ?? 'Lima'), 0, 30),
                    'country_code' => (string) ($holder['country'] ?? 'PE'),
                    'phone_number' => (string) ($holder['phone'] ?? ''),
                ]);

                if (! $created->successful()) {
                    return $created->serverError() ? AdapterResult::transient(self::UNREACHABLE) : AdapterResult::permanent((string) ($created->json('merchant_message') ?? $created->json('user_message') ?? 'Culqi no registró al cliente.'));
                }

                $customer = (string) $created->json('id');
            }

            $card = $this->client()->post(self::API.'/cards', ['customer_id' => $customer, 'token_id' => trim($token)]);

            if ($card->status() !== 201) {
                return $card->status() === 200 ? $this->declined('3ds', 'Tu banco pide verificar la tarjeta. Usa otra tarjeta para la suscripción.') : $this->failure($card);
            }

            $source = (array) $card->json('source');

            return $this->savedCard((string) $card->json('id'), (string) ($source['iin']['card_brand'] ?? ''), (string) ($source['last_four'] ?? $source['card_number'] ?? ''), $source['expiration_month'] ?? null, $source['expiration_year'] ?? null);
        });
    }

    public function chargeSaved(string $reference, string $amount, string $currency, string $email, string $orderId, string $description): AdapterResult
    {
        if (preg_match('/^crd_(test|live)_[A-Za-z0-9]+$/', $reference) !== 1) {
            return $this->declined('tarjeta_invalida', 'La tarjeta guardada no es de Culqi. Pide a la agencia que la registre de nuevo.');
        }

        return $this->createCharge(new PaymentRequest($orderId, $amount, $currency, 'card', $email, null, ['card_token' => $reference, 'scope' => 'subscription']));
    }

    public static function source(string $raw): array
    {
        $raw = trim($raw);
        $authentication = null;
        $device = null;

        if (str_starts_with($raw, '{')) {
            $data = json_decode($raw, true);
            $raw = is_array($data) ? trim((string) ($data['source'] ?? '')) : '';
            $given = is_array($data) && is_array($data['authentication_3DS'] ?? null) ? $data['authentication_3DS'] : [];
            $fields = array_intersect_key($given, array_flip(self::AUTH_FIELDS));
            $fields = array_filter(array_map(fn ($value) => is_scalar($value) ? mb_substr(trim((string) $value), 0, 120) : '', $fields), fn (string $value) => $value !== '');
            $authentication = $fields === [] ? null : $fields;
            $device = is_array($data) && is_string($data['device'] ?? null) && preg_match('/^[A-Za-z0-9_-]{8,120}$/', $data['device']) === 1 ? $data['device'] : null;
        }

        return preg_match('/^(tkn|crd|ype)_(test|live)_[A-Za-z0-9]+$/', $raw) === 1 ? [$raw, $authentication, $device] : [null, null, null];
    }

    public function refund(string $externalId, string $amount, string $currency, string $reason): AdapterResult
    {
        return $this->call(function () use ($externalId, $amount): AdapterResult {
            $response = $this->client()->post(self::API.'/refunds', ['amount' => self::cents($amount), 'charge_id' => $externalId, 'reason' => 'solicitud_comprador']);

            return $response->successful()
                ? AdapterResult::success('reembolsado', (string) $response->json('id'), ['charge' => $externalId])
                : AdapterResult::permanent((string) ($response->json('merchant_message') ?? $response->json('user_message') ?? 'Culqi no aceptó la devolución.'));
        });
    }

    public function webhook(PaymentWebhook $hook): ?PaymentEvent
    {
        $event = $hook->json();
        $data = is_string($event['data'] ?? null) ? (array) json_decode((string) $event['data'], true) : (array) ($event['data'] ?? []);
        $type = (string) ($event['type'] ?? '');
        $chargeId = (string) ($data['charge_id'] ?? (str_starts_with((string) ($data['id'] ?? ''), 'chr_') ? $data['id'] : ''));

        if (preg_match('/^chr_(test|live)_[A-Za-z0-9]+$/', $chargeId) !== 1) {
            return null;
        }

        $response = $this->client()->get(self::API.'/charges/'.$chargeId);

        if (! $response->successful()) {
            return null;
        }

        $charge = (array) $response->json();
        $metadata = (array) ($charge['metadata'] ?? []);
        $reference = (string) ($metadata['reference'] ?? '');

        if ($reference === '') {
            return null;
        }

        $kind = match (true) {
            str_contains($type, 'refund') => PaymentEvent::REFUNDED,
            str_contains($type, 'dispute') || str_contains($type, 'chargeback') => PaymentEvent::CHARGEBACK,
            self::paid($charge) => PaymentEvent::APPROVED,
            default => PaymentEvent::REJECTED,
        };

        return new PaymentEvent("{$chargeId}:{$kind}", $kind, $reference, $metadata['scope'] ?? null, $chargeId, $kind === PaymentEvent::APPROVED ? '00' : (string) ($charge['outcome']['code'] ?? 'rechazado'), self::masked((string) ($charge['source']['card_number'] ?? '')), $kind === PaymentEvent::REJECTED ? (string) ($charge['outcome']['user_message'] ?? self::DECLINED) : null);
    }

    public function healthcheck(): AdapterResult
    {
        return $this->call(function (): AdapterResult {
            $response = $this->client()->get(self::API.'/charges', ['limit' => 1]);

            return match (true) {
                $response->successful() => AdapterResult::success('ok', null, ['mode' => $this->account->mode]),
                in_array($response->status(), [401, 403], true) => $this->failedCheck('Culqi rechazó la llave secreta. Revisa que sea la del modo elegido.'),
                default => $this->failedCheck('Culqi respondió con un error ('.$response->status().'). Intenta de nuevo en unos minutos.'),
            };
        });
    }

    private function client(): PendingRequest
    {
        return $this->http()->withToken($this->account->secret('secret_key'));
    }

    private function failure(Response $response): AdapterResult
    {
        if ($response->serverError()) {
            return AdapterResult::transient(self::UNREACHABLE);
        }

        $error = (array) $response->json();
        $code = (string) ($error['decline_code'] ?? $error['code'] ?? 'rechazado');

        return $this->declined($code, self::MESSAGES[$code] ?? (isset($error['user_message']) ? (string) $error['user_message'] : null));
    }

    private static function paid(array $charge): bool
    {
        $outcome = (string) ($charge['outcome']['type'] ?? $charge['response_code'] ?? '');

        return $outcome === 'venta_exitosa' || in_array(mb_strtolower((string) ($charge['state'] ?? '')), ['exitosa', 'pagada', 'capturada'], true) || ($charge['paid'] ?? false) === true;
    }
}
