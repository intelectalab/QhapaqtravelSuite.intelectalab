<?php

declare(strict_types=1);

namespace App\Domain\Landing\Http\Controllers;

use App\Domain\Landing\Actions\ManageLandingLegal;
use App\Domain\Landing\Support\LandingLegalTexts;
use App\Domain\Shared\Concurrency\IfMatch;
use App\Domain\Showcase\Http\Controllers\PlatformShowcaseController;
use App\Http\Middleware\EnsurePlatformUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class LandingLegalController
{
    public function published(Request $request, string $document, LandingLegalTexts $texts): JsonResponse
    {
        $version = $request->validate(['version' => ['nullable', 'string', 'max:20']])['version'] ?? null;

        return response()->json(['data' => $texts->find($document, $version)]);
    }

    public function status(LandingLegalTexts $texts): JsonResponse
    {
        return response()->json(['data' => $texts->status()]);
    }

    public function show(Request $request, LandingLegalTexts $texts): JsonResponse
    {
        return response()->json(['data' => $texts->overview(PlatformShowcaseController::user($request)->hasPlatformPermission(EnsurePlatformUser::DEFAULT_PERMISSION))]);
    }

    public function saveDraft(Request $request, string $document, ManageLandingLegal $legal): JsonResponse
    {
        $version = IfMatch::from($request);
        $data = $request->validate(['provisional' => ['required', 'boolean']], ['provisional.*' => 'Indica si el texto es provisional.']);

        return response()->json(['data' => $legal->saveDraft($document, $request->only(['title', 'summary', 'sections']), (bool) $data['provisional'], (int) $version, PlatformShowcaseController::user($request))]);
    }

    public function discardDraft(Request $request, string $document, ManageLandingLegal $legal): JsonResponse
    {
        $legal->discardDraft($document, (int) IfMatch::from($request), PlatformShowcaseController::user($request));

        return response()->json(['data' => ['discarded' => true]]);
    }

    public function publish(Request $request, string $document, ManageLandingLegal $legal): JsonResponse
    {
        $version = IfMatch::from($request);
        $data = $request->validate([
            'version' => ['required', 'string', 'regex:/^\d{1,3}(\.\d{1,3}){1,2}$/'],
            'kind' => ['required', Rule::in(['cambio', 'correccion'])],
            'effective_on' => ['required_if:kind,cambio', 'nullable', 'date_format:Y-m-d'],
            'note' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'version.*' => 'Escribe la versión con números y puntos, como 1.0.',
            'kind.*' => 'Elige si cambia condiciones o solo corrige la forma.',
            'effective_on.*' => 'Elige desde cuándo rige.',
            'note.*' => 'Explica qué cambia, en 10 a 500 caracteres.',
        ]);

        return response()->json(['data' => $legal->publish($document, $data, (int) $version, PlatformShowcaseController::user($request))]);
    }

    public function withdraw(Request $request, string $document, string $version, ManageLandingLegal $legal): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:300']], ['reason.*' => 'Escribe el motivo, en 10 a 300 caracteres.']);
        $legal->withdraw($document, $version, $data['reason'], PlatformShowcaseController::user($request));

        return response()->json(['data' => ['withdrawn' => true]]);
    }
}
