<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters\Ota;

use App\Domain\Growth\Ota\OtaPlatformSettings;
use App\Domain\Integrations\Data\AdapterResult;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class GetYourGuideAdapter
{
    public const LABEL = 'GetYourGuide';

    public const NOTIFY = '/1/notify-availability-update';

    public const DEALS = '/1/deals';

    public const MAX_VACANCIES = 5000;

    public function __construct(private readonly OtaPlatformSettings $settings) {}

    public function verify(): AdapterResult
    {
        if ($this->settings->missing('getyourguide') !== []) {
            return AdapterResult::permanent('Falta configurar la cuenta de GetYourGuide de la plataforma.');
        }

        return OtaHttp::call(self::LABEL, fn (): Response => $this->client()->get($this->base().self::DEALS), fn (): AdapterResult => AdapterResult::success('conectado'));
    }

    public function pushAvailability(array $listings): AdapterResult
    {
        if ($this->settings->missing('getyourguide') !== []) {
            return AdapterResult::permanent('Falta configurar la cuenta de GetYourGuide de la plataforma.');
        }

        $sent = 0;

        foreach ($listings as $listing) {
            $result = OtaHttp::call(self::LABEL, fn (): Response => $this->client()->post($this->base().self::NOTIFY, [
                'data' => ['productId' => (string) $listing['ota_product_ref'], 'availabilities' => self::availabilities($listing['slots'] ?? [])],
            ]), fn (): AdapterResult => AdapterResult::success('sincronizado'));

            if (! $result->ok) {
                return $result;
            }

            $sent++;
        }

        return AdapterResult::success('sincronizado', null, ['listings' => $sent]);
    }

    public static function availabilities(array $slots): array
    {
        return array_map(fn (array $slot): array => [
            'dateTime' => $slot['start'],
            'vacancies' => min(self::MAX_VACANCIES, max(0, (int) $slot['vacancies'])),
            'cutoffSeconds' => (int) ($slot['cutoff_seconds'] ?? 0),
            ...($slot['price'] === null ? [] : [
                'currency' => $slot['currency'],
                'pricesByCategory' => ['retailPrices' => [['category' => 'ADULT', 'price' => self::minor((string) $slot['price'])]]],
            ]),
        ], $slots);
    }

    public static function minor(string $amount): int
    {
        return BigDecimal::of($amount)->multipliedBy(100)->toScale(0, RoundingMode::HALF_UP)->toInt();
    }

    private function base(): string
    {
        return (string) $this->settings->baseUrl('getyourguide');
    }

    private function client(): PendingRequest
    {
        return Http::timeout(OtaHttp::TIMEOUT)->acceptJson()->asJson()
            ->withBasicAuth($this->settings->secret('getyourguide', 'outbound_user'), $this->settings->secret('getyourguide', 'outbound_password'));
    }
}
