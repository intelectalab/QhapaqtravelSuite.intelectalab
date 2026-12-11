<?php

declare(strict_types=1);

namespace App\Domain\Growth\Http\Controllers;

use App\Domain\Growth\Assistant\AssistantRequestPacks;
use App\Domain\Iam\Models\User;
use App\Domain\Platform\Support\AddonPurchases;
use App\Domain\Shared\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AssistantPackController
{
    public function __invoke(Request $request, AssistantRequestPacks $packs, AddonPurchases $purchases, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        assert($user instanceof User);

        return response()->json(['data' => $packs->purchase($user, $purchases, $audit)], 201);
    }
}
