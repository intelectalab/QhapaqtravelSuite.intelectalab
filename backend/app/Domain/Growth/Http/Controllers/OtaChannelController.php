<?php

declare(strict_types=1);

namespace App\Domain\Growth\Http\Controllers;

use App\Domain\Growth\Ota\OtaBookingConversion;
use App\Domain\Growth\Ota\OtaChannel;
use App\Domain\Growth\Shared\GrowthRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class OtaChannelController
{
    private const MESSAGES = [
        'ota.*' => 'Elige la OTA.',
        'name.*' => 'Escribe un nombre de 3 a 120 caracteres.',
        'account_ref.*' => 'La cuenta de proveedor admite hasta 120 caracteres.',
        'api_key.*' => 'Escribe la clave que te dio la OTA (8 a 500 caracteres).',
        'commission_pct.*' => 'La comisión de la OTA va de 0 % a 60 %.',
        'markup_pct.*' => 'El margen va de -20 % a 100 %.',
        'sync_availability.*' => 'Indica si se publica la disponibilidad.',
        'action.*' => 'La acción debe ser pausar, reanudar, desconectar o regenerar el token.',
        'ota_product_ref.*' => 'Escribe el código del producto en la OTA.',
        'ota_option_ref.*' => 'La opción admite hasta 120 caracteres.',
        'price_mode.*' => 'Elige cómo se calcula el precio para la OTA.',
        'fixed_price.*' => 'El precio fijo debe ser mayor a cero.',
        'status.*' => 'Elige el estado del mapeo.',
        'client_id.*' => 'Elige un cliente de tu cartera.',
        'settlement_tolerance.*' => 'La tolerancia va de 0 a 100.',
        'allotment.*' => 'El cupo va de 0 a 5000 plazas por salida.',
        'stop_sale.*' => 'Indica si se cierra la venta en la OTA.',
    ];

    public function __construct(private readonly OtaChannel $channel) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->channel->connections(GrowthRules::actor($request))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ota' => ['required', Rule::in(array_keys(OtaChannel::OTAS))],
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'account_ref' => ['nullable', 'string', 'max:120'],
            'api_key' => ['nullable', 'string', 'min:8', 'max:500'],
            'client_id' => ['nullable', 'string', 'max:60'],
            'commission_pct' => ['nullable', 'numeric', 'between:0,60'],
            'markup_pct' => ['nullable', 'numeric', 'between:-20,100'],
            'settlement_tolerance' => ['nullable', 'numeric', 'between:0,100'],
            'sync_availability' => ['nullable', 'boolean'],
        ], self::MESSAGES);

        return response()->json(['data' => $this->channel->create($data, GrowthRules::actor($request))], 201);
    }

    public function update(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:3', 'max:120'],
            'account_ref' => ['sometimes', 'nullable', 'string', 'max:120'],
            'api_key' => ['sometimes', 'string', 'min:8', 'max:500'],
            'commission_pct' => ['sometimes', 'numeric', 'between:0,60'],
            'markup_pct' => ['sometimes', 'numeric', 'between:-20,100'],
            'client_id' => ['sometimes', 'nullable', 'string', 'max:60'],
            'settlement_tolerance' => ['sometimes', 'numeric', 'between:0,100'],
            'sync_availability' => ['sometimes', 'boolean'],
            'action' => ['sometimes', Rule::in(['pausar', 'reanudar', 'desconectar', 'regenerar_token'])],
        ], self::MESSAGES);

        return response()->json(['data' => $this->channel->update($code, $data, GrowthRules::actor($request))]);
    }

    public function sync(Request $request, string $code): JsonResponse
    {
        return response()->json(['data' => $this->channel->sync($code, GrowthRules::actor($request))]);
    }

    public function mappings(string $code): JsonResponse
    {
        return response()->json(['data' => $this->channel->mappings($code)]);
    }

    public function map(Request $request, string $code, string $productId): JsonResponse
    {
        $data = $request->validate([
            'ota_product_ref' => ['nullable', 'string', 'max:120'],
            'ota_option_ref' => ['nullable', 'string', 'max:120'],
            'price_mode' => ['nullable', Rule::in(array_keys(OtaChannel::PRICE_MODES))],
            'fixed_price' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'allotment' => ['nullable', 'integer', 'between:0,5000'],
            'stop_sale' => ['nullable', 'boolean'],
            'status' => ['nullable', Rule::in(array_keys(OtaChannel::MAPPING_STATUSES))],
        ], self::MESSAGES);

        return response()->json(['data' => $this->channel->map($code, $productId, $data, GrowthRules::actor($request))]);
    }

    public function bookings(Request $request): JsonResponse
    {
        return response()->json($this->channel->bookings($request));
    }

    public function cancelledInOta(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->channel->cancelledInOta($id, GrowthRules::actor($request))]);
    }

    public function convert(Request $request, string $id, OtaBookingConversion $conversion): JsonResponse
    {
        $data = $request->validate(['client_id' => ['nullable', 'string', 'max:60']], ['client_id.*' => 'Elige un cliente de tu cartera.']);

        return response()->json(['data' => $conversion->convert($id, $data['client_id'] ?? null, GrowthRules::actor($request))]);
    }
}
