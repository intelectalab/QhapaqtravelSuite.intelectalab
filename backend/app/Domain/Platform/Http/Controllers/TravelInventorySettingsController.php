<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Actions\UpdateTravelInventory;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\TravelInventorySettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TravelInventorySettingsController
{
    public function __construct(private readonly UpdateTravelInventory $inventory) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->inventory->overview()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['nullable', 'in:'.implode(',', array_keys(TravelInventorySettings::PROVIDERS))],
            'environment' => ['nullable', 'in:'.implode(',', array_keys(TravelInventorySettings::ENVIRONMENTS))],
            'offer_minutes' => ['nullable', 'integer', 'between:5,'.TravelInventorySettings::MAX_OFFER_MINUTES],
            'api_key' => ['nullable', 'string', 'min:8', 'max:120', 'regex:/^[A-Za-z0-9]+$/'],
            'secret' => ['nullable', 'string', 'min:4', 'max:120', 'regex:/^[A-Za-z0-9]+$/'],
        ], [
            'provider.*' => 'Elige el proveedor de inventario.',
            'environment.*' => 'Elige el entorno: pruebas o producción.',
            'offer_minutes.*' => 'La vigencia de las ofertas va de 5 a '.TravelInventorySettings::MAX_OFFER_MINUTES.' minutos.',
            'api_key.*' => 'Pega la clave de la API tal como la muestra Hotelbeds: letras y números, sin espacios.',
            'secret.*' => 'Pega el secreto tal como lo muestra Hotelbeds: letras y números, sin espacios.',
        ]);

        return response()->json(['data' => $this->inventory->update($data, $this->actor($request))]);
    }

    public function test(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->inventory->test($this->actor($request))]);
    }

    private function actor(Request $request): PlatformUser
    {
        $user = $request->user('sanctum');
        assert($user instanceof PlatformUser);

        return $user;
    }
}
