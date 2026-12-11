<?php

declare(strict_types=1);

namespace App\Domain\Channels\Http\Controllers;

use App\Domain\Channels\Actions\ManageCmsContent;
use App\Domain\Channels\Support\CmsDirectory;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Site\Support\SiteDesignStudio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class CmsController
{
    public function index(Request $request, CmsDirectory $directory): JsonResponse
    {
        $data = $request->validate(['filter.type' => ['nullable', Rule::in(CmsDirectory::TYPES)]], ['filter.type.*' => 'Elige un tipo de contenido válido.']);

        return response()->json(['data' => $directory->overview($this->user($request), $data['filter']['type'] ?? null)]);
    }

    public function show(Request $request, string $code, CmsDirectory $directory): JsonResponse
    {
        return response()->json(['data' => $directory->show($code, $this->user($request))]);
    }

    public function preview(Request $request, string $code, CmsDirectory $directory, TenantContext $context): JsonResponse
    {
        $saved = $directory->show($code, $this->user($request));
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:50000'],
            'slug' => ['nullable', 'string', 'max:160'],
            'type' => ['nullable', 'string', 'max:40'],
            'seo_title' => ['nullable', 'string', 'max:200'],
            'seo_description' => ['nullable', 'string', 'max:400'],
        ]);

        return response()->json(['data' => $directory->preview([...$saved, ...array_filter($data, fn (mixed $value): bool => $value !== null)], (string) $context->tenant()->subdomain)]);
    }

    public function store(Request $request, ManageCmsContent $manage): JsonResponse
    {
        $code = $manage->create($this->validated($request), $this->user($request));

        return response()->json(['data' => ['code' => $code]], 201);
    }

    public function update(Request $request, string $code, ManageCmsContent $manage): JsonResponse
    {
        $manage->update($code, $this->validated($request), $this->user($request));

        return response()->json(['data' => ['code' => $code]]);
    }

    public function transition(Request $request, string $code, string $action, ManageCmsContent $manage): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']], ['reason.*' => 'El motivo admite hasta 300 caracteres.']);
        $manage->transition($code, CmsDirectory::ACTIONS[$action], $data['reason'] ?? null, $this->user($request));

        return response()->json(['data' => ['code' => $code]]);
    }

    public function destroy(Request $request, string $code, ManageCmsContent $manage): JsonResponse
    {
        $manage->archive($code, $this->user($request));

        return response()->json(['data' => ['code' => $code]]);
    }

    public function uploadImage(Request $request, SiteDesignStudio $studio): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']], ['file.*' => 'Elige una imagen para subir.']);
        $file = $request->file('file');
        assert($file instanceof UploadedFile);

        return response()->json(['data' => $studio->uploadImage($file, $this->user($request))], 201);
    }

    public function image(string $id, SiteDesignStudio $studio): Response
    {
        $image = $studio->imageFile($id);
        abort_if($image === null, 404);

        return response((string) Storage::disk((string) $image->storage_disk)->get((string) $image->storage_path), 200, [
            'Content-Type' => $image->mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            ...($image->mime === 'image/svg+xml' ? ['Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox"] : []),
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'type' => ['required', Rule::in(CmsDirectory::TYPES)],
            'channel' => ['required', Rule::in(CmsDirectory::CHANNELS)],
            'slug' => ['nullable', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:50000'],
            'seo_title' => ['nullable', 'string', 'max:60'],
            'seo_description' => ['nullable', 'string', 'max:160'],
            'placement' => ['nullable', 'string', 'max:40'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'cover_image_id' => ['nullable', 'uuid'],
            'cover_alt' => ['nullable', 'string', 'max:200'],
            'category_id' => ['sometimes', 'nullable', 'uuid'],
        ], [
            'category_id.*' => 'Elige una categoría de la lista.',
            'title.*' => 'Indica un título de al menos 3 caracteres.',
            'type.*' => 'Elige el tipo de contenido.',
            'channel.*' => 'Elige el canal.',
            'slug.*' => 'La URL admite hasta 60 caracteres.',
            'body.*' => 'Escribe el contenido.',
            'seo_title.*' => 'El título SEO admite hasta 60 caracteres.',
            'seo_description.*' => 'La descripción SEO admite hasta 160 caracteres.',
            'valid_to.after_or_equal' => 'La vigencia no puede terminar antes de empezar.',
            'cover_image_id.*' => 'Elige una portada de la galería del sitio.',
            'cover_alt.*' => 'El texto de la portada admite hasta 200 caracteres.',
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
