<?php

declare(strict_types=1);

namespace App\Domain\Channels\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Text\ArticleText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CmsDirectory
{
    public const TYPES = ['Página', 'Artículo', 'Banner', 'Página legal', 'Landing'];

    public const CHANNELS = ['Web', 'Web / E-commerce', 'Web / Portal', 'Portal cliente', 'Portal pasajero', 'App pasajero'];

    public const STATUSES = ['borrador', 'en_revision', 'aprobado', 'publicado', 'despublicado'];

    public const TRANSITIONS = [
        'borrador' => ['en_revision'],
        'en_revision' => ['aprobado', 'borrador'],
        'aprobado' => ['publicado'],
        'publicado' => ['despublicado'],
        'despublicado' => ['en_revision'],
    ];

    public const ACTIONS = [
        'submit' => 'en_revision',
        'return' => 'borrador',
        'approve' => 'aprobado',
        'publish' => 'publicado',
        'unpublish' => 'despublicado',
    ];

    public const EDITOR_ACTIONS = ['submit'];

    public function overview(User $viewer, ?string $type = null): array
    {
        $rows = DB::table('cms_contents as c')
            ->join('iam_users as u', 'u.id', '=', 'c.author_id')
            ->leftJoin('cms_categories as cat', 'cat.id', '=', 'c.category_id')
            ->whereNull('c.deleted_at')
            ->when($type !== null, fn ($query) => $query->where('c.type', $type))
            ->orderByDesc('c.updated_at')
            ->get(['c.id', 'c.code', 'c.title', 'c.type', 'c.channel', 'c.slug', 'c.body', 'c.seo_title', 'c.seo_description', 'c.status', 'c.placement', 'c.valid_from', 'c.valid_to', 'c.published_at', 'c.unpublished_at', 'c.updated_at', 'c.lock_version', 'c.cover_image_id', 'c.cover_alt', 'c.category_id', 'c.author_id', 'cat.name as category_name', 'cat.archived_at as category_archived_at', 'u.name as author']);
        $approvers = $this->approvers();
        $translated = app(CmsTranslations::class)->available($rows->pluck('id')->map(fn (mixed $id): string => (string) $id)->all());

        $events = DB::table('cms_content_events as e')
            ->join('iam_users as u', 'u.id', '=', 'e.user_id')
            ->whereIn('e.content_id', $rows->pluck('id'))
            ->orderByDesc('e.occurred_at')
            ->get(['e.content_id', 'e.occurred_at', 'e.from_status', 'e.to_status', 'e.message', 'e.reason', 'u.name as user'])
            ->groupBy('content_id');

        return [
            'kpis' => collect(self::STATUSES)->mapWithKeys(fn (string $status): array => [$status => $rows->where('status', $status)->count()])->all(),
            'items' => $rows->map(fn (object $row): array => [
                'code' => $row->code,
                'title' => $row->title,
                'type' => $row->type,
                'channel' => $row->channel,
                'slug' => $row->slug,
                'body' => $row->body,
                'seo_title' => $row->seo_title,
                'seo_description' => $row->seo_description,
                'status' => $row->status,
                'placement' => $row->placement,
                'valid_from' => $row->valid_from,
                'valid_to' => $row->valid_to,
                'published_at' => $row->published_at,
                'updated_at' => $row->updated_at,
                'author' => $row->author,
                'lock_version' => (int) $row->lock_version,
                'cover_image_id' => $row->cover_image_id,
                'cover_alt' => $row->cover_alt,
                'category_id' => $row->category_id,
                'category' => $row->category_name === null ? null : ['id' => (string) $row->category_id, 'name' => (string) $row->category_name, 'archived' => $row->category_archived_at !== null],
                'translations' => $translated[(string) $row->id] ?? [],
                'next' => self::TRANSITIONS[$row->status] ?? [],
                'approval' => in_array('aprobado', self::TRANSITIONS[$row->status] ?? [], true) ? $this->approval((string) $row->author_id, $viewer, $approvers) : null,
                'log' => $this->log($events->get($row->id, [])),
            ])->values(),
            'types' => $type === null ? self::TYPES : [$type],
            'channels' => self::CHANNELS,
            'categories' => app(CmsCategories::class)->options(),
            'locales' => CmsTranslations::locales(),
            'can_publish' => $viewer->can('channels.cms.publish'),
            'can_edit' => $viewer->can('channels.cms.publish') || $viewer->can('channels.cms.edit'),
        ];
    }

