<?php

declare(strict_types=1);

namespace App\Domain\Growth\Http\Controllers;

use App\Domain\Growth\Ota\OtaPlatformSettings;
use App\Domain\Growth\Ota\OtaRoutes;
use App\Domain\Growth\Ota\Supplier\OtaRefusal;
use App\Domain\Growth\Ota\Supplier\OtaSupplierApi;
use App\Domain\Integrations\Adapters\Ota\GetYourGuideAdapter;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

final class OctoSupplierController
{
    public const OTA = 'civitatis';

    public const UNIT = 'adult';

    private const ERRORS = [
        'AUTHORIZATION_FAILURE' => ['UNAUTHORIZED', 401],
        'INVALID_PRODUCT' => ['INVALID_PRODUCT_ID', 400],
        'VALIDATION_FAILURE' => ['BAD_REQUEST', 400],
        'NO_AVAILABILITY' => ['UNPROCESSABLE_ENTITY', 400],
        'INVALID_RESERVATION' => ['INVALID_BOOKING_UUID', 400],
        'INVALID_BOOKING' => ['INVALID_BOOKING_UUID', 400],
        'BOOKING_ALREADY_CANCELED' => ['UNPROCESSABLE_ENTITY', 400],
        'BOOKING_IN_PAST' => ['UNPROCESSABLE_ENTITY', 400],
        'INTERNAL_SYSTEM_FAILURE' => ['INTERNAL_SERVER_ERROR', 500],
    ];

    public function __construct(private readonly OtaSupplierApi $api, private readonly OtaPlatformSettings $settings) {}

    public function health(Request $request): JsonResponse
    {
        return $this->answer($request, fn (): array => ['status' => 'ok', 'utcTime' => now()->utc()->toIso8601String()]);
    }

    public function products(Request $request): JsonResponse
    {
        return $this->answer($request, fn (string $tenant, string $code): array => array_map(fn (array $product): array => $this->present($product), $this->api->products($tenant, $code)));
    }

    public function product(Request $request, string $id): JsonResponse
    {
        return $this->answer($request, function (string $tenant, string $code) use ($id): array {
            $product = collect($this->api->products($tenant, $code))->firstWhere('ref', $id) ?? throw OtaRefusal::of('INVALID_PRODUCT', 'El producto no está publicado en este canal.');

            return $this->present($product);
        });
    }

    public function availability(Request $request): JsonResponse
    {
        return $this->answer($request, function (string $tenant, string $code) use ($request): array {
            $productId = $this->required($request->input('productId'));
            $from = $this->required($request->input('localDateStart', $request->input('localDate')));
            $to = (string) $request->input('localDateEnd', $from);
            $pricing = str_contains((string) $request->header('Octo-Capabilities', $request->header('Capabilities', '')), 'pricing');

            return array_map(fn (array $slot): array => $this->slot($slot, $pricing), $this->api->availability($tenant, $code, $productId, $this->option($request->input('optionId')), $from, $to));
        });
    }

    public function hold(Request $request): JsonResponse
    {
        return $this->answer($request, function (string $tenant, string $code) use ($request): array {
            $uuid = (string) ($request->input('uuid') ?: Str::uuid());
            $productId = $this->required($request->input('productId'));
            $availabilityId = $this->required($request->input('availabilityId'));
            $units = count(array_filter((array) $request->input('unitItems', []), 'is_array'));
            $hold = $this->api->reserve($tenant, $code, [
                'product_ref' => $productId,
                'option_ref' => $this->option($request->input('optionId')),
                'date' => substr($availabilityId, 0, 10),
                'time' => strlen($availabilityId) >= 16 ? substr($availabilityId, 11, 5) : null,
                'pax' => $units,
                'ota_ref' => $uuid,
                'availability_id' => $availabilityId,
            ], "octo:{$uuid}");

            return $this->booking($uuid, 'ON_HOLD', self::context($hold), null);
        });
    }

    public function confirm(Request $request, string $uuid): JsonResponse
    {
        return $this->answer($request, function (string $tenant, string $code) use ($request, $uuid): array {
            $held = $this->held($tenant, $code, $uuid);
            $contact = (array) $request->input('contact', []);
            $booking = $this->api->book($tenant, $code, [
                'product_ref' => $held['product_ref'],
                'option_ref' => $held['option_ref'],
                'date' => $held['date'],
                'time' => $held['time'],
                'pax' => $held['pax'],
                'ota_ref' => $uuid,
                'alt_ref' => $request->input('resellerReference'),
                'hold_ref' => $held['hold']['reference'] ?? null,
                'travelers' => [['name' => $contact['fullName'] ?? null, 'email' => $contact['emailAddress'] ?? null, 'phone' => $contact['phoneNumber'] ?? null, 'country' => $contact['country'] ?? null]],
                'comment' => $request->input('notes'),
            ], "octo:confirm:{$uuid}");

            return $this->booking($uuid, 'CONFIRMED', $held, $booking);
        });
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        return $this->answer($request, function (string $tenant, string $code) use ($uuid): array {
            $held = $this->held($tenant, $code, $uuid);
            $booking = $this->api->find($tenant, $code, $uuid);
            $status = match ($booking['status'] ?? null) {
                null => 'ON_HOLD',
                'cancelada' => 'CANCELLED',
                'rechazada', 'error' => 'REJECTED',
                default => 'CONFIRMED',
            };

            return $this->booking($uuid, $status, $held, $booking);
        });
    }

