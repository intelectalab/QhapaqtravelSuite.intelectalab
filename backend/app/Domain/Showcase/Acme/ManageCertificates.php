<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Acme;

use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Showcase\Support\SiteHosts;
use Illuminate\Support\Facades\DB;

final class ManageCertificates
{
    public const ENTITY = 'Certificados';

    private const LABELS = [
        'directory' => 'Emisor de certificados',
        'directory_url' => 'Dirección ACME',
        'email' => 'Correo de contacto del emisor',
        'alert_days' => 'Días de aviso antes del vencimiento',
        'wildcard_mode' => 'Renovación del comodín',
        'wildcard_provider' => 'Proveedor de DNS del comodín',
        'wildcard_owner' => 'Responsable de renovar el comodín',
    ];

    public function __construct(
        private readonly AcmeSettings $settings,
        private readonly CertificateStore $store,
        private readonly CertificateHealth $health,
        private readonly AcmeClient $client,
        private readonly PlatformSession $session,
    ) {}

    public function overview(): array
    {
        $driver = (string) config('integrations.drivers.domains', 'fake');
        $raw = $this->settings->raw();

        return [
            'driver' => $driver,
            'real' => $driver !== 'fake',
            'enforced' => IntegrationReadiness::enforced(),
            'settings' => $this->settings->values(),
            'directory_url' => $this->settings->directoryUrl(),
            'account_registered' => $this->settings->account() !== null,
            'tested_at' => $raw['tested_at'] ?? null,
            'test_ok' => $raw['test_ok'] ?? null,
            'test_message' => $raw['test_message'] ?? null,
            'paths' => ['challenge' => $this->store->challengeDir(), 'certificates' => $this->store->certificatesDir()],
            'platform_domain' => SiteHosts::domain(),
            'cname_target' => SiteHosts::cnameTarget(),
            'public_ip' => trim((string) config('sites.public_ip')) ?: null,
            'reserved' => SiteHosts::reservedList(),
            'counts' => $this->health->counts(),
            'attention' => $this->health->domains()->values()->all(),
            'wildcard' => $this->health->wildcard(),
            'lock_version' => $this->settings->version(),
        ];
    }

    public function update(array $data, int $expected, PlatformUser $actor): array
    {
        if ($expected !== $this->settings->version()) {
            throw ApiException::conflict('STALE_VERSION', 'Los ajustes de certificados fueron modificados por otro usuario. Recarga para ver los cambios.', ['current_lock_version' => $this->settings->version()]);
        }

        $before = $this->settings->values();
        $next = [...$before, ...array_intersect_key($data, AcmeSettings::DEFAULTS)];
        $next['email'] = mb_strtolower(trim((string) $next['email']));
        $next['directory_url'] = $next['directory'] === 'otro' ? trim((string) $next['directory_url']) : '';
        $next['wildcard_provider'] = trim((string) $next['wildcard_provider']);
        $next['wildcard_owner'] = trim((string) $next['wildcard_owner']);

        if ($next['directory'] === 'otro' && preg_match('#^https://[^\s]+$#', $next['directory_url']) !== 1) {
            throw ApiException::unprocessable('CFG-CERT-01', 'Escribe la dirección del directorio ACME de tu emisor; empieza con https://.', ['field' => 'directory_url']);
        }

        if ($next['wildcard_mode'] === 'manual' && $next['wildcard_owner'] === '') {
            throw ApiException::unprocessable('CFG-CERT-02', 'Con la renovación manual del comodín indica quién la hace: recibirá el recordatorio antes de que venza.', ['field' => 'wildcard_owner']);
        }

        $changes = array_filter(array_map(fn (string $field): ?array => (string) $before[$field] !== (string) $next[$field] ? [(string) $before[$field] ?: null, (string) $next[$field] ?: null] : null, array_combine(array_keys(self::LABELS), array_keys(self::LABELS))));

        if ($changes === []) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($next, $changes, $actor): void {
            $this->settings->save(array_intersect_key($next, AcmeSettings::DEFAULTS), (string) $actor->getKey());

            foreach ($changes as $field => [$old, $new]) {
                $this->session->log(self::ENTITY, self::LABELS[$field], 'actualizar', $old, $new, $actor);
            }
        });

        return $this->overview();
    }

    public function test(PlatformUser $actor): array
    {
        $problems = $this->store->problems();

        if ($this->settings->email() === '') {
            $problems[] = 'Falta el correo de contacto del emisor.';
        }

        $issuer = null;

        try {
            $this->client->directory();
            $issuer = parse_url($this->settings->directoryUrl(), PHP_URL_HOST);
        } catch (AcmeException $e) {
            $problems[] = $e->getMessage();
        }

        $ok = $problems === [];
        $message = $ok ? "El emisor {$issuer} responde y las carpetas del servidor admiten escritura." : implode(' ', $problems);
        $this->settings->recordTest($ok, $message, (string) $actor->getKey());
        $this->session->log(self::ENTITY, 'Prueba del emisor', 'probar', null, $ok ? 'correcta' : mb_substr($message, 0, 200), $actor);

        return ['ok' => $ok, 'message' => $message, 'overview' => $this->overview()];
    }
}
