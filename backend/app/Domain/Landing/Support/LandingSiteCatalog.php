<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use App\Domain\Shared\Errors\ApiException;

final class LandingSiteCatalog
{
    public const PATH = 'landing/site-content.json';

    public const BASE_TOKENS = ['producto', 'asistente', 'razon_social'];

    private ?array $catalog = null;

    public function all(): array
    {
        return $this->catalog ??= (array) json_decode((string) file_get_contents(resource_path(self::PATH)), true, 512, JSON_THROW_ON_ERROR);
    }

    public function page(string $page): array
    {
        return collect($this->all()['pages'])->firstWhere('key', $page) ?? throw ApiException::notFound('Esa página no existe.');
    }

    public function section(string $page, string $section): array
    {
        return collect($this->page($page)['sections'])->firstWhere('key', $section) ?? throw ApiException::notFound('Esa sección no existe.');
    }

    public function photo(string $key): ?array
    {
        return collect($this->all()['photos'])->firstWhere('key', $key);
    }

    public function fields(): array
    {
        $fields = [];

        foreach ($this->all()['pages'] as $page) {
            foreach ($page['sections'] as $section) {
                foreach ($section['fields'] as $field) {
                    $fields[self::path($page['key'], $section['key'], $field['key'])] = ['page' => $page, 'section' => $section, 'field' => $field];
                }
            }
        }

        return $fields;
    }

    public function movable(string $page): array
    {
        return array_column(array_filter($this->page($page)['sections'], fn (array $section): bool => $section['movable']), 'key');
    }

    public function hideable(string $page): array
    {
        return array_column(array_filter($this->page($page)['sections'], fn (array $section): bool => $section['hideable']), 'key');
    }

    public static function path(string $page, string $section, string $field): string
    {
        return "{$page}.{$section}.{$field}";
    }
}
