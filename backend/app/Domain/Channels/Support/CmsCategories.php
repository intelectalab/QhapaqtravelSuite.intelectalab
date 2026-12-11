<?php

declare(strict_types=1);

namespace App\Domain\Channels\Support;

use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CmsCategories
{
    public function overview(): array
    {
        $rows = DB::table('cms_categories')->orderByRaw('archived_at is not null')->orderBy('sort_order')->orderBy('name')->get();
        $counts = DB::table('cms_contents')->whereNull('deleted_at')->whereNotNull('category_id')->where('type', 'Artículo')
            ->selectRaw("category_id, count(*) as total, count(*) filter (where status = 'publicado') as published")->groupBy('category_id')->get()->keyBy('category_id');

        return [
            'items' => $rows->map(fn (object $row): array => $this->item($row, $counts->get($row->id)))->values()->all(),
            'active' => $rows->whereNull('archived_at')->count(),
            'archived' => $rows->whereNotNull('archived_at')->count(),
        ];
    }

    public function options(): array
    {
        return DB::table('cms_categories')->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->get(['id', 'slug', 'name'])
            ->map(fn (object $row): array => ['id' => (string) $row->id, 'slug' => (string) $row->slug, 'name' => (string) $row->name])->values()->all();
    }

    public function find(string $id): object
    {
        $row = Str::isUuid($id) ? DB::table('cms_categories')->where('id', $id)->first() : null;

        return $row ?? throw ApiException::notFound('La categoría no existe.');
    }

    public function show(string $id): array
    {
        $row = $this->find($id);
        $count = DB::table('cms_contents')->whereNull('deleted_at')->where('category_id', $row->id)->where('type', 'Artículo')
            ->selectRaw("count(*) as total, count(*) filter (where status = 'publicado') as published")->first();

        return $this->item($row, $count);
    }

    public static function label(?string $name, ?string $nameEn, string $locale): ?string
    {
        if ($name === null) {
            return null;
        }

        return $locale !== 'es' && filled($nameEn) ? (string) $nameEn : $name;
    }

    private function item(object $row, ?object $count): array
    {
        return [
            'id' => (string) $row->id,
            'slug' => (string) $row->slug,
            'name' => (string) $row->name,
            'name_en' => $row->name_en,
            'description' => $row->description,
            'sort_order' => (int) $row->sort_order,
            'archived' => $row->archived_at !== null,
            'archived_at' => $row->archived_at === null ? null : Carbon::parse($row->archived_at)->toIso8601String(),
            'articles' => (int) ($count->total ?? 0),
            'published' => (int) ($count->published ?? 0),
            'lock_version' => (int) $row->lock_version,
            'updated_at' => Carbon::parse($row->updated_at)->toIso8601String(),
        ];
    }
}
