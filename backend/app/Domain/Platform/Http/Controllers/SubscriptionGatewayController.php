<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Integrations\Payments\ConnectorCatalog;
use App\Domain\Platform\Actions\ManageSubscriptionGateway;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\SubscriptionGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SubscriptionGatewayController
{
    public function show(SubscriptionGateway $gateway): JsonResponse
    {
        return response()->json(['data' => $gateway->summary()]);
    }

    public function update(Request $request, ManageSubscriptionGateway $manage): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(ConnectorCatalog::providers())],
            'mode' => ['required', Rule::in(['sandbox', 'produccion'])],
            'enabled' => ['required', 'boolean'],
            'credentials' => ['sometimes', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:500'],
        ], [
            'provider.*' => 'Elige Izipay, Culqi, Niubiz o Mercado Pago.',
            'mode.*' => 'Elige modo prueba o producción.',
            'enabled.*' => 'Indica si el cobro queda encendido.',
            'credentials.*' => 'Revisa las credenciales (hasta 500 caracteres cada una).',
        ]);

        return response()->json(['data' => $manage->update($data, $this->user($request))]);
    }

    public function test(Request $request, ManageSubscriptionGateway $manage): JsonResponse
    {
        return response()->json(['data' => $manage->test($this->user($request))]);
    }

    private function user(Request $request): PlatformUser
    {
        $user = $request->user('sanctum');
        assert($user instanceof PlatformUser);

        return $user;
    }
}
