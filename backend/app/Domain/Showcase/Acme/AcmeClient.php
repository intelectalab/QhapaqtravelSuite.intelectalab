<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Acme;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use stdClass;

final class AcmeClient
{
    private ?array $directory = null;

    private ?string $nonce = null;

    private ?string $kid = null;

    public function __construct(private readonly AcmeSettings $settings, private readonly CertificateStore $store) {}

    public function directory(): array
    {
        if ($this->directory !== null) {
            return $this->directory;
        }

        $url = $this->settings->directoryUrl();

        if (preg_match('#^https://#', $url) !== 1) {
            throw new AcmeException('Falta la dirección del emisor ACME en la consola.');
        }

        try {
            $response = Http::acceptJson()->timeout(15)->get($url);
        } catch (ConnectionException) {
            throw new AcmeException('No pudimos conectar con el emisor ACME ('.parse_url($url, PHP_URL_HOST).').');
        }

        $data = $response->json();

        if (! $response->successful() || ! is_array($data) || ! is_string($data['newOrder'] ?? null) || ! is_string($data['newNonce'] ?? null) || ! is_string($data['newAccount'] ?? null)) {
            throw new AcmeException('El emisor no respondió con un directorio ACME válido (código '.$response->status().').');
        }

        return $this->directory = $data;
    }

    public function terms(): ?string
    {
        $terms = $this->directory()['meta']['termsOfService'] ?? null;

        return is_string($terms) ? $terms : null;
    }

    public function issue(string $host): Carbon
    {
        if (! Acme::validHost($host)) {
            throw new AcmeException('El dominio no tiene un formato válido.');
        }

        if ($this->settings->email() === '') {
            throw new AcmeException('Falta el correo de contacto del emisor de certificados en la consola.');
        }

        $this->account();
        $created = $this->signed($this->directory()['newOrder'], ['identifiers' => [['type' => 'dns', 'value' => $host]]], 'No pudimos abrir el pedido del certificado');
        $orderUrl = (string) $created->header('Location');
        $order = (array) $created->json();

        if ($orderUrl === '' || ! is_string($order['finalize'] ?? null)) {
            throw new AcmeException('El emisor respondió un pedido incompleto.');
        }

        foreach ((array) ($order['authorizations'] ?? []) as $authorization) {
            $this->authorize((string) $authorization);
        }

        [$csr, $keyPem] = $this->csr($host);
        $this->signed($order['finalize'], ['csr' => Acme::b64($csr)], 'El emisor no aceptó la solicitud de firma');
        $final = $this->poll($orderUrl, ['valid'], ['invalid'], 'El emisor no completó el pedido');
        $certificate = $this->signed((string) ($final['certificate'] ?? ''), null, 'No pudimos descargar el certificado', 'application/pem-certificate-chain')->body();

        return $this->store->save($host, $certificate, $keyPem);
    }

    private function account(): string
    {
        if ($this->kid !== null) {
            return $this->kid;
        }

        $known = $this->settings->account();

        if ($known !== null) {
            return $this->kid = $known;
        }

        $response = $this->signed($this->directory()['newAccount'], ['termsOfServiceAgreed' => true, 'contact' => ['mailto:'.$this->settings->email()]], 'El emisor no aceptó la cuenta', jwk: true);
        $url = (string) $response->header('Location');

        if ($url === '') {
            throw new AcmeException('El emisor no devolvió la dirección de la cuenta.');
        }

        $this->settings->rememberAccount($url);

        return $this->kid = $url;
    }

    private function authorize(string $url): void
    {
        $authorization = (array) $this->signed($url, null, 'No pudimos leer la autorización del dominio')->json();

        if (($authorization['status'] ?? null) === 'valid') {
            return;
        }

        $challenge = collect((array) ($authorization['challenges'] ?? []))->first(fn ($item): bool => is_array($item) && ($item['type'] ?? null) === 'http-01');

        if (! is_array($challenge) || ! is_string($challenge['token'] ?? null) || ! is_string($challenge['url'] ?? null)) {
            throw new AcmeException('El emisor no ofreció la validación HTTP-01 para este dominio.');
        }

        $token = $challenge['token'];
        $this->store->writeChallenge($token, $token.'.'.$this->settings->thumbprint());

        try {
            $this->signed($challenge['url'], [], 'El emisor no aceptó el desafío');
            $this->poll($url, ['valid'], ['invalid', 'deactivated', 'expired', 'revoked'], 'El emisor no pudo validar el dominio');
        } finally {
            $this->store->removeChallenge($token);
        }
    }

