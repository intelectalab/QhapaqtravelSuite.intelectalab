<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters\Ota;

use App\Domain\Growth\Ota\OtaPlatformSettings;
use App\Domain\Integrations\Data\AdapterResult;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class ViatorAdapter
{
    public const LABEL = 'Viator';

    public const EVENTS = '/v2/notification/events';

    public function __construct(private readonly OtaPlatformSettings $settings) {}

    public function verify(string $supplierId, string $apiKey): AdapterResult
    {
        if (trim($supplierId) === '') {
            return AdapterResult::permanent('Escribe el Supplier ID que te asignó Viator.');
        }

        $today = now()->toDateString();

        return OtaHttp::call(self::LABEL, fn (): Response => $this->client($apiKey)->post($this->base().self::EVENTS, [
            'supplierId' => $supplierId,
            'updateType' => ['AVAILABILITY'],
            'productOptionIds' => [],
            'startDate' => $today,
            'endDate' => $today,
        ]), fn (): AdapterResult => AdapterResult::success('conectado', $supplierId));
    }

    public function pushAvailability(string $supplierId, string $apiKey, array $listings): AdapterResult
    {
        $options = array_values(array_unique(array_filter(array_map(fn (array $listing): string => (string) ($listing['ota_option_ref'] ?: $listing['ota_product_ref']), $listings))));

        if ($options === []) {
            return AdapterResult::success('sin_cambios', null, ['listings' => 0]);
        }

        $dates = array_merge(...array_map(fn (array $listing): array => array_column($listing['slots'] ?? [], 'date'), $listings));
        $from = $dates === [] ? now()->toDateString() : min($dates);
        $to = $dates === [] ? $from : max($dates);

        return OtaHttp::call(self::LABEL, fn (): Response => $this->client($apiKey)->post($this->base().self::EVENTS, [
            'supplierId' => $supplierId,
            'updateType' => ['AVAILABILITY', 'PRICING', 'CAPACITY'],
            'productOptionIds' => $options,
            'startDate' => $from,
            'endDate' => $to,
        ]), fn (): AdapterResult => AdapterResult::success('sincronizado', null, ['listings' => count($listings), 'options' => count($options)]));
    }

    private function base(): string
    {
        return (string) $this->settings->baseUrl('viator');
    }

    private function client(string $apiKey): PendingRequest
    {
        return Http::timeout(OtaHttp::TIMEOUT)->acceptJson()->asJson()->withHeaders(['X-Api-Key' => $apiKey]);
    }
}
