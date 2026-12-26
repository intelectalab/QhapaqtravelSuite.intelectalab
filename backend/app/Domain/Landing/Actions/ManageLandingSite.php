<?php

declare(strict_types=1);

namespace App\Domain\Landing\Actions;

use App\Domain\Landing\Support\LandingSiteCatalog;
use App\Domain\Landing\Support\LandingSiteContent;
use App\Domain\Landing\Support\LandingSiteRules;
use App\Domain\Landing\Support\PlatformBlogImages;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Concurrency\IfMatch;
use App\Domain\Shared\Errors\ApiException;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageLandingSite
{
    private const AUDIT_LENGTH = 300;

    public function __construct(
        private readonly LandingSiteCatalog $catalog,
        private readonly LandingSiteContent $content,
        private readonly LandingSiteRules $rules,
        private readonly PlatformBlogImages $images,
        private readonly PlatformSession $session,
    ) {}

    public function saveSection(string $page, string $section, array $input, int $version, PlatformUser $actor): array
    {
        $spec = $this->catalog->section($page, $section);

        return $this->change($version, $actor, function (array $state) use ($page, $section, $spec, $input, $actor): array {
            $changed = [];

            foreach ($this->rules->clean($spec, $input, $state) as $key => $value) {
                $field = collect($spec['fields'])->firstWhere('key', $key);
                $path = LandingSiteCatalog::path($page, $section, $key);
                $before = $this->content->value($state, $path, $field);

                if ($this->same($before, $value)) {
                    continue;
                }

                unset($state['values'][$path]);

                if (! $this->same($field['default'], $value)) {
                    $state['values'][$path] = $value;
                }

                $changed[] = $key;
                $this->log($page, "{$spec['label']} › {$field['label']}", 'actualizar', $this->describe($state, $field, $before), $this->describe($state, $field, $value), $actor);
            }

            return [$this->ensureChanged($changed !== [], $state), $changed];
        });
    }

    public function resetSection(string $page, string $section, int $version, PlatformUser $actor): array
    {
        $spec = $this->catalog->section($page, $section);

        return $this->change($version, $actor, function (array $state) use ($page, $section, $spec, $actor): array {
            $paths = array_map(fn (array $field): string => LandingSiteCatalog::path($page, $section, $field['key']), $spec['fields']);
            $edited = array_values(array_intersect($paths, array_keys($state['values'])));

            if ($edited === []) {
                throw ApiException::unprocessable('CFG-BR-01', 'Esta sección ya tiene su contenido original.');
            }

            $state['values'] = array_diff_key($state['values'], array_flip($edited));
            $this->log($page, $spec['label'], 'restablecer', null, 'Contenido original', $actor);

            return [$state, $edited];
        });
    }

    public function saveLayout(string $page, array $order, array $hidden, int $version, PlatformUser $actor): array
    {
        $spec = $this->catalog->page($page);
        $movable = $this->catalog->movable($page);
        $hideable = $this->catalog->hideable($page);

        if (count($order) !== count($movable) || array_diff($movable, $order) !== [] || array_diff($hidden, $hideable) !== []) {
            throw ApiException::unprocessable('LND-CNT-01', 'Las secciones no coinciden con las de esta página. Recárgala e inténtalo de nuevo.');
        }

        return $this->change($version, $actor, function (array $state) use ($page, $spec, $movable, $order, $hidden, $actor): array {
            $labels = array_column($spec['sections'], 'label', 'key');
            $names = fn (array $keys): string => implode(', ', array_map(fn (string $key): string => $labels[$key], $keys));
            $beforeOrder = $this->order($state, $page);
            $beforeHidden = $state['hidden'][$page] ?? [];
            $hidden = array_values(array_unique($hidden));
            $changed = [];

            if ($beforeOrder !== $order) {
                $changed[] = 'order';
                $this->log($page, 'Orden de las secciones', 'ordenar', $names($beforeOrder), $names($order), $actor);
            }

            foreach (array_diff($hidden, $beforeHidden) as $key) {
                $changed[] = $key;
                $this->log($page, $labels[$key], 'ocultar', 'Visible', 'Oculta', $actor);
            }

            foreach (array_diff($beforeHidden, $hidden) as $key) {
                $changed[] = $key;
                $this->log($page, $labels[$key] ?? $key, 'mostrar', 'Oculta', 'Visible', $actor);
            }

            unset($state['order'][$page], $state['hidden'][$page]);

            if ($order !== $movable) {
                $state['order'][$page] = $order;
            }

            if ($hidden !== []) {
                $state['hidden'][$page] = $hidden;
            }

            return [$this->ensureChanged($changed !== [], $state), $changed];
        });
    }

    public function addPhoto(UploadedFile $file, string $alt, PlatformUser $actor): array
    {
        $image = $this->images->store($file, PlatformBlogImages::LANDING, $actor, LandingSiteContent::ENTITY);

        $this->change(null, $actor, function (array $state) use ($image, $alt, $actor): array {
            $state['library'][$image['id']] = ['name' => pathinfo($image['name'], PATHINFO_FILENAME), 'alt' => $alt];
            $this->session->log(LandingSiteContent::ENTITY, 'Imágenes', 'agregar foto', null, $image['name'], $actor);

            return [$state, []];
        });

        return ['key' => $image['id'], ...$image];
    }

    public function savePhoto(string $key, ?UploadedFile $file, string $alt, PlatformUser $actor): void
    {
        $slot = $this->catalog->photo($key);

        if ($slot === null && ! isset($this->content->state()['library'][$key])) {
            throw ApiException::notFound('Esa foto no existe.');
        }

        if ($slot === null && $file !== null) {
            throw ApiException::unprocessable('LND-CNT-02', 'Para cambiar una foto agregada, sube otra y elígela en la sección.');
        }

        $image = $file === null ? null : $this->images->store($file, PlatformBlogImages::LANDING, $actor, LandingSiteContent::ENTITY);
        $replaced = null;

        $this->change(null, $actor, function (array $state) use ($key, $slot, $image, $alt, $actor, &$replaced): array {
            $group = $slot === null ? 'library' : 'photos';
            $before = $state[$group][$key] ?? ['image' => null, 'alt' => $slot['alt'] ?? ''];
            $after = [...$before, 'alt' => $alt];
            $label = 'Imágenes › '.($slot['label'] ?? $before['name']);

            if ($image !== null) {
                $replaced = $before['image'];
                $after['image'] = $image['id'];
                $this->session->log(LandingSiteContent::ENTITY, $label, 'cambiar foto', $before['image'] === null ? 'Original' : 'Foto propia', $image['name'], $actor);
            }

            if ($before['alt'] !== $alt) {
                $this->session->log(LandingSiteContent::ENTITY, $label, 'actualizar', $before['alt'], $alt, $actor);
            }

            $state[$group][$key] = $after;

            if ($slot !== null && $after['image'] === null && $alt === $slot['alt']) {
                unset($state['photos'][$key]);
            }

            return [$this->ensureChanged($before !== $after, $state), []];
        });

        $this->images->forget($replaced, PlatformBlogImages::LANDING);
    }

    public function removePhoto(string $key, PlatformUser $actor): void
    {
        $slot = $this->catalog->photo($key);
        $orphan = null;

        $this->change(null, $actor, function (array $state) use ($key, $slot, $actor, &$orphan): array {
            if ($slot !== null) {
                if (! isset($state['photos'][$key])) {
                    throw ApiException::unprocessable('CFG-BR-01', 'Esta foto ya es la original.');
                }

                $orphan = $state['photos'][$key]['image'];
                unset($state['photos'][$key]);
                $this->session->log(LandingSiteContent::ENTITY, "Imágenes › {$slot['label']}", 'restablecer', 'Foto propia', 'Original', $actor);

                return [$state, []];
            }

            $photo = $state['library'][$key] ?? throw ApiException::notFound('Esa foto no existe.');
            $usages = $this->content->usages($state)[$key] ?? [];

            if ($usages !== []) {
                throw ApiException::conflict('LND-CNT-03', 'La foto se usa en '.implode(', ', array_unique(array_column($usages, 'label'))).'. Elige otra ahí antes de borrarla.');
            }

            $orphan = $key;
            unset($state['library'][$key]);
            $this->session->log(LandingSiteContent::ENTITY, "Imágenes › {$photo['name']}", 'borrar', $photo['name'], null, $actor);

            return [$state, []];
        });

        $this->images->forget($orphan, PlatformBlogImages::LANDING);
    }

    private function change(?int $version, PlatformUser $actor, Closure $apply): array
    {
        return DB::connection('pgsql_platform')->transaction(function () use ($version, $actor, $apply): array {
            $table = DB::connection('pgsql_platform')->table('platform_settings');
            $table->clone()->insertOrIgnore(['key' => LandingSiteContent::KEY, 'value' => '{}', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $row = $table->clone()->where('key', LandingSiteContent::KEY)->lock('for no key update')->first(['lock_version']);

            if ($version !== null) {
                IfMatch::assertMatches($version, (int) ($row->lock_version), 'El contenido de la web');
            }

            $before = $this->content->state();
            [$state, $changed] = $apply($before);
            $this->content->store($before, $state, (string) $actor->getKey());

            return ['changed' => $changed, 'lock_version' => (int) $table->clone()->where('key', LandingSiteContent::KEY)->value('lock_version')];
        });
    }

    private function order(array $state, string $page): array
    {
        $movable = $this->catalog->movable($page);
        $stored = array_values(array_intersect($state['order'][$page] ?? [], $movable));

        return [...$stored, ...array_values(array_diff($movable, $stored))];
    }

    private function ensureChanged(bool $changed, array $state): array
    {
        return $changed ? $state : throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
    }

    private function same(mixed $before, mixed $after): bool
    {
        return $this->sorted($before) === $this->sorted($after);
    }

    private function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map($this->sorted(...), $value);
    }

    private function describe(array $state, array $field, mixed $value): string
    {
        $text = match ($field['type']) {
            'photo' => $this->photoName($state, (string) $value),
            'list' => implode(' · ', array_map(fn (array $row): string => $this->describeRow($state, $field, $row), (array) $value)),
            default => (string) $value,
        };

        return Str::limit($text, self::AUDIT_LENGTH);
    }

    private function describeRow(array $state, array $field, array $row): string
    {
        return implode(', ', array_map(fn (array $sub): string => match ($sub['type']) {
            'photo' => $this->photoName($state, (string) $row[$sub['key']]),
            'switch' => $row[$sub['key']] ? 'sí' : 'no',
            default => (string) $row[$sub['key']],
        }, $field['fields']));
    }

    private function photoName(array $state, string $key): string
    {
        return $key === '' ? 'Sin foto' : ($this->catalog->photo($key)['label'] ?? $state['library'][$key]['name'] ?? 'Foto borrada');
    }

    private function log(string $page, string $what, string $action, ?string $before, ?string $after, PlatformUser $actor): void
    {
        $this->session->log(LandingSiteContent::ENTITY, "{$this->catalog->page($page)['label']} › {$what}", $action, $before, $after, $actor);
    }
}
