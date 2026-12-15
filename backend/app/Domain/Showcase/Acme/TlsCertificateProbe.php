<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Acme;

use App\Domain\Showcase\Contracts\CertificateProbe;
use Illuminate\Support\Carbon;

final class TlsCertificateProbe implements CertificateProbe
{
    public function expiry(string $host): array
    {
        if (! Acme::validHost($host)) {
            return ['ok' => false, 'expires_at' => null, 'subject' => null, 'error' => 'El dominio no tiene un formato válido.'];
        }

        $target = trim((string) config('certificates.probe_host')) ?: $host;
        $context = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'peer_name' => $host, 'SNI_enabled' => true, 'verify_peer' => false, 'verify_peer_name' => false]]);
        $socket = @stream_socket_client("ssl://{$target}:443", $code, $message, 10, STREAM_CLIENT_CONNECT, $context);

        if ($socket === false) {
            return ['ok' => false, 'expires_at' => null, 'subject' => null, 'error' => "No pudimos conectar con {$host} por HTTPS".($message !== '' ? " ({$message})" : '').'.'];
        }

        $certificate = stream_context_get_params($socket)['options']['ssl']['peer_certificate'] ?? null;
        fclose($socket);
        $parsed = $certificate !== null ? openssl_x509_parse($certificate) : false;

        if ($parsed === false || ! isset($parsed['validTo_time_t'])) {
            return ['ok' => false, 'expires_at' => null, 'subject' => null, 'error' => "{$host} no presentó un certificado legible."];
        }

        return ['ok' => true, 'expires_at' => Carbon::createFromTimestampUTC((int) $parsed['validTo_time_t'])->toIso8601String(), 'subject' => (string) ($parsed['subject']['CN'] ?? ''), 'error' => null];
    }
}