    private function poll(string $url, array $done, array $failed, string $context): array
    {
        $attempts = max(1, (int) config('certificates.poll_attempts'));

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $body = (array) $this->signed($url, null, $context)->json();
            $status = (string) ($body['status'] ?? '');

            if (in_array($status, $done, true)) {
                return $body;
            }

            if (in_array($status, $failed, true)) {
                throw new AcmeException($context.': '.$this->problem($body));
            }

            Sleep::sleep(max(0, (int) config('certificates.poll_seconds')));
        }

        throw new AcmeException($context.': el emisor no terminó a tiempo; lo intentaremos de nuevo.');
    }

    private function problem(array $body): string
    {
        $detail = $body['error']['detail'] ?? null;

        foreach ((array) ($body['challenges'] ?? []) as $challenge) {
            $detail ??= is_array($challenge) ? ($challenge['error']['detail'] ?? null) : null;
        }

        return is_string($detail) && $detail !== '' ? 'comprueba que el dominio apunte a nuestro servidor ('.mb_substr($detail, 0, 240).').' : 'comprueba que el dominio apunte a nuestro servidor.';
    }

    private function csr(string $host): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $config = tempnam(sys_get_temp_dir(), 'acme');

        if ($key === false || $config === false) {
            throw new AcmeException('No pudimos crear la llave del dominio en este servidor.');
        }

        file_put_contents($config, "[req]\ndistinguished_name = dn\nreq_extensions = san\nprompt = no\n[dn]\nCN = {$host}\n[san]\nsubjectAltName = DNS:{$host}\n");

        try {
            $request = openssl_csr_new(['commonName' => $host], $key, ['config' => $config, 'digest_alg' => 'sha256', 'req_extensions' => 'san']);

            if ($request === false || $request === true || ! openssl_csr_export($request, $pem) || ! openssl_pkey_export($key, $keyPem, null, ['config' => $config])) {
                throw new AcmeException('No pudimos preparar la solicitud de firma del certificado.');
            }
        } finally {
            @unlink($config);
        }

        return [Acme::pemToDer($pem), $keyPem];
    }

    private function nonce(): string
    {
        if ($this->nonce !== null) {
            $nonce = $this->nonce;
            $this->nonce = null;

            return $nonce;
        }

        try {
            $nonce = (string) Http::timeout(15)->head($this->directory()['newNonce'])->header('Replay-Nonce');
        } catch (ConnectionException) {
            throw new AcmeException('No pudimos conectar con el emisor ACME.');
        }

        if ($nonce === '') {
            throw new AcmeException('El emisor no entregó el número de un solo uso (nonce).');
        }

        return $nonce;
    }

    private function signed(string $url, ?array $payload, string $context, string $accept = 'application/json', bool $jwk = false): Response
    {
        if (preg_match('#^https://#', $url) !== 1) {
            throw new AcmeException($context.': el emisor devolvió una dirección no válida.');
        }

        $retried = false;

        while (true) {
            $protected = ['alg' => 'RS256', 'nonce' => $this->nonce(), 'url' => $url, ...($jwk ? ['jwk' => $this->settings->jwk()] : ['kid' => $this->account()])];
            $head = Acme::b64((string) json_encode($protected, JSON_UNESCAPED_SLASHES));
            $body = $payload === null ? '' : Acme::b64((string) json_encode($payload === [] ? new stdClass : $payload, JSON_UNESCAPED_SLASHES));
            $envelope = json_encode(['protected' => $head, 'payload' => $body, 'signature' => Acme::b64($this->settings->sign($head.'.'.$body))], JSON_UNESCAPED_SLASHES);

            try {
                $response = Http::withHeaders(['Accept' => $accept])->timeout(30)->withBody((string) $envelope, 'application/jose+json')->post($url);
            } catch (ConnectionException) {
                throw new AcmeException($context.': no pudimos conectar con el emisor.');
            }

            $next = (string) $response->header('Replay-Nonce');
            $this->nonce = $next !== '' ? $next : null;

            if ($response->status() === 400 && str_ends_with((string) $response->json('type'), ':badNonce') && ! $retried) {
                $retried = true;

                continue;
            }

            if ($response->failed()) {
                throw AcmeException::from($response, $context);
            }

            return $response;
        }
    }
}
