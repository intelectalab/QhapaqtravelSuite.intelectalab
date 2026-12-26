<?php

declare(strict_types=1);

namespace App\Domain\Landing\Http\Controllers;

use App\Domain\Landing\Actions\ManageLandingSite;
use App\Domain\Landing\Support\LandingSiteContent;
use App\Domain\Shared\Concurrency\IfMatch;
use App\Domain\Showcase\Http\Controllers\PlatformShowcaseController;
use App\Http\Middleware\EnsurePlatformUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

final class LandingSiteController
{
    private const ALT_MESSAGES = ['alt.*' => 'El texto alternativo admite hasta 200 caracteres.', 'file.*' => 'Elige una imagen para subir.'];

    public function published(LandingSiteContent $content): JsonResponse
    {
        return response()->json(['data' => $content->published()]);
    }

    public function show(Request $request, LandingSiteContent $content): JsonResponse
    {
        return response()->json(['data' => $content->overview(PlatformShowcaseController::user($request)->hasPlatformPermission(EnsurePlatformUser::DEFAULT_PERMISSION))]);
    }

    public function saveSection(Request $request, string $page, string $section, ManageLandingSite $site): JsonResponse
    {
        $version = IfMatch::from($request);
        $data = $request->validate(['values' => ['required', 'array']], ['values.*' => 'Envía el contenido de la sección.']);

        return response()->json(['data' => $site->saveSection($page, $section, $data['values'], (int) $version, PlatformShowcaseController::user($request))]);
    }

    public function resetSection(Request $request, string $page, string $section, ManageLandingSite $site): JsonResponse
    {
        return response()->json(['data' => $site->resetSection($page, $section, (int) IfMatch::from($request), PlatformShowcaseController::user($request))]);
    }

    public function saveLayout(Request $request, string $page, ManageLandingSite $site): JsonResponse
    {
        $version = IfMatch::from($request);
        $data = $request->validate([
            'order' => ['present', 'array'],
            'order.*' => ['string', 'distinct', 'max:40'],
            'hidden' => ['present', 'array'],
            'hidden.*' => ['string', 'distinct', 'max:40'],
        ], ['*' => 'Revisa el orden y las secciones ocultas.']);

        return response()->json(['data' => $site->saveLayout($page, $data['order'], $data['hidden'], (int) $version, PlatformShowcaseController::user($request))]);
    }

    public function storePhoto(Request $request, ManageLandingSite $site): JsonResponse
    {
        $data = $request->validate(['file' => ['required', 'file'], 'alt' => ['nullable', 'string', 'max:200']], self::ALT_MESSAGES);
        $file = $request->file('file');
        assert($file instanceof UploadedFile);

        return response()->json(['data' => $site->addPhoto($file, trim((string) ($data['alt'] ?? '')), PlatformShowcaseController::user($request))], 201);
    }

    public function savePhoto(Request $request, string $key, ManageLandingSite $site): JsonResponse
    {
        $data = $request->validate(['file' => ['nullable', 'file'], 'alt' => ['nullable', 'string', 'max:200']], self::ALT_MESSAGES);
        $file = $request->file('file');
        $site->savePhoto($key, $file instanceof UploadedFile ? $file : null, trim((string) ($data['alt'] ?? '')), PlatformShowcaseController::user($request));

        return response()->json(['data' => ['saved' => true]]);
    }

    public function removePhoto(Request $request, string $key, ManageLandingSite $site): JsonResponse
    {
        $site->removePhoto($key, PlatformShowcaseController::user($request));

        return response()->json(['data' => ['removed' => true]]);
    }
}
