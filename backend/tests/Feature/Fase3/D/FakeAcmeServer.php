<?php

namespace Tests\Feature\Fase3\D;

use App\Domain\Showcase\Acme\Acme;
use App\Domain\Showcase\Acme\AcmeSettings;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

final class FakeAcmeServer
{
    public const BASE = 'https://acme.prueba';

    public string $mode = 'ok';

    public int $signatures = 0;

    public int $badNonces = 0;

    public ?string $challengeSeen = null;

    public ?string $thumbprint = null;

    public array $orders = [];

    public int $csrHostMentions = 0;

    public int $accounts = 0;

    private int $nonce = 0;

    private string $authz = 'pending';

    private ?string $chain = null;

    private string $token;

    private mixed $caKey;

    private mixed $caCert;

    public function __construct(public string $challengeDir)
    {
        $this->token = 'tok'.bin2hex(random_bytes(12));
        $this->caKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $this->caCert = openssl_csr_sign(openssl_csr_new(['commonName' => 'Emisor de prueba'], $this->caKey), null, $this->caKey, 365);
    }

    public function handle(Request $request): PromiseInterface
    {
        $url = $request->url();

        if ($url === self::BASE.'/directory') {
            return Http::response(['newNonce' => self::BASE.'/new-nonce', 'newAccount' => self::BASE.'/new-acct', 'newOrder' => self::BASE.'/new-order', 'meta' => ['termsOfService' => self::BASE.'/terminos.pdf']]);
        }

        if ($url === self::BASE.'/new-nonce') {
            return Http::response('', 200, ['Replay-Nonce' => $this->nextNonce()]);
        }

        $envelope = json_decode($request->body(), true);
        $protected = json_decode(self::decode($envelope['protected']), true);
        $payload = $envelope['payload'] === '' ? null : json_decode(self::decode($envelope['payload']), true);
        $public = openssl_pkey_get_details(app(AcmeSettings::class)->privateKey())['key'];

        if (openssl_verify($envelope['protected'].'.'.$envelope['payload'], self::decode($envelope['signature']), $public, OPENSSL_ALGO_SHA256) !== 1 || $protected['url'] !== $url) {
            return Http::response(['type' => 'urn:ietf:params:acme:error:malformed', 'detail' => 'Firma inválida'], 400, ['Replay-Nonce' => $this->nextNonce()]);
        }

        $this->signatures++;

        if ($this->mode === 'nonce' && $this->badNonces === 0 && $url === self::BASE.'/new-order') {
            $this->badNonces++;

            return Http::response(['type' => 'urn:ietf:params:acme:error:badNonce', 'detail' => 'Nonce vencido'], 400, ['Replay-Nonce' => $this->nextNonce()]);
        }

        $headers = ['Replay-Nonce' => $this->nextNonce()];

        return match (true) {
            $url === self::BASE.'/new-acct' => $this->account($protected, $headers),
            $url === self::BASE.'/new-order' => $this->order($payload, $headers),
            $url === self::BASE.'/authz/1' => Http::response(['status' => $this->authz, 'identifier' => ['type' => 'dns', 'value' => $this->orders[0] ?? ''], 'challenges' => [
                ['type' => 'dns-01', 'url' => self::BASE.'/chall/2', 'token' => 'otro'.$this->token],
                ['type' => 'http-01', 'url' => self::BASE.'/chall/1', 'token' => $this->token, 'status' => $this->authz, ...($this->authz === 'invalid' ? ['error' => ['detail' => 'Connection refused']] : [])],
            ]], 200, $headers),
            $url === self::BASE.'/chall/1' => $this->challenge($headers),
            $url === self::BASE.'/finalize/1' => $this->finalize($payload, $headers),
            $url === self::BASE.'/order/1' => Http::response(['status' => $this->chain ? 'valid' : 'processing', 'certificate' => self::BASE.'/cert/1', 'finalize' => self::BASE.'/finalize/1', 'authorizations' => [self::BASE.'/authz/1']], 200, $headers),
            $url === self::BASE.'/cert/1' => Http::response((string) $this->chain, 200, [...$headers, 'Content-Type' => 'application/pem-certificate-chain']),
            default => Http::response(['type' => 'urn:ietf:params:acme:error:malformed'], 404, $headers),
        };
    }

    private function account(array $protected, array $headers): PromiseInterface
    {
        $jwk = $protected['jwk'];
        $this->accounts++;
        $this->thumbprint = Acme::b64(hash('sha256', json_encode(['e' => $jwk['e'], 'kty' => 'RSA', 'n' => $jwk['n']], JSON_UNESCAPED_SLASHES), true));

        return Http::response(['status' => 'valid'], 201, [...$headers, 'Location' => self::BASE.'/acct/1']);
    }

    private function order(array $payload, array $headers): PromiseInterface
    {
        $this->orders[] = $payload['identifiers'][0]['value'];
        $this->authz = 'pending';
        $this->chain = null;

        return Http::response(['status' => 'pending', 'authorizations' => [self::BASE.'/authz/1'], 'finalize' => self::BASE.'/finalize/1'], 201, [...$headers, 'Location' => self::BASE.'/order/1']);
    }

    private function challenge(array $headers): PromiseInterface
    {
        $path = $this->challengeDir.'/.well-known/acme-challenge/'.$this->token;
        $this->challengeSeen = is_file($path) ? (string) file_get_contents($path) : null;
        $rsa = openssl_pkey_get_details(app(AcmeSettings::class)->privateKey())['rsa'];
        $this->thumbprint ??= Acme::b64(hash('sha256', json_encode(['e' => Acme::b64($rsa['e']), 'kty' => 'RSA', 'n' => Acme::b64($rsa['n'])], JSON_UNESCAPED_SLASHES), true));
        $expected = $this->token.'.'.$this->thumbprint;
        $this->authz = $this->mode !== 'invalid' && $this->challengeSeen === $expected ? 'valid' : 'invalid';

        return Http::response(['type' => 'http-01', 'status' => 'processing', 'token' => $this->token], 200, $headers);
    }

    private function finalize(array $payload, array $headers): PromiseInterface
    {
        $der = self::decode($payload['csr']);
        $this->csrHostMentions = substr_count($der, (string) end($this->orders));
        $pem = "-----BEGIN CERTIFICATE REQUEST-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END CERTIFICATE REQUEST-----\n";
        $subject = openssl_csr_get_subject($pem);
        $leaf = openssl_csr_sign($pem, $this->caCert, $this->caKey, 90, ['digest_alg' => 'sha256']);
        openssl_x509_export($leaf, $leafPem);
        openssl_x509_export($this->caCert, $caPem);
        $this->chain = ($subject['CN'] ?? null) === end($this->orders) ? $leafPem.$caPem : null;

        return Http::response(['status' => 'processing', 'finalize' => self::BASE.'/finalize/1', 'authorizations' => [self::BASE.'/authz/1']], 200, $headers);
    }

    private function nextNonce(): string
    {
        return 'nonce-'.(++$this->nonce);
    }

    private static function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4));
    }
}
