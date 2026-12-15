<?php

declare(strict_types=1);

namespace App\Domain\Growth\Http\Controllers;

use App\Domain\Growth\Ota\OtaPlatformSettings;
use App\Domain\Growth\Ota\Supplier\OtaRefusal;
use App\Domain\Growth\Ota\Supplier\OtaSupplierApi;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class ViatorSupplierController
{
    private const LEGACY_CODES = [
        'AUTHORIZATION_FAILURE' => 'TGDS0002',
        'INVALID_PRODUCT' => 'TGDS0012',
        'VALIDATION_FAILURE' => 'TGDS0005',
        'NO_AVAILABILITY' => 'TGDS0036',
        'INVALID_RESERVATION' => 'TGDS0036',
        'INVALID_BOOKING' => 'TGDS0022',
        'BOOKING_ALREADY_CANCELED' => 'TGDS0022',
        'BOOKING_IN_PAST' => 'TGDS0022',
        'INTERNAL_SYSTEM_FAILURE' => 'TGDS0001',
    ];

    private const REJECTIONS = [
        'NO_AVAILABILITY' => 'NOT_AVAILABLE',
        'INVALID_RESERVATION' => 'NOT_AVAILABLE',
        'BOOKING_IN_PAST' => 'PAST_TOUR_DATE',
        'BOOKING_ALREADY_CANCELED' => 'OTHER',
    ];

    public function __construct(private readonly OtaSupplierApi $api, private readonly OtaPlatformSettings $settings) {}

    public function check(Request $request): JsonResponse
    {
        return $this->modern($request, function (string $tenant, string $code) use ($request): array {
            $date = $this->required($request->input('travelDate'));
            $travelers = max(1, (int) $request->input('totalTravelers', 1));
            $options = array_values(array_filter((array) $request->input('productOptions', []), 'is_array'));

            return ['productOptions' => array_map(function (array $option) use ($tenant, $code, $date, $travelers): array {
                $id = $this->required($option['productOptionId'] ?? null);
                $slots = $this->api->availability($tenant, $code, $id, null, $date, $date);

                return ['productOptionId' => $id, 'currency' => $slots[0]['currency'] ?? null, 'events' => array_map(fn (array $slot): array => $this->event($slot, $travelers), $slots)];
            }, $options)];
        });
    }

    public function calendar(Request $request): JsonResponse
    {
        return $this->modern($request, function (string $tenant, string $code) use ($request): array {
            $from = $this->required($request->input('startDate'));
            $to = $this->required($request->input('endDate'));

            return ['productOptions' => array_map(function (mixed $id) use ($tenant, $code, $from, $to): array {
                $slots = $this->api->availability($tenant, $code, (string) $id, null, $from, $to);
                $dates = [];

                foreach ($slots as $slot) {
                    $dates[$slot['date']][] = $this->event($slot, 1);
                }

                return [
                    'productOptionId' => (string) $id,
                    'currency' => $slots[0]['currency'] ?? null,
                    'dates' => array_map(fn (string $date, array $events): array => ['date' => $date, 'events' => $events], array_keys($dates), array_values($dates)),
                ];
            }, (array) $request->input('productOptionIds', []))];
        });
    }

    public function reserve(Request $request): JsonResponse
    {
        return $this->modern($request, function (string $tenant, string $code) use ($request): array {
            $option = $this->required($request->input('productOptionId'));
            $date = $this->required($request->input('travelDate'));
            $reference = (string) $request->input('bookingReference', '');

            try {
                $hold = $this->api->reserve($tenant, $code, [
                    'product_ref' => $option,
                    'date' => $date,
                    'time' => $request->input('startTime'),
                    'pax' => (int) $request->input('totalTravelers', 0),
                    'ota_ref' => $reference,
                ], 'viator:reserve:'.($reference !== '' ? $reference : sha1((string) $request->getContent())));
            } catch (OtaRefusal $refusal) {
                if (! in_array($refusal->reason, ['NO_AVAILABILITY', 'BOOKING_IN_PAST'], true)) {
                    throw $refusal;
                }

                return ['status' => 'NOT_RESERVED', 'reason' => $refusal->reason === 'BOOKING_IN_PAST' ? 'PAST_CUTOFF_DATE' : 'SOLD_OUT', 'message' => $refusal->getMessage()];
            }

            return ['status' => 'RESERVED', 'expiration' => $hold['expires_at'], 'reference' => $hold['reference'], 'currency' => $hold['currency'], 'price' => $hold['price'] === null ? null : ['unitPrice' => $hold['price']]];
        });
    }

    public function tourList(Request $request): JsonResponse
    {
        return $this->legacy($request, 'TourListResponse', function (string $tenant, string $code): array {
            $tours = [];

            foreach ($this->api->products($tenant, $code) as $product) {
                $tours[$product['ref']] ??= ['SupplierProductCode' => $product['ref'], 'SupplierProductName' => $product['name'], 'TourOption' => []];
                $tours[$product['ref']]['TourOption'][] = ['SupplierOptionCode' => $product['option'] ?? $product['ref'], 'OptionName' => $product['name'], 'productOptionId' => $product['option'] ?? $product['ref']];
            }

            return ['Tour' => array_values($tours)];
        });
    }

    public function booking(Request $request): JsonResponse
    {
        return $this->legacy($request, 'BookingResponse', function (string $tenant, string $code, array $data): array {
            $reference = $this->required($data['BookingReference'] ?? null);
            $option = (array) ($data['TourOptions'] ?? []);
            $travelers = array_map(fn (array $traveler): array => ['name' => trim(($traveler['GivenName'] ?? '').' '.($traveler['Surname'] ?? ''))], array_values(array_filter((array) ($data['Traveller'] ?? []), 'is_array')));
            $contact = (array) ($data['ContactDetail'] ?? []);

            if ($travelers !== []) {
                $travelers[0] = [...$travelers[0], 'email' => $contact['ContactValue'] ?? null];
            }

            try {
                $booking = $this->api->book($tenant, $code, [
                    'product_ref' => $this->required($data['SupplierProductCode'] ?? null),
                    'option_ref' => $option['SupplierOptionCode'] ?? null,
                    'date' => substr($this->required($data['TravelDate'] ?? null), 0, 10),
                    'time' => $option['TourDepartureTime'] ?? null,
                    'pax' => (int) ($data['TravellerMix']['Total'] ?? count($travelers)),
                    'ota_ref' => $reference,
                    'hold_ref' => $data['AvailabilityHoldReference'] ?? null,
                    'travelers' => $travelers,
                    'comment' => $data['SpecialRequirement'] ?? null,
                ], "viator:book:{$reference}");
            } catch (OtaRefusal $refusal) {
                if (! isset(self::REJECTIONS[$refusal->reason]) && $refusal->reason !== 'INVALID_BOOKING') {
                    throw $refusal;
                }

                return ['BookingReference' => $reference, 'TransactionStatus' => ['Status' => 'REJECTED', 'RejectionReason' => self::REJECTIONS[$refusal->reason] ?? 'OTHER', 'RejectionReasonDetails' => $refusal->getMessage()]];
            }

            return ['BookingReference' => $reference, 'TransactionStatus' => ['Status' => 'CONFIRMED'], 'SupplierConfirmationNumber' => $booking['reference']];
        });
    }

    public function cancellation(Request $request): JsonResponse
    {
        return $this->legacy($request, 'BookingCancellationResponse', function (string $tenant, string $code, array $data): array {
            $reference = $this->required($data['BookingReference'] ?? null);

            try {
                $this->api->cancel($tenant, $code, $reference, mb_substr('Cancelada en Viator. '.($data['Reason'] ?? ''), 0, 300), "viator:cancel:{$reference}");
            } catch (OtaRefusal $refusal) {
                if (! isset(self::REJECTIONS[$refusal->reason]) && $refusal->reason !== 'INVALID_BOOKING') {
                    throw $refusal;
                }

                return ['BookingReference' => $reference, 'TransactionStatus' => ['Status' => 'REJECTED', 'RejectionReason' => self::REJECTIONS[$refusal->reason] ?? 'OTHER', 'RejectionReasonDetails' => $refusal->getMessage()]];
            }

            return ['BookingReference' => $reference, 'TransactionStatus' => ['Status' => 'CONFIRMED']];
        });
    }

    public function amendment(Request $request): JsonResponse
    {
        return $this->legacy($request, 'BookingAmendmentResponse', fn (string $tenant, string $code, array $data): array => [
            'BookingReference' => $data['BookingReference'] ?? null,
            'TransactionStatus' => ['Status' => 'REJECTED', 'RejectionReason' => 'OTHER', 'RejectionReasonDetails' => 'Los cambios se gestionan cancelando y volviendo a reservar.'],
        ]);
    }

    private function modern(Request $request, Closure $fn): JsonResponse
    {
        try {
            [$tenant, $code] = $this->enter((string) $request->input('supplierId', ''), (string) $request->header('X-Api-Key', ''));

            return response()->json($fn($tenant, $code));
        } catch (OtaRefusal $refusal) {
            $status = match ($refusal->reason) {
                'AUTHORIZATION_FAILURE' => 401,
                'INTERNAL_SYSTEM_FAILURE' => 500,
                default => 422,
            };

            return response()->json(['code' => $refusal->reason, 'message' => $refusal->getMessage()], $status);
        } catch (Throwable $error) {
            report($error);

            return response()->json(['code' => 'INTERNAL_SYSTEM_FAILURE', 'message' => 'Error interno del sistema de reservas.'], 500);
        }
    }

    private function legacy(Request $request, string $type, Closure $fn): JsonResponse
    {
        $data = (array) $request->input('data', []);
        $base = ['SupplierId' => $data['SupplierId'] ?? null, 'Timestamp' => now()->utc()->toIso8601String()];

        try {
            [$tenant, $code] = $this->enter((string) ($data['SupplierId'] ?? ''), (string) ($request->header('X-Api-Key') ?: ($data['ApiKey'] ?? '')));

            return response()->json(['responseType' => $type, 'data' => [...$base, 'RequestStatus' => ['Status' => 'SUCCESS'], ...$fn($tenant, $code, $data)]]);
        } catch (OtaRefusal $refusal) {
            return response()->json(['responseType' => $type, 'data' => [...$base, 'RequestStatus' => ['Status' => 'ERROR', 'Error' => ['ErrorCode' => self::LEGACY_CODES[$refusal->reason] ?? 'TGDS0001', 'ErrorMessage' => $refusal->getMessage()]]]]);
        } catch (Throwable $error) {
            report($error);

            return response()->json(['responseType' => $type, 'data' => [...$base, 'RequestStatus' => ['Status' => 'ERROR', 'Error' => ['ErrorCode' => 'TGDS0001', 'ErrorMessage' => 'Error interno del sistema de reservas.']]]]);
        }
    }

    private function enter(string $supplierId, string $apiKey): array
    {
        if (! $this->settings->ready('viator')) {
            throw OtaRefusal::of('AUTHORIZATION_FAILURE', 'La conexión con Viator no está activa en la plataforma.');
        }

        if ($apiKey === '') {
            throw OtaRefusal::of('AUTHORIZATION_FAILURE', 'Falta la API key.');
        }

        return $this->api->enter('viator', trim($supplierId), $apiKey);
    }

    private function event(array $slot, int $travelers): array
    {
        return [
            'status' => $slot['vacancies'] >= $travelers ? 'AVAILABLE' : 'SOLD_OUT',
            'startTime' => $slot['time'],
            'capacity' => $slot['vacancies'],
            'bookingCutoff' => 0,
            'price' => $slot['price'] === null ? null : ['unitPrice' => $slot['price'], 'currency' => $slot['currency']],
        ];
    }

    private function required(mixed $value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            throw OtaRefusal::of('VALIDATION_FAILURE', 'Faltan datos obligatorios en la solicitud.');
        }

        return $value;
    }
}
