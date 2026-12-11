<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Growth\Assistant\AssistantRequestPacks;
use App\Domain\Platform\Backups\LegacyBackups;
use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PlatformAssistantPacksController
{
    public function index(AssistantRequestPacks $packs): JsonResponse
    {
        return response()->json(['data' => $packs->all()]);
    }

    public function update(Request $request, string $plan, AssistantRequestPacks $packs): JsonResponse
    {
        $data = $request->validate([
            'requests' => ['required', 'integer', 'between:'.AssistantRequestPacks::REQUESTS[0].','.AssistantRequestPacks::REQUESTS[1]],
            'price' => ['required', 'numeric', 'min:0.01', 'max:99999'],
            'active' => ['required', 'boolean'],
        ], [
            'requests.*' => 'Los pedidos del paquete van de '.AssistantRequestPacks::REQUESTS[0].' a '.AssistantRequestPacks::REQUESTS[1].'.',
            'price.*' => 'Escribe un precio mayor que cero.',
            'active.*' => 'Indica si el paquete está a la venta.',
        ]);
        $user = $request->user('sanctum');
        assert($user instanceof PlatformUser);

        return response()->json(['data' => $packs->update($plan, (int) $data['requests'], (string) $data['price'], (bool) $data['active'], $user)]);
    }

    public function legacy(LegacyBackups $backups): JsonResponse
    {
        return response()->json(['data' => $backups->list()]);
    }
}
