<?php

declare(strict_types=1);

namespace App\Domain\Landing\Http\Controllers;

use App\Domain\Landing\Actions\UpdateCrawlerPolicy;
use App\Domain\Landing\Support\CrawlerPolicy;
use App\Domain\Showcase\Http\Controllers\PlatformShowcaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CrawlerPolicyController
{
    public function robots(CrawlerPolicy $policy): JsonResponse
    {
        return response()->json(['data' => $policy->public()]);
    }

    public function show(CrawlerPolicy $policy): JsonResponse
    {
        return response()->json(['data' => $policy->summary()]);
    }

    public function update(Request $request, UpdateCrawlerPolicy $update): JsonResponse
    {
        $data = $request->validate(['allow_ai_training' => ['required', 'boolean']], ['allow_ai_training.*' => 'Indica si se permiten los rastreadores de entrenamiento de IA.']);

        return response()->json(['data' => $update->update((bool) $data['allow_ai_training'], PlatformShowcaseController::user($request))]);
    }
}
