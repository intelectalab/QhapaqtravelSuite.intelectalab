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
use Throwable;

final class GetYourGuideSupplierController
{
    public function __construct(private readonly OtaSupplierApi $api, private readonly OtaPlatformSettings $settings) {}

    public function availabilities(Request $request): JsonResponse
    {
        return $this->answer($request, function () use ($request): array {
            $productId = $this->required($request->query('productId'));
            [$tenant, $code] = $this->enter($productId);
            $from = substr($this->required($request->query('fromDateTime')), 0, 10);
            $to = substr($this->required($request->query('toDateTime')), 0, 10);
            $slots = $this->api->availability($tenant, $code, $productId, null, $from, $to);

            return ['availabilities' => array_map(fn (array $row): array => ['productId' => $productId, ...$row], GetYourGuideAdapter::availabilities($slots))];
        });
    }

    public function reserve(Request $request): JsonResponse
    {
        return $this->answer($request, function () use ($request): array {
            $data = (array) $request->input('data', []);
            $productId = $this->required($data['productId'] ?? null);
            [$tenant, $code] = $this->enter($productId);
            $reference = $this->required($data['gygBookingReference'] ?? null);
            $hold = $this->api->reserve($tenant, $code, [...$this->slot($data), 'product_ref' => $productId, 'ota_ref' => $reference], "gyg:reserve:{$reference}:{$productId}:".($data['dateTime'] ?? ''));

            return ['reservationReference' => OtaRoutes::token($productId).'.'.$hold['reference'], 'reservationExpiration' => $hold['expires_at']];
        });
    }

    public function cancelReservation(Request $request): JsonResponse
    {
        return $this->answer($request, function () use ($request): array {
            $data = (array) $request->input('data', []);
            $reference = $this->required($data['reservationReference'] ?? null);
            [$tenant, $code] = $this->api->enter('getyourguide', (string) OtaRoutes::token($reference), null);
            $this->api->release($tenant, $code, self::local($reference), "gyg:release:{$reference}");

            return [];
        });
    }

    public function book(Request $request): JsonResponse
    {
        return $this->answer($request, function () use ($request): array {
            $data = (array) $request->input('data', []);
            $productId = $this->required($data['productId'] ?? null);
            [$tenant, $code] = $this->enter($productId);
            $reference = $this->required($data['gygBookingReference'] ?? null);
            $travelers = array_map(fn (array $traveler): array => [
                'name' => trim(($traveler['firstName'] ?? '').' '.($traveler['lastName'] ?? '')),
                'email' => $traveler['email'] ?? null,
                'phone' => $traveler['phoneNumber'] ?? null,
            ], array_values(array_filter((array) ($data['travelers'] ?? []), 'is_array')));
            $booking = $this->api->book($tenant, $code, [
                ...$this->slot($data),
                'product_ref' => $productId,
                'ota_ref' => $reference,
                'hold_ref' => self::local((string) ($data['reservationReference'] ?? '')),
                'currency' => $data['currency'] ?? null,
                'travelers' => $travelers,
                'comment' => $data['comment'] ?? null,
            ], "gyg:book:{$reference}");

            return [
                'bookingReference' => $booking['reference'],
                'tickets' => [['category' => 'ADULT', 'ticketCode' => $booking['reference'], 'ticketCodeType' => 'TEXT']],
            ];
        });
    }

    public function cancelBooking(Request $request): JsonResponse
    {
        return $this->answer($request, function () use ($request): array {
            $data = (array) $request->input('data', []);
            $productId = $this->required($data['productId'] ?? null);
            [$tenant, $code] = $this->enter($productId);
            $reference = $this->required($data['gygBookingReference'] ?? null);
            $this->api->cancel($tenant, $code, $reference, 'Cancelada en GetYourGuide', "gyg:cancel:{$reference}");

            return [];
        });
    }

    public function products(Request $request, string $supplierId): JsonResponse
    {
        return $this->answer($request, function () use ($supplierId): array {
            [$tenant, $code] = $this->api->enter('getyourguide', $supplierId, null);

            return [
                'supplierId' => $supplierId,
                'products' => array_map(fn (array $product): array => ['productId' => $product['ref'], 'productTitle' => $product['name']], $this->api->products($tenant, $code)),
            ];
        });
    }

    public function notify(Request $request): JsonResponse
    {
        return $this->answer($request, function () use ($request): array {
            $data = (array) $request->input('data', []);
            $productId = (string) ($data['productId'] ?? $data['product']['productId'] ?? '');

            if (($data['notificationType'] ?? null) === 'PRODUCT_DEACTIVATION' && $productId !== '') {
                [$tenant, $code] = $this->enter($productId);
                $this->api->deactivate($tenant, $code, $productId, 'GetYourGuide desactivó el producto: '.mb_substr((string) ($data['description'] ?? $data['reason'] ?? 'sin motivo'), 0, 300));
            }

            return [];
        });
    }

    private function answer(Request $request, Closure $fn): JsonResponse
    {
        try {
            $this->authenticate($request);

            return response()->json(['data' => (object) $fn()]);
        } catch (OtaRefusal $refusal) {
            return response()->json(['errorCode' => $refusal->reason, 'errorMessage' => $refusal->getMessage()]);
        } catch (Throwable $error) {
            report($error);

            return response()->json(['errorCode' => 'INTERNAL_SYSTEM_FAILURE', 'errorMessage' => 'Error interno del sistema de reservas.']);
        }
    }

    private function authenticate(Request $request): void
    {
        $user = $this->settings->secret('getyourguide', 'inbound_user');
        $password = $this->settings->secret('getyourguide', 'inbound_password');

        if (! $this->settings->ready('getyourguide') || $user === '' || $password === ''
            || ! hash_equals($user, (string) $request->getUser()) || ! hash_equals($password, (string) $request->getPassword())) {
            throw OtaRefusal::of('AUTHORIZATION_FAILURE', 'Credenciales inválidas.');
        }
    }

    private function enter(string $productId): array
    {
        return $this->api->enter('getyourguide', (string) OtaRoutes::token($productId), null);
    }

    private static function local(string $reference): string
    {
        $dot = strpos($reference, '.');

        return $dot === false ? $reference : substr($reference, $dot + 1);
    }

    private function slot(array $data): array
    {
        $dateTime = $this->required($data['dateTime'] ?? null);
        $pax = array_sum(array_map(fn (array $item): int => (int) ($item['count'] ?? 0), array_values(array_filter((array) ($data['bookingItems'] ?? []), 'is_array'))));

        return ['date' => substr($dateTime, 0, 10), 'time' => strlen($dateTime) >= 16 ? substr($dateTime, 11, 5) : null, 'pax' => $pax];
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
