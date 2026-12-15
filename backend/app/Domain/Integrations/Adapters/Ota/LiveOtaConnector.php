<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters\Ota;

use App\Domain\Growth\Ota\OtaPlatformSettings;
use App\Domain\Integrations\Contracts\OtaConnector;
use App\Domain\Integrations\Data\AdapterResult;

final class LiveOtaConnector implements OtaConnector
{
    public function __construct(
        private readonly ViatorAdapter $viator,
        private readonly GetYourGuideAdapter $getYourGuide,
        private readonly OtaPlatformSettings $settings,
    ) {}

    public function verify(string $ota, string $accountRef, string $credentials): AdapterResult
    {
        if (($refused = $this->refused($ota)) !== null) {
            return $refused;
        }

        return match ($ota) {
            'viator' => $this->viator->verify($accountRef, $credentials),
            'getyourguide' => $this->getYourGuide->verify(),
            default => AdapterResult::success('conectado'),
        };
    }

    public function pushAvailability(string $ota, string $accountRef, string $credentials, array $listings): AdapterResult
    {
        if (($refused = $this->refused($ota)) !== null) {
            return $refused;
        }

        return match ($ota) {
            'viator' => $this->viator->pushAvailability($accountRef, $credentials, $listings),
            'getyourguide' => $this->getYourGuide->pushAvailability($listings),
            'civitatis' => AdapterResult::success('consulta', null, ['listings' => count($listings), 'message' => 'Civitatis consulta la disponibilidad cada pocas horas.']),
            default => AdapterResult::success('sin_envio', null, ['listings' => count($listings)]),
        };
    }

    public function healthcheck(): AdapterResult
    {
        return AdapterResult::success('ok', null, ['enabled' => array_values(array_filter(['viator', 'getyourguide', 'civitatis'], fn (string $ota): bool => $this->settings->enabled($ota)))]);
    }

    private function refused(string $ota): ?AdapterResult
    {
        return in_array($ota, ['viator', 'getyourguide', 'civitatis'], true) && ! $this->settings->enabled($ota)
            ? AdapterResult::permanent('La plataforma aún no activa la conexión con esta OTA.')
            : null;
    }
}
