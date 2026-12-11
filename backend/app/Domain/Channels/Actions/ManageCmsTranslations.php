<?php

declare(strict_types=1);

namespace App\Domain\Channels\Actions;

use App\Domain\Channels\Support\ChannelKit;
use App\Domain\Channels\Support\CmsTranslations;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageCmsTranslations
{
    public function __construct(private readonly AuditLogger $audit, private readonly ChannelKit $kit, private readonly CmsTranslations $translations) {}

    public function list(string $code): array
    {
        return $this->translations->list($this->content($code));
    }

    public function save(string $code, string $locale, array $data, User $actor): array
    {
        $content = $this->content($code);
        $this->assertLocale($locale);
        $before = $this->translations->find((string) $content->id, $locale);
        $values = [
            'title' => trim((string) $data['title']),
            'seo_title' => blank($data['seo_title'] ?? null) ? null : trim((string) $data['seo_title']),
            'seo_description' => blank($data['seo_description'] ?? null) ? null : trim((string) $data['seo_description']),
            'body' => blank($data['body'] ?? null) ? null : trim((string) $data['body']),
        ];

        if ($before !== null && collect($values)->every(fn (?string $value, string $key): bool => $before->{$key} === $value)) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios para guardar.');
        }

        if ($before === null) {
            DB::table('cms_content_translations')->insert(['id' => (string) Str::uuid7(), 'content_id' => $content->id, 'locale' => $locale, ...$values, 'updated_by' => $actor->getKey()]);
        } else {
            DB::table('cms_content_translations')->where('id', $before->id)->update([...$values, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        }

        $label = CmsTranslations::LABELS[$locale];
        $this->audit->log('Contenido CMS', (string) $content->code, $before === null ? 'traducir' : 'editar_traduccion', $before === null ? null : "{$label}: {$before->title}", "{$label}: {$values['title']}", actor: $actor);

        return $this->translations->list($content);
    }

    public function delete(string $code, string $locale, User $actor): array
    {
        $content = $this->content($code);
        $this->assertLocale($locale);
        $before = $this->translations->find((string) $content->id, $locale) ?? throw ApiException::notFound('El artículo no tiene esa traducción.');
        DB::table('cms_content_translations')->where('id', $before->id)->delete();
        $this->audit->log('Contenido CMS', (string) $content->code, 'quitar_traduccion', CmsTranslations::LABELS[$locale].": {$before->title}", null, actor: $actor);

        return $this->translations->list($content);
    }

    private function content(string $code): object
    {
        return $this->kit->row('cms_contents', $code);
    }

    private function assertLocale(string $locale): void
    {
        if (! CmsTranslations::supports($locale)) {
            throw ApiException::unprocessable('CMS-LANG-01', 'El blog se traduce a los idiomas del sitio: '.implode(', ', CmsTranslations::locales()).'.', ['field' => 'locale']);
        }
    }
}
