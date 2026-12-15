<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Acme;

use Illuminate\Support\Carbon;

final class CertificateStore
{
    public const CHALLENGE_PATH = '.well-known/acme-challenge';

    public function challengeDir(): string
    {
        return rtrim((string) config('certificates.challenge_dir'), '/');
    }

    public function certificatesDir(): string
    {
        return rtrim((string) config('certificates.certificates_dir'), '/');
    }

    public function problems(): array
    {
        $problems = [];

        foreach (['challengeDir' => 'La carpeta del desafío ACME', 'certificatesDir' => 'La carpeta de certificados'] as $method => $label) {
            $dir = $this->{$method}();
            $target = $method === 'challengeDir' ? $dir.'/'.self::CHALLENGE_PATH : $dir;

            if (! is_dir($target) && ! @mkdir($target, 0750, true) && ! is_dir($target)) {
                $problems[] = "{$label} ({$dir}) no existe y no se pudo crear.";
            } elseif (! is_writable($target)) {
                $problems[] = "{$label} ({$dir}) no admite escritura para la aplicación.";
            }
        }

        return $problems;
    }

    public function writeChallenge(string $token, string $content): string
    {
        if (preg_match('/^[A-Za-z0-9_-]{8,200}$/', $token) !== 1) {
            throw new AcmeException('El emisor envió un desafío con un formato inesperado.');
        }

        $dir = $this->challengeDir().'/'.self::CHALLENGE_PATH;

        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new AcmeException('No pudimos preparar la carpeta del desafío ACME en el servidor.');
        }

        $path = $dir.'/'.$token;

        if (@file_put_contents($path, $content) === false) {
            throw new AcmeException('No pudimos escribir el archivo del desafío ACME en el servidor.');
        }

        @chmod($path, 0644);

        return $path;
    }

    public function removeChallenge(string $token): void
    {
        if (preg_match('/^[A-Za-z0-9_-]{8,200}$/', $token) === 1) {
            @unlink($this->challengeDir().'/'.self::CHALLENGE_PATH.'/'.$token);
        }
    }

    public function save(string $host, string $chain, string $keyPem): Carbon
    {
        if (! Acme::validHost($host)) {
            throw new AcmeException('El dominio no tiene un formato válido.');
        }

        $leaf = Acme::firstCertificate($chain);
        $parsed = $leaf !== null ? openssl_x509_parse($leaf) : false;

        if ($parsed === false || ! isset($parsed['validTo_time_t'])) {
            throw new AcmeException('El emisor devolvió un certificado que no pudimos leer.');
        }

        if (! openssl_x509_check_private_key($leaf, $keyPem)) {
            throw new AcmeException('El certificado recibido no corresponde a la llave del dominio.');
        }

        $dir = $this->certificatesDir().'/'.$host;

        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new AcmeException('No pudimos crear la carpeta del certificado en el servidor.');
        }

        $this->atomic($dir.'/privkey.pem', $keyPem, 0640);
        $this->atomic($dir.'/fullchain.pem', $chain, 0644);

        return Carbon::createFromTimestampUTC((int) $parsed['validTo_time_t']);
    }

    public function expiry(string $host): ?Carbon
    {
        $path = $this->certificatesDir().'/'.$host.'/fullchain.pem';

        if (! Acme::validHost($host) || ! is_file($path)) {
            return null;
        }

        $leaf = Acme::firstCertificate((string) file_get_contents($path));
        $parsed = $leaf !== null ? openssl_x509_parse($leaf) : false;

        return $parsed !== false && isset($parsed['validTo_time_t']) ? Carbon::createFromTimestampUTC((int) $parsed['validTo_time_t']) : null;
    }

    private function atomic(string $path, string $content, int $mode): void
    {
        $temporary = $path.'.'.bin2hex(random_bytes(4)).'.tmp';

        if (@file_put_contents($temporary, $content) === false || ! @chmod($temporary, $mode) || ! @rename($temporary, $path)) {
            @unlink($temporary);

            throw new AcmeException('No pudimos guardar el certificado en el servidor.');
        }
    }
}
