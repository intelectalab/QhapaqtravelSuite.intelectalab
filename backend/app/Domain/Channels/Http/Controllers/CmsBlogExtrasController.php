<?php

declare(strict_types=1);

namespace App\Domain\Channels\Http\Controllers;

use App\Domain\Channels\Actions\ManageCmsCategories;
use App\Domain\Channels\Actions\ManageCmsTranslations;
use App\Domain\Channels\Support\CmsCategories;
use App\Domain\Iam\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CmsBlogExtrasController
{
    public function categories(CmsCategories $categories): JsonResponse
    {
        return response()->json(['data' => $categories->overview()]);
    }

    public function storeCategory(Request $request, ManageCmsCategories $manage): JsonResponse
    {
        return response()->json(['data' => $manage->create($this->category($request), $this->user($request))], 201);
    }

    public function updateCategory(Request $request, string $id, ManageCmsCategories $manage): JsonResponse
    {
        return response()->json(['data' => $manage->update($id, $this->category($request), $this->user($request))]);
    }

    public function archiveCategory(Request $request, string $id, ManageCmsCategories $manage): JsonResponse
    {
        return response()->json(['data' => $manage->archive($id, $this->user($request))]);
    }

    public function restoreCategory(Request $request, string $id, ManageCmsCategories $manage): JsonResponse
    {
        return response()->json(['data' => $manage->restore($id, $this->user($request))]);
    }

    public function translations(string $code, ManageCmsTranslations $manage): JsonResponse
    {
        return response()->json(['data' => $manage->list($code)]);
    }

    public function saveTranslation(Request $request, string $code, string $locale, ManageCmsTranslations $manage): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'seo_title' => ['nullable', 'string', 'max:60'],
            'seo_description' => ['nullable', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:50000'],
        ], [
            'title.*' => 'El título traducido debe tener entre 3 y 200 caracteres.',
            'seo_title.*' => 'El título SEO traducido admite hasta 60 caracteres.',
            'seo_description.*' => 'El resumen traducido admite hasta 160 caracteres.',
            'body.*' => 'El texto traducido es demasiado largo.',
        ]);

        return response()->json(['data' => $manage->save($code, $locale, $data, $this->user($request))]);
    }

    public function deleteTranslation(Request $request, string $code, string $locale, ManageCmsTranslations $manage): JsonResponse
    {
        return response()->json(['data' => $manage->delete($code, $locale, $this->user($request))]);
    }

    private function category(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'name_en' => ['nullable', 'string', 'max:60'],
            'slug' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:200'],
            'sort_order' => ['nullable', 'integer', 'between:0,999'],
            'lock_version' => ['nullable', 'integer', 'min:0'],
        ], [
            'name.*' => 'El nombre de la categoría debe tener entre 2 y 60 caracteres.',
            'name_en.*' => 'El nombre en inglés admite hasta 60 caracteres.',
            'slug.*' => 'La dirección admite hasta 60 caracteres.',
            'description.*' => 'La descripción admite hasta 200 caracteres.',
            'sort_order.*' => 'El orden va de 0 a 999.',
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
