<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Actions\UpdateQuotaBrakeExemptions;
use App\Domain\Platform\Support\QuotaBrakeExemptions;
use App\Domain\Showcase\Http\Controllers\PlatformShowcaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class QuotaBrakeController
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => ['exemptions' => QuotaBrakeExemptions::summary()]]);
    }

    public function update(Request $request, UpdateQuotaBrakeExemptions $update): JsonResponse
    {
        $data = $request->validate([
            'exempt' => ['present', 'array', 'max:'.count(QuotaBrakeExemptions::CATALOG)],
            'exempt.*' => ['string', 'distinct', 'in:'.implode(',', array_keys(QuotaBrakeExemptions::CATALOG))],
        ], ['exempt.*' => 'Elige avisos de la lista.']);

        return response()->json(['data' => $update->update((array) $data['exempt'], PlatformShowcaseController::user($request))]);
    }
}
