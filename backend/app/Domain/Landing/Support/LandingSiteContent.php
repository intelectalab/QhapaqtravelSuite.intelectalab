<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use App\Domain\Platform\Support\PlatformAudit;
use App\Domain\Platform\Support\PlatformSettings;
use Illuminate\Support\Facades\DB;

final class LandingSiteContent
{
    public const KEY = 'landing_site';

    public const ENTITY = 'Web pública';

    private const PHOTOS_KEY = 'landing_photos';

    private const STORES = [self::KEY => ['values' => [], 'order' => [], 'hidden' => []], self::PHOTOS_KEY => ['photos' => [], 'library' => []]];

    public function __construct(private readonly LandingSiteCatalog $catalog, private readonly PlatformAudit $audit) {}

    public function state(): array
    {
        $state = [];

        foreach (self::STORES as $key => $empty) {
            $state += [...$empty, ...array_intersect_key(PlatformSettings::read($key), $empty)];
        }

        return $state;
    }

    public function store(array $before, array $after, string $actorId): void
    {
        foreach (self::STORES as $key => $empty) {
            $value = array_intersect_key($after, $empty);

            if ($value !== array_intersect_key($before, $empty)) {
                PlatformSettings::write($key, $value, $actorId);
            }
        }
    }

    public function overview(bool $canManage): array
    {
        $row = DB::connection('pgsql_platform')->table('platform_settings')->where('key', self::KEY)->first(['lock_version', 'updated_at']);

        return [
            'catalog' => $this->catalog->all(),
            'content' => $this->published(),
            'usages' => (object) $this->usages(),
            'lock_version' => (int) ($row->lock_version ?? 0),
            'updated_at' => $row->updated_at ?? null,
            'history' => $this->audit->entries([self::ENTITY]),
            'can_manage' => $canManage,
        ];
    }

    public function published(): array
    {
        $state = $this->state();
        $known = $this->catalog->fields();

        return [
            'values' => (object) array_intersect_key($state['values'], $known),
            'order' => (object) $state['order'],
            'hidden' => (object) $state['hidden'],
            'photos' => (object) $state['photos'],
            'library' => (object) $state['library'],
        ];
    }

    public function value(array $state, string $path, array $field): mixed
    {
        return $state['values'][$path] ?? $field['default'];
    }

    public function usages(?array $state = null): array
    {
        $state ??= $this->state();
        $usages = [];

        foreach ($this->catalog->fields() as $path => ['page' => $page, 'section' => $section, 'field' => $field]) {
            $value = $this->value($state, $path, $field);
            $keys = match ($field['type']) {
                'photo' => [$value],
                'list' => collect($field['fields'])->where('type', 'photo')->flatMap(fn (array $sub): array => array_column((array) $value, $sub['key']))->all(),
                default => [],
            };

            foreach (array_unique(array_filter($keys)) as $key) {
                $usages[$key][] = ['page' => $page['key'], 'section' => $section['key'], 'label' => "{$page['label']} › {$section['label']}"];
            }
        }

        return $usages;
    }

    public function hasPhoto(array $state, string $key): bool
    {
        return $this->catalog->photo($key) !== null || isset($state['library'][$key]);
    }
}