    public function cancel(Request $request, string $uuid): JsonResponse
    {
        return $this->answer($request, function (string $tenant, string $code) use ($request, $uuid): array {
            $held = $this->held($tenant, $code, $uuid);

            if ($this->api->find($tenant, $code, $uuid) === null) {
                $this->api->release($tenant, $code, (string) ($held['hold']['reference'] ?? ''), "octo:release:{$uuid}");

                return $this->booking($uuid, 'CANCELLED', $held, null);
            }

            $booking = $this->api->cancel($tenant, $code, $uuid, mb_substr('Cancelada en Civitatis. '.$request->input('reason', ''), 0, 300), "octo:cancel:{$uuid}");

            return $this->booking($uuid, 'CANCELLED', $held, $booking);
        });
    }

    private function answer(Request $request, Closure $fn): JsonResponse
    {
        try {
            $token = (string) $request->bearerToken();

            if (! $this->settings->ready(self::OTA) || $token === '') {
                throw OtaRefusal::of('AUTHORIZATION_FAILURE', 'Falta el token de acceso.');
            }

            [$tenant, $code] = $this->api->enter(self::OTA, OtaRoutes::hash($token), $token);

            return response()->json($fn($tenant, $code));
        } catch (OtaRefusal $refusal) {
            [$error, $status] = self::ERRORS[$refusal->reason] ?? ['BAD_REQUEST', 400];

            return response()->json(['error' => $error, 'errorMessage' => $refusal->getMessage()], $status);
        } catch (Throwable $error) {
            report($error);

            return response()->json(['error' => 'INTERNAL_SERVER_ERROR', 'errorMessage' => 'Error interno del sistema de reservas.'], 500);
        }
    }

    private function held(string $tenant, string $code, string $uuid): array
    {
        $held = $this->api->recall($tenant, $code, "octo:{$uuid}");

        if ($held === null || isset($held['refusal'])) {
            throw OtaRefusal::of('INVALID_BOOKING', 'La reserva no existe.');
        }

        return self::context($held);
    }

    private static function context(array $hold): array
    {
        return [...(array) ($hold['request'] ?? []), 'hold' => ['reference' => $hold['reference'] ?? null, 'expires_at' => $hold['expires_at'] ?? null]];
    }

    private function booking(string $uuid, string $status, array $held, ?array $booking): array
    {
        return [
            'id' => $uuid,
            'uuid' => $uuid,
            'testMode' => $this->settings->mode(self::OTA) !== 'produccion',
            'resellerReference' => $booking['alt_ref'] ?? null,
            'supplierReference' => $booking['reference'] ?? null,
            'status' => $status,
            'utcExpiresAt' => $status === 'ON_HOLD' ? ($held['hold']['expires_at'] ?? null) : null,
            'productId' => $held['product_ref'] ?? null,
            'optionId' => $held['option_ref'] ?? 'DEFAULT',
            'availabilityId' => $held['availability_id'] ?? null,
            'unitItems' => array_map(fn (int $index): array => ['uuid' => "{$uuid}-{$index}", 'unitId' => self::UNIT], range(1, max(1, (int) ($held['pax'] ?? 1)))),
        ];
    }

    private function present(array $product): array
    {
        return [
            'id' => $product['ref'],
            'internalName' => $product['name'],
            'reference' => $product['code'],
            'locale' => 'es',
            'allowFreesale' => false,
            'instantConfirmation' => true,
            'availabilityType' => 'START_TIME',
            'options' => [[
                'id' => $product['option'] ?? 'DEFAULT',
                'default' => true,
                'internalName' => $product['name'],
                'units' => [['id' => self::UNIT, 'internalName' => 'Adulto', 'type' => 'ADULT', 'restrictions' => ['minQuantity' => null, 'maxQuantity' => $product['max_pax']]]],
            ]],
        ];
    }

    private function slot(array $slot, bool $pricing): array
    {
        $open = $slot['vacancies'] > 0;

        return [
            'id' => $slot['start'],
            'localDateTimeStart' => $slot['start'],
            'localDateTimeEnd' => $slot['start'],
            'allDay' => $slot['time'] === '00:00',
            'available' => $open,
            'status' => $open ? 'AVAILABLE' : 'SOLD_OUT',
            'vacancies' => $slot['vacancies'],
            'capacity' => $slot['capacity'],
            ...($pricing && $slot['price'] !== null ? ['unitPricing' => [[
                'unitId' => self::UNIT,
                'original' => GetYourGuideAdapter::minor((string) $slot['price']),
                'retail' => GetYourGuideAdapter::minor((string) $slot['price']),
                'net' => null,
                'currency' => $slot['currency'],
                'currencyPrecision' => 2,
            ]]] : []),
        ];
    }

    private function option(mixed $option): ?string
    {
        $option = trim((string) $option);

        return $option === '' || $option === 'DEFAULT' ? null : $option;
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
