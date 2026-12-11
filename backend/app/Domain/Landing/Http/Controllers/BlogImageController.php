<?php

declare(strict_types=1);

namespace App\Domain\Landing\Http\Controllers;

use App\Domain\Landing\Support\PlatformBlogImages;
use App\Domain\Showcase\Http\Controllers\PlatformShowcaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class BlogImageController
{
    public function store(Request $request, PlatformBlogImages $images): JsonResponse
    {
        $data = $request->validate([
            'site' => ['required', Rule::in(PlatformBlogImages::SITES)],
            'file' => ['required', 'file'],
        ], ['site.*' => 'Elige el blog de la imagen.', 'file.*' => 'Elige una imagen para subir.']);
        $file = $request->file('file');
        assert($file instanceof UploadedFile);

        return response()->json(['data' => $images->store($file, $data['site'], PlatformShowcaseController::user($request))], 201);
    }

    public function show(string $id, PlatformBlogImages $images): Response
    {
        $image = $images->file($id);
        abort_if($image === null, 404);

        return response((string) Storage::disk((string) $image->storage_disk)->get((string) $image->storage_path), 200, [
            'Content-Type' => $image->mime,
            'Cache-Control' => 'public, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
