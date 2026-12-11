<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\GoogleSignupSettings;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class UpdateGoogleSignup
{
    public const ENTITY = 'Alta con Google';

    public function __construct(private readonly GoogleSignupSettings $settings, private readonly PlatformSession $session) {}

    public function update(bool $enabled, string $clientId, ?string $secret, PlatformUser $actor): array
    {
        $clientId = trim($clientId);
        $secret = $secret === null || trim($secret) === '' ? null : trim($secret);
        $hasSecret = $secret !== null || $this->settings->secret() !== '';

        if ($enabled && ($clientId === '' || ! $hasSecret)) {
            throw ApiException::unprocessable('CFG-GOOGLE-01', 'Para encender el alta con Google guarda el ID de cliente y el secreto que da Google Cloud.', ['field' => $clientId === '' ? 'client_id' : 'client_secret']);
        }

        $changes = array_filter([
            'Estado' => $this->settings->enabled() === $enabled ? null : [$this->settings->enabled() ? 'encendido' : 'apagado', $enabled ? 'encendido' : 'apagado'],
            'ID de cliente' => $this->settings->clientId() === $clientId ? null : [$this->settings->clientId() ?: null, $clientId ?: null],
            'Secreto del cliente' => $secret === null || $secret === $this->settings->secret() ? null : [$this->settings->secret() === '' ? null : 'configurado', 'cambiado'],
        ]);

        if ($changes === []) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($enabled, $clientId, $secret, $changes, $actor): void {
            $this->settings->store($enabled, $clientId, $secret, (string) $actor->getKey());
            foreach ($changes as $field => [$before, $after]) {
                $this->session->log(self::ENTITY, $field, 'actualizar', $before, $after, $actor);
            }
        });

        return $this->settings->summary();
    }
}
