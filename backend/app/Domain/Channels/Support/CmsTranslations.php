<?php

declare(strict_types=1);

namespace App\Domain\Channels\Support;

use App\Domain\Shared\Text\ArticleText;
use App\Domain\Site\Support\SiteLocale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class CmsTranslations
{
    public const DEFAULT = SiteLocale::BASE;

    public const LABELS = ['en' => 'Inglés'];

    public static function locales(): array
    {
        return array_values(array_intersect(SiteLocale::LOCALES, array_keys(self::LABELS)));
    }

    public static function supports(string $locale): bool
    {
        return in_array($locale, self::locales(), true);
    }

    public function available(array $contentIds): array
    {
        if ($contentIds === []) {
            return [];
        }

        return DB::table('cms_content_translations')->whereIn('content_id', $contentIds)->whereIn('locale', self::locales())->orderBy('locale')->get(['content_id', 'locale'])
            ->groupBy('content_id')->map(fn ($rows): array => $rows->pluck('locale')->all())->all();
    }

    public function forLocale(array $contentIds, string $locale): array
    {
        if ($contentIds === [] || ! self::supports($locale)) {
            return [];
        }

        return DB::table('cms_content_translations')->whereIn('content_id', $contentIds)->where('locale', $locale)->get()->keyBy('content_id')->all();
    }

    public function find(string $contentId, string $locale): ?object
    {
        return DB::table('cms_content_translations')->where('content_id', $contentId)->where('locale', $locale)->first();
    }

    public function list(object $content): array
    {
        $rows = DB::table('cms_content_translations')->where('content_id', $content->id)->get()->keyBy('locale');

        return [
            'items' => collect(self::locales())->map(function (string $locale) use ($rows): array {
                $row = $rows->get($locale);

                return [
                    'locale' => $locale,
                    'label' => self::LABELS[$locale],
                    'hreflang' => $locale,
                    'translated' => $row !== null,
                    'title' => $row?->title,
                    'seo_title' => $row?->seo_title,
                    'seo_description' => $row?->seo_description,
                    'body' => $row?->body,
                    'words' => $row === null ? 0 : ArticleText::words((string) $row->body),
                    'updated_at' => $row === null ? null : Carbon::parse($row->updated_at)->toIso8601String(),
                ];
            })->values()->all(),
            'source' => ['code' => (string) $content->code, 'title' => (string) $content->title, 'words' => ArticleText::words((string) $content->body)],
        ];
    }
}
