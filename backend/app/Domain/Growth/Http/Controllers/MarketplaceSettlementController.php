<?php

declare(strict_types=1);

namespace App\Domain\Growth\Http\Controllers;

use App\Domain\Growth\Marketplace\MarketplaceSettlements;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

final class MarketplaceSettlementController
{
    public function index(MarketplaceSettlements $settlements, TenantContext $context): JsonResponse
    {
        return response()->json(['data' => $settlements->forAgency($context->idOrFail())]);
    }
}
