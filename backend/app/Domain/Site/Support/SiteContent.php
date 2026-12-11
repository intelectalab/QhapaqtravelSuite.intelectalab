<?php

declare(strict_types=1);

namespace App\Domain\Site\Support;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Channels\Support\CmsCategories;
use App\Domain\Channels\Support\CmsTranslations;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Text\ArticleText;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final class SiteContent
{
    public const LEGAL = ['terminos', 'privacidad', 'cookies', 'cancelacion'];

    private const PAGE_TYPES = ['Página', 'Página legal', 'Landing'];

    private const TITLE_PREFIX = '/^(Blog|Landing|Banner|Home)\s*[:—-]\s*/u';

    public function __construct(private readonly SiteProfile $profile, private readonly TenantSettings $settings, private readonly SiteLocale $locale) {}

    public function posts(?string $category = null): array
    {
        $category = trim((string) $category);
        $rows = $this->articles()->when($category !== '', fn (Builder $query) => $query->where('cat.slug', $category))->orderByDesc('c.published_at')->get();

        return $this->localized($rows)->map(fn (stdClass $row): array => $this->summary($row))->values()->all();
    }

    public function post(string $slug): array
    {
        $row = $this->articles()->where('c.slug', $slug)->first()
            ?? throw ApiException::notFound('El artículo no existe o no está publicado.');
        $row = $this->localized(collect([$row]))->first();
        $related = $this->articles()->where('c.slug', '<>', $slug)
            ->orderByRaw('case when c.category_id is not distinct from ? then 0 else 1 end', [$row->category_id])
            ->orderByDesc('c.published_at')->limit(3)->get();

        return [
            ...$this->summary($row),
            'body' => $row->body,
            'seo' => ['title' => $row->seo_title, 'description' => $row->seo_description],
            'related' => $this->localized($related)->map(fn (stdClass $other): array => $this->summary($other))->values()->all(),
        ];
    }

    public function categories(): array
    {
        $locale = $this->locale->current();
        $counts = $this->articles()->whereNotNull('c.category_id')->get(['c.category_id'])->countBy('category_id');

        return DB::table('cms_categories')->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->get(['id', 'slug', 'name', 'name_en', 'description'])
            ->filter(fn (stdClass $row): bool => ($counts[$row->id] ?? 0) > 0)
            ->map(fn (stdClass $row): array => ['slug' => (string) $row->slug, 'name' => (string) CmsCategories::label($row->name, $row->name_en, $locale), 'description' => $locale === SiteLocale::BASE ? $row->description : null, 'count' => (int) $counts[$row->id]])
            ->values()->all();
    }

    public function page(string $slug): array
    {
        $row = $this->published()->whereIn('c.type', self::PAGE_TYPES)->where('c.slug', $slug)->first()
            ?? ($slug === 'cancelacion' ? $this->published()->where('c.type', 'Página legal')->where('c.slug', 'like', '%cancel%')->first() : null);

        if ($row !== null) {
            return ['slug' => $slug, 'title' => $this->title($row->title), 'type' => $row->type, 'body' => $row->body, 'source' => 'cms', 'updated_at' => $row->published_at, 'seo' => ['title' => $row->seo_title, 'description' => $row->seo_description]];
        }

        if (in_array($slug, self::LEGAL, true)) {
            return $this->legal($slug);
        }

        throw ApiException::notFound('La página no existe o no está publicada.');
    }

    public function content(string $slug): array
    {
        $row = $this->published()->where('c.slug', $slug)->first() ?? throw ApiException::notFound('El contenido no existe o no está publicado.');

        return ['slug' => $row->slug, 'title' => $this->title($row->title), 'type' => $row->type, 'channel' => $row->channel, 'body' => $row->body, 'published_at' => $row->published_at];
    }

    public function placement(string $placement): array
    {
        return $this->published()->where('c.placement', $placement)->orderByDesc('c.published_at')->get()
            ->map(fn (stdClass $row): array => ['slug' => $row->slug, 'title' => $this->title($row->title), 'type' => $row->type, 'body' => $row->body])->values()->all();
    }

    public function about(): array
    {
        $cms = $this->published()->whereIn('c.type', self::PAGE_TYPES)->where('c.slug', 'nosotros')->first();
        $reviews = DB::table('crm_own_reviews')->whereNull('deleted_at')->where('status', 'publicada')->selectRaw('avg(stars) as avg, count(*) as total')->first();

        return [
            'body' => $cms?->body,
            'stats' => [
                'products' => DB::table('catalog_products as p')->whereNull('p.deleted_at')->where('p.status', 'ACTIVE')
                    ->whereExists(fn ($query) => $query->from('catalog_product_channels as ch')->whereColumn('ch.product_id', 'p.id')->where('ch.channel', 'ecommerce')->where('ch.is_published', true))->count(),
                'destinations' => DB::table('catalog_products as p')->whereNull('p.deleted_at')->where('p.status', 'ACTIVE')->distinct()->count('p.primary_destination_id'),
                'trips' => DB::table('booking_reservations')->whereNull('deleted_at')->whereIn('status', ['completada', 'en_operacion', 'confirmada'])->count(),
                'rating' => $reviews && (int) $reviews->total > 0 ? ['avg' => round((float) $reviews->avg, 1), 'count' => (int) $reviews->total] : null,
            ],
        ];
    }

    private function legal(string $slug): array
    {
        $agency = $this->profile->show()['agency'];
        $policies = $this->settings->section('policies');
        $claimsDays = (int) (DB::table('crm_claim_book_settings')->value('response_days') ?? 15);
        $locale = $this->locale->current();
        $sections = SiteLegalTexts::sections($slug, $locale, $agency, $policies, $claimsDays);

        $body = [];
        foreach ($sections as $heading => $paragraphs) {
            $body[] = "## {$heading}";
            foreach ($paragraphs as $paragraph) {
                $body[] = $paragraph;
            }
            $body[] = '';
        }

        $title = SiteLegalTexts::title($slug, $locale);

        return ['slug' => $slug, 'title' => $title, 'type' => 'Página legal', 'body' => trim(implode("\n", $body)), 'source' => 'agency', 'updated_at' => null, 'seo' => ['title' => $title, 'description' => null]];
    }

    private function published(): Builder
    {
        $today = $this->profile->today()->toDateString();

        return DB::table('cms_contents as c')
            ->leftJoin('iam_users as u', 'u.id', '=', 'c.author_id')
            ->whereNull('c.deleted_at')
            ->where('c.status', 'publicado')
            ->where('c.channel', 'like', '%Web%')
            ->where(fn ($query) => $query->whereNull('c.valid_from')->orWhere('c.valid_from', '<=', $today))
            ->where(fn ($query) => $query->whereNull('c.valid_to')->orWhere('c.valid_to', '>=', $today))
            ->select(['c.slug', 'c.title', 'c.type', 'c.channel', 'c.body', 'c.seo_title', 'c.seo_description', 'c.published_at', 'c.placement', 'c.cover_image_id', 'c.cover_alt', 'u.name as author']);
    }

    private function articles(): Builder
    {
        return $this->published()->where('c.type', 'Artículo')
            ->leftJoin('cms_categories as cat', fn ($join) => $join->on('cat.id', '=', 'c.category_id')->whereNull('cat.archived_at'))
            ->addSelect(['c.id', 'c.category_id', 'cat.slug as category_slug', 'cat.name as category_name', 'cat.name_en as category_name_en']);
    }

    private function localized(Collection $rows): Collection
    {
        $ids = $rows->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
        $available = app(CmsTranslations::class)->available($ids);
        $locale = $this->locale->current();
        $translations = app(CmsTranslations::class)->forLocale($ids, $locale);

        return $rows->map(function (stdClass $row) use ($available, $translations, $locale): stdClass {
            $copy = clone $row;
            $copy->locales = [CmsTranslations::DEFAULT, ...($available[(string) $row->id] ?? [])];
            $copy->locale = CmsTranslations::DEFAULT;
            $translation = $translations[(string) $row->id] ?? null;

            if ($translation !== null) {
                $copy->locale = $locale;
                $copy->title = $translation->title;
                $copy->seo_title = $translation->seo_title ?? $translation->title;
                $copy->seo_description = $translation->seo_description ?? $row->seo_description;
                $copy->body = $translation->body ?? $row->body;
            }

            $copy->category = $row->category_slug === null ? null : ['slug' => (string) $row->category_slug, 'name' => (string) CmsCategories::label($row->category_name, $row->category_name_en, $locale)];

            return $copy;
        });
    }

    private function summary(stdClass $row): array
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", (string) $row->body)), fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#') && ! str_starts_with($line, '- ') && ! str_starts_with($line, '![') && ! str_starts_with($line, '|')));
        $words = ArticleText::words((string) $row->body);

        return [
            'slug' => $row->slug,
            'title' => $this->title($row->title),
            'excerpt' => $row->seo_description ?: mb_strimwidth($lines[0] ?? '', 0, 220, '…'),
            'published_at' => $row->published_at,
            'author' => $row->author,
            'minutes' => max(1, (int) ceil($words / 200)),
            'cover' => $row->cover_image_id !== null ? ['id' => $row->cover_image_id, 'alt' => $row->cover_alt] : null,
            'category' => $row->category ?? null,
            'locale' => $row->locale ?? CmsTranslations::DEFAULT,
            'locales' => $row->locales ?? [CmsTranslations::DEFAULT],
        ];
    }

    private function title(string $title): string
    {
        return trim((string) preg_replace(self::TITLE_PREFIX, '', $title));
    }
}
