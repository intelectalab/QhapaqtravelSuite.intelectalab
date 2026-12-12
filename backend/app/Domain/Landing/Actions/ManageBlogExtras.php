<?php

declare(strict_types=1);

namespace App\Domain\Landing\Actions;

use App\Domain\Landing\Support\BlogPreviewToken;
use App\Domain\Landing\Support\BlogTranslations;
use App\Domain\Landing\Support\LandingBlog;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageBlogExtras
{
    public const SITE_PATHS = ['kipucontrol' => 'kipucontrol', 'rutas-libres' => 'rutaslibres'];

    private const ENTITY = ['kipucontrol' => 'Blog comercial', 'rutaslibres' => 'Blog Rutas Libres'];

    public function __construct(private readonly PlatformSession $session, private readonly BlogPreviewToken $tokens, private readonly BlogTranslations $translations) {}

    public function preview(string $site, string $id, PlatformUser $actor): array
    {
        $post = $this->row($site, $id);
        $issued = $this->tokens->issue((string) $post->id);
        $this->session->log(self::ENTITY[$post->site], (string) $post->slug, 'vista_previa', null, 'Enlace de vista previa válido por '.BlogPreviewToken::MINUTES.' minutos', $actor);

        return [...$issued, 'minutes' => BlogPreviewToken::MINUTES, 'locales' => $this->translations->locales((string) $post->id)];
    }

    public function draft(string $token, mixed $locale): array
    {
        $verified = $this->tokens->verify($token);
        $post = $this->db()->table('platform_blog_posts')->where('id', $verified['post_id'])->first() ?? throw ApiException::notFound('El artículo de la vista previa ya no existe.');
        $lang = BlogTranslations::locale($locale);
        $row = $this->translations->apply($post, $lang);

        return [
            'site' => (string) $post->site,
            'site_label' => ProductName::text(LandingBlog::SITES[$post->site] ?? $post->site),
            'status' => (string) $post->status,
            'slug' => (string) $post->slug,
            'title' => (string) $row->title,
            'title_accent' => $lang === BlogTranslations::DEFAULT ? $post->title_accent : null,
            'excerpt' => (string) $row->excerpt,
            'body' => (string) ($row->body ?? ''),
            'category_label' => LandingBlog::CATEGORIES[$post->site][(string) $post->category] ?? null,
            'city' => $post->city,
            'author' => $post->author_name,
            'words' => LandingBlog::words((string) ($row->body ?? '')),
            'cover' => $post->cover_image_id !== null ? ['id' => (string) $post->cover_image_id, 'alt' => $post->cover_alt] : null,
            'locale' => $lang,
            'locales' => $this->translations->locales((string) $post->id),
            'updated_at' => Carbon::parse($post->updated_at)->toIso8601String(),
            'expires_at' => $verified['expires_at'],
        ];
    }

    public function translations(string $site, string $id): array
    {
        $post = $this->row($site, $id);

        return ['items' => $this->translations->list((string) $post->id), 'source' => ['title' => (string) $post->title, 'words' => (int) $post->word_count]];
    }

    public function saveTranslation(string $site, string $id, string $locale, array $data, PlatformUser $actor): array
    {
        $post = $this->row($site, $id);
        $this->assertLocale($locale);
        $before = $this->translations->find((string) $post->id, $locale);
        $body = trim((string) ($data['body'] ?? ''));
        $values = ['title' => trim((string) $data['title']), 'excerpt' => trim((string) $data['excerpt']), 'body' => $body === '' ? null : $body];

        if ($before !== null && $before->title === $values['title'] && $before->excerpt === $values['excerpt'] && $before->body === $values['body']) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios para guardar.');
        }

        $this->db()->table('platform_blog_post_translations')->upsert(
            [['id' => $before->id ?? (string) Str::uuid7(), 'post_id' => $post->id, 'locale' => $locale, ...$values, 'updated_by' => $actor->getKey(), 'created_at' => $before->created_at ?? now(), 'updated_at' => now()]],
            ['post_id', 'locale'],
            ['title', 'excerpt', 'body', 'updated_by', 'updated_at'],
        );
        $label = BlogTranslations::LOCALES[$locale];
        $this->session->log(self::ENTITY[$post->site], (string) $post->slug, $before === null ? 'traducir' : 'editar_traduccion', $before === null ? null : "{$label}: {$before->title}", "{$label}: {$values['title']}", $actor);

        return $this->translations($site, $id);
    }

    public function deleteTranslation(string $site, string $id, string $locale, PlatformUser $actor): array
    {
        $post = $this->row($site, $id);
        $this->assertLocale($locale);
        $before = $this->translations->find((string) $post->id, $locale) ?? throw ApiException::notFound('El artículo no tiene esa traducción.');
        $this->db()->table('platform_blog_post_translations')->where('id', $before->id)->delete();
        $this->session->log(self::ENTITY[$post->site], (string) $post->slug, 'quitar_traduccion', BlogTranslations::LOCALES[$locale].": {$before->title}", null, $actor);

        return $this->translations($site, $id);
    }

    private function assertLocale(string $locale): void
    {
        if (! array_key_exists($locale, BlogTranslations::LOCALES)) {
            throw ApiException::unprocessable('BLOG-LANG-01', 'El blog se traduce al inglés (en) o al portugués (pt).', ['field' => 'locale']);
        }
    }

    private function row(string $site, string $id): object
    {
        $code = self::SITE_PATHS[$site] ?? null;
        $row = $code !== null && Str::isUuid($id) ? $this->db()->table('platform_blog_posts')->where('site', $code)->where('id', $id)->first() : null;

        return $row ?? throw ApiException::notFound('El artículo no existe.');
    }

    private function db(): ConnectionInterface
    {
        return DB::connection('pgsql_platform');
    }
}
