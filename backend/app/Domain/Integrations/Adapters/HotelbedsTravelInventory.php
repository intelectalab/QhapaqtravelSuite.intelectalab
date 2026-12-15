<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Integrations\Contracts\TravelInventory;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Platform\Support\TravelInventorySettings;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Money\Decimal;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;

final class HotelbedsTravelInventory implements TravelInventory
{
    public const PROVIDER = 'hotelbeds';

    public const MAX_ROOMS = 9;

    public const MAX_HOTELS = 15;

    public const MAX_OFFERS = 12;

    public const TOLERANCE_PCT = '2.00';

    private const STATUS = ['CONFIRMED' => 'confirmada', 'CANCELLED' => 'cancelada', 'PRECONFIRMED' => 'confirmada'];

    public function __construct(private readonly HotelbedsClient $client, private readonly TravelInventorySettings $settings) {}

    public function kinds(): array
    {
        return $this->client->ready() ? ['hotel'] : [];
    }

    public function search(array $criteria): array
    {
        if (($criteria['kind'] ?? null) !== 'hotel' || ! $this->client->ready()) {
            return [];
        }

        $where = HotelbedsDestinations::resolve((string) $criteria['destination']);

        if ($where === null) {
            throw ApiException::unprocessable('DESTINATION_UNKNOWN', 'Hotelbeds no reconoce «'.mb_substr((string) $criteria['destination'], 0, 60).'». Escribe una de estas ciudades: '.implode(', ', array_slice(HotelbedsDestinations::names(), 0, 12)).', o el código de destino de Hotelbeds en tres letras.');
        }

        $checkIn = Carbon::parse((string) $criteria['date_from'])->toDateString();
        $checkOut = ! empty($criteria['date_to']) && (string) $criteria['date_to'] > $checkIn ? Carbon::parse((string) $criteria['date_to'])->toDateString() : Carbon::parse($checkIn)->addDay()->toDateString();
        $pax = max(1, (int) $criteria['pax']);
        $rooms = (int) ($criteria['rooms'] ?? 1) > 1 ? (int) $criteria['rooms'] : (int) ceil($pax / 2);

        if ($rooms > self::MAX_ROOMS) {
            throw ApiException::unprocessable('GROUP_TOO_LARGE', 'Hotelbeds cotiza hasta '.self::MAX_ROOMS.' habitaciones por búsqueda. Para grupos más grandes pide una tarifa de grupo al proveedor o busca por partes.');
        }

        $response = $this->client->post('hotels', [
            'stay' => ['checkIn' => $checkIn, 'checkOut' => $checkOut],
            'occupancies' => [['rooms' => $rooms, 'adults' => max(1, (int) ceil($pax / $rooms)), 'children' => 0]],
            ...$where,
            'filter' => ['maxHotels' => self::MAX_HOTELS, 'maxRatesPerRoom' => 2],
        ]);

        if ($response instanceof AdapterResult || ! $response->successful()) {
            $failure = $response instanceof AdapterResult ? $response : HotelbedsClient::failure($response);

            throw ApiException::unprocessable('OFFER_SEARCH_FAILED', 'No pudimos buscar en Hotelbeds: '.rtrim((string) $failure->message, '. ').'.');
        }

        $nights = (int) Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut));
        $compact = ['o' => '', 'd' => (string) $criteria['destination'], 'f' => $checkIn, 't' => $checkOut, 'p' => $pax, 'c' => ''];
        $offers = [];

        foreach ((array) $response->json('hotels.hotels', []) as $hotel) {
            foreach ((array) ($hotel['rooms'] ?? []) as $room) {
                foreach ((array) ($room['rates'] ?? []) as $rate) {
                    $offer = $this->offer((array) $hotel, (array) $room, (array) $rate, $nights, $compact);

                    if ($offer !== null) {
                        $offers[] = $offer;
                    }
                }
            }
        }

        usort($offers, fn (array $a, array $b): int => Decimal::of($a['net_amount'])->compareTo(Decimal::of($b['net_amount'])));

        return array_slice($offers, 0, self::MAX_OFFERS);
    }

    public function find(string $provider, string $offerRef): ?array
    {
        if ($provider !== self::PROVIDER) {
            return null;
        }

        $response = $this->checkRate($offerRef);

        return $response instanceof AdapterResult ? null : $this->checked($response, $offerRef);
    }

    public function hold(string $provider, string $offerRef): AdapterResult
    {
        $response = $this->checkRate($offerRef);

        if ($response instanceof AdapterResult) {
            return $response;
        }

        $offer = $this->checked($response, $offerRef);

        if ($offer === null) {
            return AdapterResult::permanent('Hotelbeds ya no tiene esta tarifa.');
        }

        return AdapterResult::success('revalidada', null, [
            'expires_at' => now()->addMinutes($this->settings->offerMinutes())->toIso8601String(),
            'net_amount' => $offer['net_amount'],
            'cancellation_policies' => $offer['cancellation_policies'],
            'hold' => 'sin_retencion',
        ]);
    }

    public function issue(string $provider, string $offerRef, string $idempotencyKey, array $booking = []): AdapterResult
    {
        $response = $this->checkRate($offerRef);

        if ($response instanceof AdapterResult) {
            return $response;
        }

        $rate = (array) $response->json('hotel.rooms.0.rates.0', []);
        $holder = (array) ($booking['holder'] ?? []);
        $name = trim((string) ($holder['name'] ?? '')) ?: 'Cliente';
        $surname = trim((string) ($holder['surname'] ?? '')) ?: $name;
        $created = $this->client->post('bookings', [
            'holder' => ['name' => $name, 'surname' => $surname],
            'rooms' => [['rateKey' => (string) ($rate['rateKey'] ?? $offerRef), 'paxes' => [['roomId' => 1, 'type' => 'AD', 'name' => $name, 'surname' => $surname]]]],
            'clientReference' => mb_substr((string) ($booking['reference'] ?? substr(hash('sha256', $idempotencyKey), 0, 20)), 0, 20),
            'remark' => mb_substr((string) ($booking['remark'] ?? ''), 0, 200),
            'tolerance' => (float) self::TOLERANCE_PCT,
        ]);

        if ($created instanceof AdapterResult) {
            return $created;
        }

        if (! $created->successful() || (string) $created->json('booking.reference') === '') {
            return HotelbedsClient::failure($created);
        }

        return AdapterResult::success('emitida', (string) $created->json('booking.reference'), [
            'net_amount' => $this->amount($created->json('booking.totalNet')),
            'currency' => (string) $created->json('booking.currency'),
            'status' => self::STATUS[(string) $created->json('booking.status')] ?? 'confirmada',
        ]);
    }

    public function void(string $provider, string $reference): AdapterResult
    {
        if (str_contains($reference, '|')) {
            return AdapterResult::success('liberada', null, ['hold' => 'sin_retencion']);
        }

        return $this->cancel($provider, $reference);
    }

    public function cancel(string $provider, string $reference, bool $simulate = false): AdapterResult
    {
        $response = $this->client->delete('bookings/'.rawurlencode($reference), ['cancellationFlag' => $simulate ? 'SIMULATION' : 'CANCELLATION']);

        if ($response instanceof AdapterResult) {
            return $response;
        }

        if (! $response->successful()) {
            return HotelbedsClient::failure($response);
        }

        $penalty = $response->json('booking.hotel.cancellationAmount') ?? $response->json('booking.cancellationAmount');

        return AdapterResult::success($simulate ? 'simulada' : 'anulada', $simulate ? null : (string) ($response->json('booking.cancellationReference') ?: $reference), array_filter([
            'penalty' => is_numeric($penalty) ? $this->amount($penalty) : null,
            'currency' => (string) $response->json('booking.currency'),
            'status' => self::STATUS[(string) $response->json('booking.status')] ?? null,
        ], fn (mixed $value): bool => $value !== null && $value !== ''));
    }

    public function booking(string $provider, string $reference): AdapterResult
    {
        $response = $this->client->get('bookings/'.rawurlencode($reference));

        if ($response instanceof AdapterResult) {
            return $response;
        }

        if (! $response->successful()) {
            return HotelbedsClient::failure($response);
        }

        return AdapterResult::success(self::STATUS[(string) $response->json('booking.status')] ?? 'confirmada', $reference, [
            'net_amount' => $this->amount($response->json('booking.totalNet')),
            'currency' => (string) $response->json('booking.currency'),
        ]);
    }

    public function healthcheck(): AdapterResult
    {
        return $this->client->status();
    }

    private function checkRate(string $rateKey): Response|AdapterResult
    {
        $response = $this->client->post('checkrates', ['rooms' => [['rateKey' => $rateKey]]]);

        if ($response instanceof AdapterResult) {
            return $response;
        }

        return $response->successful() && $response->json('hotel.rooms.0.rates.0') !== null ? $response : HotelbedsClient::failure($response);
    }

    private function checked(Response $response, string $offerRef): ?array
    {
        $hotel = (array) $response->json('hotel', []);
        $room = (array) ($hotel['rooms'][0] ?? []);
        $rate = (array) ($room['rates'][0] ?? []);
        $checkIn = (string) ($hotel['checkIn'] ?? '');
        $checkOut = (string) ($hotel['checkOut'] ?? '');

        if ($checkIn === '' || $checkOut === '') {
            return null;
        }

        $nights = max(1, (int) Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut)));
        $offer = $this->offer($hotel, $room, [...$rate, 'rateKey' => $offerRef], $nights, ['o' => '', 'd' => (string) ($hotel['destinationName'] ?? ''), 'f' => $checkIn, 't' => $checkOut, 'p' => (int) ($rate['adults'] ?? 1) * (int) ($rate['rooms'] ?? 1), 'c' => '']);

        return $offer;
    }

    private function offer(array $hotel, array $room, array $rate, int $nights, array $compact): ?array
    {
        $currency = mb_strtoupper((string) ($hotel['currency'] ?? ''));
        $net = $rate['net'] ?? null;
        $rateKey = (string) ($rate['rateKey'] ?? '');

        if (! in_array($currency, ['USD', 'PEN'], true) || ! is_numeric($net) || $rateKey === '' || mb_strlen($rateKey) > 1000) {
            return null;
        }

        $policies = array_values(array_filter(array_map(fn (mixed $policy): ?array => is_array($policy) && isset($policy['from'], $policy['amount']) && is_numeric($policy['amount'])
            ? ['from' => Carbon::parse((string) $policy['from'])->toIso8601String(), 'amount' => $this->amount($policy['amount'])]
            : null, (array) ($rate['cancellationPolicies'] ?? []))));
        $refundable = mb_strtoupper((string) ($rate['rateClass'] ?? '')) !== 'NRF';
        $parts = array_filter([
            (string) ($hotel['name'] ?? 'Hotel'),
            isset($hotel['categoryName']) ? (string) $hotel['categoryName'] : null,
            isset($room['name']) ? mb_convert_case(mb_strtolower((string) $room['name']), MB_CASE_TITLE) : null,
            isset($rate['boardName']) ? mb_convert_case(mb_strtolower((string) $rate['boardName']), MB_CASE_TITLE) : null,
            $nights.' '.($nights === 1 ? 'noche' : 'noches'),
        ]);

        return [
            'provider' => self::PROVIDER,
            'kind' => 'hotel',
            'offer_ref' => $rateKey,
            'summary' => mb_substr(implode(' · ', $parts), 0, 300),
            'net_amount' => $this->amount($net),
            'currency' => $currency,
            'refundable' => $refundable,
            'cancellation_policies' => $policies,
            'offer_expires_at' => now()->addMinutes($this->settings->offerMinutes())->toIso8601String(),
            'payload' => [
                'criteria' => [...$compact, 'c' => $currency],
                'units' => $nights,
                'refundable' => $refundable,
                'hotel_code' => $hotel['code'] ?? null,
                'rate_type' => $rate['rateType'] ?? null,
                'payment_type' => $rate['paymentType'] ?? null,
                'rooms' => $rate['rooms'] ?? null,
                'adults' => $rate['adults'] ?? null,
            ],
        ];
    }

    private function amount(mixed $value): string
    {
        return (string) Decimal::round2(is_numeric($value) ? (string) $value : '0');
    }
}
