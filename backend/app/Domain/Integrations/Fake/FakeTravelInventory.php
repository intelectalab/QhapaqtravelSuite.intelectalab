<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Fake;

use App\Domain\Integrations\Contracts\TravelInventory;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Quotes\Support\ThirdPartyPricing;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class FakeTravelInventory implements TravelInventory
{
    public static array $overrides = [];

    private const PROVIDERS = ['aereo' => 'amadeus', 'hotel' => 'hotelbeds', 'auto' => 'otro', 'seguro' => 'otro'];

    private const CARRIERS = ['LATAM', 'Sky Airline', 'JetSMART'];

    private const HOTELS = ['Casa Andina Premium', 'Tierra Viva', 'Novotel', 'Costa del Sol'];

    private const CARS = ['Hertz · SUV 4x4', 'Budget · sedán', 'Avis · camioneta 7 plazas'];

    private const INSURERS = ['Assist Card · Plan Viajero', 'Rimac · Viaje Seguro', 'Universal Assistance · Classic'];

    private const BASE = ['aereo' => 180, 'hotel' => 95, 'auto' => 60, 'seguro' => 18];

    private const HOLD_HOURS = ['aereo' => 72, 'otro' => 168];

    private const FREE_DAYS = 3;

    public function __construct(private readonly ?string $currency = null) {}

    public function kinds(): array
    {
        return IntegrationReadiness::enforced() ? [] : array_keys(self::PROVIDERS);
    }

    public function search(array $criteria): array
    {
        if (IntegrationReadiness::enforced()) {
            return [];
        }

        $kind = (string) $criteria['kind'];

        return array_map(fn (int $index) => $this->offer($kind, $criteria, $index), [0, 1, 2]);
    }

    public function find(string $provider, string $offerRef): ?array
    {
        if (IntegrationReadiness::enforced()) {
            return null;
        }

        if (preg_match('/^SBX-([a-z]+)-(\d)-([A-Za-z0-9_-]+)$/', $offerRef, $match) !== 1 || ! isset(self::PROVIDERS[$match[1]])) {
            return null;
        }

        $criteria = json_decode((string) base64_decode(strtr($match[3], '-_', '+/')), true);

        if (! is_array($criteria)) {
            return null;
        }

        $expanded = ['kind' => $match[1], 'origin' => $criteria['o'] ?? '', 'destination' => $criteria['d'] ?? '', 'date_from' => $criteria['f'] ?? '', 'date_to' => $criteria['t'] ?? '', 'pax' => (int) ($criteria['p'] ?? 1), 'currency' => $criteria['c'] ?? 'USD'];
        $offer = $this->offer($match[1], $expanded, (int) $match[2]);

        return $offer['provider'] === $provider ? $offer : null;
    }

    public function hold(string $provider, string $offerRef): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::unavailable('travel_inventory')) !== null) {
            return $unavailable;
        }

        $offer = $this->find($provider, $offerRef);

        if ($offer === null) {
            return AdapterResult::permanent('El proveedor ya no tiene esta oferta.');
        }

        $until = now()->addHours($offer['kind'] === 'aereo' ? self::HOLD_HOURS['aereo'] : self::HOLD_HOURS['otro']);

        return AdapterResult::success('retenida', null, ['expires_at' => $until->toIso8601String(), 'net_amount' => $offer['net_amount'], 'cancellation_policies' => $offer['cancellation_policies'], 'simulated' => true]);
    }

    public function issue(string $provider, string $offerRef, string $idempotencyKey, array $booking = []): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::unavailable('travel_inventory')) !== null) {
            return $unavailable;
        }

        $offer = $this->find($provider, $offerRef);

        if ($offer === null) {
            return AdapterResult::permanent('El proveedor ya no tiene esta oferta.');
        }

        $pnr = mb_strtoupper(substr(strtr(base64_encode(hash('sha256', $provider.'|'.$offerRef.'|'.$idempotencyKey, true)), '+/=', 'XYZ'), 0, 6));

        return AdapterResult::success('emitida', $pnr, ['net_amount' => $offer['net_amount'], 'currency' => $offer['currency'], 'simulated' => true]);
    }

    public function void(string $provider, string $reference): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::unavailable('travel_inventory')) !== null) {
            return $unavailable;
        }

        return AdapterResult::success('anulada', $reference, ['simulated' => true]);
    }

    public function cancel(string $provider, string $reference, bool $simulate = false): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::unavailable('travel_inventory')) !== null) {
            return $unavailable;
        }

        $override = self::$overrides[$reference] ?? [];

        if (($override['cancel_error'] ?? null) !== null) {
            return AdapterResult::transient((string) $override['cancel_error']);
        }

        $row = $this->issued($reference);

        if ($row === null) {
            return AdapterResult::permanent('El proveedor no encuentra la reserva '.$reference.'.');
        }

        $penalty = ThirdPartyPricing::penaltyAt((array) json_decode((string) $row->cancellation_policies, true), now());

        return AdapterResult::success($simulate ? 'simulada' : 'anulada', $simulate ? null : 'CXL-'.$reference, ['penalty' => (string) $penalty, 'currency' => $row->provider_currency, 'simulated' => true]);
    }

    public function booking(string $provider, string $reference): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::unavailable('travel_inventory')) !== null) {
            return $unavailable;
        }

        $row = $this->issued($reference);

        if ($row === null) {
            return AdapterResult::permanent('El proveedor no encuentra la reserva '.$reference.'.');
        }

        $override = self::$overrides[$reference] ?? [];

        return AdapterResult::success((string) ($override['status'] ?? ($row->status === 'anulada' ? 'cancelada' : 'confirmada')), $reference, [
            'net_amount' => (string) ($override['net_amount'] ?? $row->provider_net_amount),
            'currency' => (string) ($override['currency'] ?? $row->provider_currency),
            'simulated' => true,
        ]);
    }

    public function healthcheck(): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::health('travel_inventory')) !== null) {
            return $unavailable;
        }

        return AdapterResult::success('ok', null, ['simulated' => true]);
    }

    private function issued(string $reference): ?object
    {
        return DB::table('quote_external_offers')->where('pnr', $reference)->orderByDesc('updated_at')->first(['status', 'provider_net_amount', 'provider_currency', 'cancellation_policies']);
    }

    private function offer(string $kind, array $criteria, int $index): array
    {
        $currency = $this->currency ?? (string) $criteria['currency'];
        $compact = ['o' => (string) ($criteria['origin'] ?? ''), 'd' => (string) $criteria['destination'], 'f' => (string) $criteria['date_from'], 't' => (string) ($criteria['date_to'] ?? ''), 'p' => (int) $criteria['pax'], 'c' => $currency];
        $ref = 'SBX-'.$kind.'-'.$index.'-'.rtrim(strtr(base64_encode((string) json_encode($compact)), '+/', '-_'), '=');
        $seed = crc32($ref);
        $nights = max(1, $compact['t'] !== '' ? (int) Carbon::parse($compact['f'])->diffInDays(Carbon::parse($compact['t'])) : 1);
        $units = match ($kind) {
            'hotel', 'auto' => $nights,
            default => 1,
        };
        $unit = BigDecimal::of(self::BASE[$kind] + ($seed % 60) + $index * 15);
        $net = $unit->multipliedBy($units)->multipliedBy($kind === 'auto' ? 1 : $compact['p']);
        $net = $currency === 'PEN' ? $net->multipliedBy('3.75') : $net;
        $net = $net->toScale(2, RoundingMode::HALF_UP);
        $refundable = $index !== 0;
        $start = Carbon::parse($compact['f'])->startOfDay();
        $firstNight = $net->dividedBy($units, 2, RoundingMode::HALF_UP);
        $policies = $refundable
            ? [['from' => $start->copy()->subDays(self::FREE_DAYS)->toIso8601String(), 'amount' => (string) $firstNight], ['from' => $start->toIso8601String(), 'amount' => (string) $net]]
            : [['from' => now()->toIso8601String(), 'amount' => (string) $net]];
        $label = match ($kind) {
            'aereo' => self::CARRIERS[$index % 3].' · '.mb_strtoupper(mb_substr($compact['o'] ?: 'LIM', 0, 3)).' → '.mb_strtoupper(mb_substr($compact['d'], 0, 3)).' · '.Carbon::parse($compact['f'])->format('d/m').' '.sprintf('%02d:%02d', 6 + ($seed % 12), ($seed % 4) * 15),
            'hotel' => self::HOTELS[($seed + $index) % 4].' '.$compact['d'].' · '.$nights.' '.($nights === 1 ? 'noche' : 'noches').' · '.($index === 2 ? 'suite' : 'doble'),
            'auto' => self::CARS[$index % 3].' · '.$nights.' '.($nights === 1 ? 'día' : 'días'),
            default => self::INSURERS[$index % 3].' · '.$compact['p'].' pax',
        };

        return [
            'provider' => self::PROVIDERS[$kind],
            'kind' => $kind,
            'offer_ref' => $ref,
            'summary' => $label,
            'net_amount' => (string) $net,
            'currency' => $currency,
            'refundable' => $refundable,
            'cancellation_policies' => $policies,
            'offer_expires_at' => now()->addMinutes($kind === 'aereo' ? 30 : 24 * 60)->toIso8601String(),
            'payload' => ['criteria' => $compact, 'units' => $units, 'refundable' => $refundable, 'simulated' => true],
        ];
    }
}