    public function approvers(): array
    {
        return DB::table('iam_users as u')
            ->join('model_has_roles as mr', 'mr.model_id', '=', 'u.id')
            ->join('role_has_permissions as rp', 'rp.role_id', '=', 'mr.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->whereNull('u.deleted_at')->where('u.status', 'activo')->whereNull('u.client_id')->whereNull('u.agency_id')->where('p.name', 'channels.cms.publish')
            ->distinct()->orderBy('u.name')->get(['u.id', 'u.name'])
            ->mapWithKeys(fn (object $user): array => [(string) $user->id => (string) $user->name])->all();
    }

    public function approval(string $authorId, User $actor, ?array $approvers = null): ?array
    {
        if ($authorId !== (string) $actor->getKey()) {
            return null;
        }

        $others = array_values(array_diff_key($approvers ?? $this->approvers(), [$authorId => true]));

        if ($others === []) {
            return ['blocked' => false, 'message' => 'Escribiste este artículo y eres la única persona con permiso de aprobar: puedes hacerlo, y la bitácora registrará que lo aprobó su autor.'];
        }

        $shown = array_slice($others, 0, 3);
        $names = count($shown) === 1 ? $shown[0] : implode(', ', array_slice($shown, 0, -1)).' o '.end($shown);

        return ['blocked' => true, 'message' => "Escribiste este artículo: debe aprobarlo otra persona con permiso de publicar, como {$names}."];
    }

    public function show(string $code, User $viewer): array
    {
        return collect($this->overview($viewer)['items'])->firstWhere('code', $code) ?? throw ApiException::notFound('El contenido no existe.');
    }

    public function preview(array $data, string $subdomain): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        $body = trim((string) ($data['body'] ?? ''));
        $plain = ArticleText::plain($body);
        $paragraphs = array_values(array_filter(preg_split('/\R{2,}/', $body) ?: [], fn (string $part): bool => trim($part) !== ''));
        $html = implode('', array_map(fn (string $part): string => '<p>'.nl2br(e(trim($part)), false).'</p>', $paragraphs));
        $seoTitle = trim((string) ($data['seo_title'] ?? '')) ?: $title;
        $seoDescription = trim((string) ($data['seo_description'] ?? '')) ?: Str::limit($plain, 155, '…');
        $slug = trim((string) ($data['slug'] ?? '')) ?: Str::slug($title);
        $type = (string) ($data['type'] ?? 'Artículo');
        $path = match ($type) {
            'Artículo' => "/blog/{$slug}",
            'Página' => "/legal/{$slug}",
            default => "/{$slug}",
        };

        return [
            'html' => $html,
            'serp' => [
                'title' => Str::limit($seoTitle, 60, '…'),
                'url' => $subdomain.'.'.config('sites.domain').$path,
                'description' => $seoDescription,
                'title_length' => mb_strlen($seoTitle),
                'description_length' => mb_strlen($seoDescription),
                'warnings' => array_values(array_filter([
                    mb_strlen($seoTitle) > 60 ? 'El título SEO pasa de 60 caracteres y se cortará en el buscador.' : null,
                    mb_strlen($seoDescription) > 160 ? 'La descripción SEO pasa de 160 caracteres.' : null,
                    mb_strlen($seoDescription) < 50 ? 'La descripción SEO es muy corta.' : null,
                ])),
            ],
            'words' => ArticleText::words($body),
        ];
    }

    private function log(iterable $events): array
    {
        $entries = [];

        foreach ($events as $event) {
            $entries[] = ['at' => $event->occurred_at, 'user' => $event->user, 'message' => $event->message, 'reason' => $event->reason, 'to' => $event->to_status];
        }

        return $entries;
    }
}
