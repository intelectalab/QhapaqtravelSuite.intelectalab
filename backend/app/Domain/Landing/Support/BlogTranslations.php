<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class BlogTranslations
{
    public const DEFAULT = 'es';

    public const LOCALES = ['en' => 'Inglés', 'pt' => 'Portugués'];

    public const HREFLANG = ['es' => 'es-PE', 'en' => 'en', 'pt' => 'pt-BR'];

    public static function locale(mixed $value): string
    {
        return is_string($value) && array_key_exists($value, self::LOCALES) ? $value : self::DEFAULT;
    }

    public function available(array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }

        return $this->db()->table('platform_blog_post_translations')->whereIn('post_id', $postIds)->orderBy('locale')->get(['post_id', 'locale'])
            ->groupBy('post_id')->map(fn ($rows): array => $rows->pluck('locale')->all())->all();
    }

    public function locales(string $postId): array
    {
        return [self::DEFAULT, ...($this->available([$postId])[$postId] ?? [])];
    }

    public function find(string $postId, string $locale): ?object
    {
        return $locale === self::DEFAULT ? null : $this->db()->table('platform_blog_post_translations')->where('post_id', $postId)->where('locale', $locale)->first();
    }

    public function apply(object $row, string $locale): object
    {
        $translation = $this->find((string) $row->id, $locale);

        if ($translation === null) {
            return $row;
        }

        $copy = clone $row;
        $copy->title = $translation->title;
        $copy->excerpt = $translation->excerpt;
        $copy->body = $translation->body ?? $row->body;

        return $copy;
    }

    public function list(string $postId): array
    {
        $rows = $this->db()->table('platform_blog_post_translations')->where('post_id', $postId)->get()->keyBy('locale');

        return collect(self::LOCALES)->map(function (string $label, string $locale) use ($rows): array {
            $row = $rows->get($locale);

            return [
                'locale' => $locale,
                'label' => $label,
                'hreflang' => self::HREFLANG[$locale],
                'translated' => $row !== null,
                'title' => $row?->title,
                'excerpt' => $row?->excerpt,
                'body' => $row?->body,
                'words' => $row === null ? 0 : LandingBlog::words((string) $row->body),
                'updated_at' => $row === null ? null : Carbon::parse($row->updated_at)->toIso8601String(),
            ];
        })->values()->all();
    }

    private function db(): ConnectionInterface
    {
        return DB::connection('pgsql_platform');
    }
}
