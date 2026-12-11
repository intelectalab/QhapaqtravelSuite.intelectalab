<?php

declare(strict_types=1);

namespace App\Domain\Channels\Actions;

use App\Domain\Channels\Support\CmsCategories;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageCmsCategories
{
    public const ENTITY = 'Categoría del blog';

    public function __construct(private readonly AuditLogger $audit, private readonly CmsCategories $categories) {}

    public function create(array $data, User $actor): array
    {
        $values = $this->values($data);
        $this->assertFree($values['slug']);
        $id = (string) Str::uuid7();
        DB::table('cms_categories')->insert([...$values, 'id' => $id, 'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey()]);
        $this->audit->log(self::ENTITY, $values['slug'], 'crear', null, $this->summary($values), actor: $actor);

        return $this->categories->show($id);
    }

    public function update(string $id, array $data, User $actor): array
    {
        $row = $this->categories->find($id);
        $this->assertVersion($row, $data);
        $values = $this->values($data);

        if ($values['slug'] !== $row->slug || $row->archived_at === null) {
            $this->assertFree($values['slug'], (string) $row->id, $row->archived_at !== null);
        }

        $before = $this->summary((array) $row);
        $after = $this->summary($values);

        if ($before === $after && (int) $row->sort_order === $values['sort_order'] && $row->description === $values['description']) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios para guardar.');
        }

        DB::table('cms_categories')->where('id', $row->id)->update([...$values, 'lock_version' => $row->lock_version + 1, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        $this->audit->log(self::ENTITY, $values['slug'], 'editar', $before, $after, actor: $actor);

        return $this->categories->show($id);
    }

    public function archive(string $id, User $actor): array
    {
        $row = $this->categories->find($id);

        if ($row->archived_at !== null) {
            throw ApiException::conflict('CMS-CAT-02', 'La categoría ya está archivada.');
        }

        DB::table('cms_categories')->where('id', $row->id)->update(['archived_at' => now(), 'lock_version' => $row->lock_version + 1, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        $articles = DB::table('cms_contents')->whereNull('deleted_at')->where('category_id', $row->id)->count();
        $this->audit->log(self::ENTITY, (string) $row->slug, 'archivar', $row->name, $articles === 1 ? '1 artículo queda sin categoría en el sitio' : "{$articles} artículos quedan sin categoría en el sitio", actor: $actor);

        return $this->categories->show($id);
    }

    public function restore(string $id, User $actor): array
    {
        $row = $this->categories->find($id);

        if ($row->archived_at === null) {
            throw ApiException::conflict('CMS-CAT-03', 'La categoría no está archivada.');
        }

        $this->assertFree((string) $row->slug, (string) $row->id);
        DB::table('cms_categories')->where('id', $row->id)->update(['archived_at' => null, 'lock_version' => $row->lock_version + 1, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        $this->audit->log(self::ENTITY, (string) $row->slug, 'restaurar', 'archivada', $row->name, actor: $actor);

        return $this->categories->show($id);
    }

    private function values(array $data): array
    {
        $name = trim((string) $data['name']);
        $slug = Str::limit(Str::slug(filled($data['slug'] ?? null) ? (string) $data['slug'] : $name), 60, '');

        if ($slug === '') {
            throw ApiException::unprocessable('CMS-CAT-04', 'Escribe un nombre con letras o números para armar la dirección.', ['field' => 'slug']);
        }

        return [
            'name' => $name,
            'name_en' => blank($data['name_en'] ?? null) ? null : trim((string) $data['name_en']),
            'slug' => $slug,
            'description' => blank($data['description'] ?? null) ? null : trim((string) $data['description']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }

    private function summary(array $values): string
    {
        return trim($values['name'].(filled($values['name_en'] ?? null) ? " · {$values['name_en']}" : '')." · /blog?categoria={$values['slug']}");
    }

    private function assertFree(string $slug, ?string $except = null, bool $archived = false): void
    {
        if ($archived) {
            return;
        }

        $taken = DB::table('cms_categories')->where('slug', $slug)->whereNull('archived_at')->when($except, fn ($query) => $query->where('id', '<>', $except))->exists();

        if ($taken) {
            throw ApiException::conflict('CMS-CAT-01', "Ya hay una categoría con la dirección {$slug}.");
        }
    }

    private function assertVersion(object $row, array $data): void
    {
        if (isset($data['lock_version']) && (int) $data['lock_version'] !== (int) $row->lock_version) {
            throw ApiException::conflict('VERSION_CONFLICT', 'Otra persona cambió la categoría. Recarga para ver la versión actual.');
        }
    }
}
