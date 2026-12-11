<?php

declare(strict_types=1);

namespace App\Domain\Landing\Http\Controllers;

use App\Domain\Landing\Actions\ManageBlogExtras;
use App\Domain\Showcase\Http\Controllers\PlatformShowcaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class BlogExtrasController
{
    public function preview(Request $request, string $site, string $id, ManageBlogExtras $extras): JsonResponse
    {
        return response()->json(['data' => $extras->preview($site, $id, PlatformShowcaseController::user($request))], 201);
    }

    public function draft(Request $request, string $token, ManageBlogExtras $extras): JsonResponse
    {
        return response()->json(['data' => $extras->draft($token, $request->query('lang'))])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function translations(string $site, string $id, ManageBlogExtras $extras): JsonResponse
    {
        return response()->json(['data' => $extras->translations($site, $id)]);
    }

    public function saveTranslation(Request $request, string $site, string $id, string $locale, ManageBlogExtras $extras): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:10', 'max:200'],
            'excerpt' => ['required', 'string', 'min:20', 'max:320'],
            'body' => ['nullable', 'string', 'max:100000'],
        ], [
            'title.*' => 'El título traducido debe tener entre 10 y 200 caracteres.',
            'excerpt.*' => 'El resumen traducido debe tener entre 20 y 320 caracteres.',
            'body.*' => 'El texto traducido es demasiado largo.',
        ]);

        return response()->json(['data' => $extras->saveTranslation($site, $id, $locale, $data, PlatformShowcaseController::user($request))]);
    }

    public function deleteTranslation(Request $request, string $site, string $id, string $locale, ManageBlogExtras $extras): JsonResponse
    {
        return response()->json(['data' => $extras->deleteTranslation($site, $id, $locale, PlatformShowcaseController::user($request))]);
    }
}
