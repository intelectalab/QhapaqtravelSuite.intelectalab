<?php

declare(strict_types=1);

namespace App\Domain\Growth\CatalogImport;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ImportReading
{
    public const PLACE_TYPES = ['Atracción', 'Lugar', 'Ruta', 'Zona'];

    public const CITY_TYPES = ['Ciudad', 'Provincia', 'Departamento'];

    public const WEIGHTS = ['name' => 0.3, 'destination' => 0.2, 'duration' => 0.15, 'price' => 0.25, 'currency' => 0.1];

    public const CHECKS = [
        'name' => 'Nombre del producto',
        'destination' => 'Destino del catálogo',
        'duration' => 'Duración escrita en la fuente',
        'price' => 'Precio por persona',
        'currency' => 'Moneda escrita en la fuente',
    ];

    private ?Collection $destinations = null;

    public function catalog(): Collection
    {
        return $this->destinations ??= DB::table('catalog_destinations')->whereNull('deleted_at')->orderBy('level')->orderBy('name')->get(['id', 'parent_id', 'name', 'type', 'level', 'path'])->keyBy('id');
    }

    public function context(): array
    {
        $catalog = $this->catalog()->take(300);

        return [
            'destinations' => $catalog->pluck('name')->unique()->values()->all(),
            'destination_tree' => $catalog->map(fn (object $row): string => "{$row->path} ({$row->type})")->values()->all(),
        ];
    }

    public function resolve(?string $raw): ?object
    {
        $needle = $this->normal((string) $raw);

        if ($needle === '') {
            return null;
        }

        $catalog = $this->catalog();
        $match = $catalog->first(fn (object $row): bool => $this->normal((string) $row->name) === $needle || $this->normal((string) $row->path) === $needle)
            ?? $catalog->sortByDesc('level')->first(fn (object $row): bool => mb_strlen($this->normal((string) $row->name)) >= 4 && (str_contains($needle, $this->normal((string) $row->name)) || str_contains($this->normal((string) $row->name), $needle)));

        return $match === null ? null : $this->city($match);
    }

    public function read(array $item): array
    {
        $destination = $this->resolve($item['destination'] ?? null) ?? $this->resolve($item['place'] ?? null);
        $price = $item['price'] ?? null;
        $checks = [
            'name' => trim((string) ($item['name'] ?? '')) !== '',
            'destination' => $destination !== null,
            'duration' => (bool) ($item['duration_stated'] ?? false),
            'price' => $price !== null && $price !== '' && is_numeric($price) && (float) $price > 0,
            'currency' => (bool) ($item['currency_stated'] ?? false) && ($price !== null && $price !== ''),
        ];
        $score = array_sum(array_map(fn (string $key): float => $checks[$key] ? self::WEIGHTS[$key] : 0.0, array_keys($checks)));
        $place = trim((string) ($item['place'] ?? '')) ?: trim((string) ($item['destination'] ?? ''));

        return [
            ...array_diff_key($item, array_flip(['duration_stated', 'currency_stated'])),
            'destination' => $destination?->name,
            'destination_id' => $destination?->id,
            'place' => $place !== '' && ($destination === null || $this->normal($place) !== $this->normal((string) $destination->name)) ? $place : null,
            'confidence' => round(min(1.0, $score), 2),
            'checks' => $checks,
        ];
    }

    private function city(object $row): object
    {
        $node = $row;
        $catalog = $this->catalog();

        while (in_array($node->type, self::PLACE_TYPES, true) && $node->parent_id !== null && $catalog->has($node->parent_id)) {
            $node = $catalog->get($node->parent_id);

            if (in_array($node->type, self::CITY_TYPES, true)) {
                return $node;
            }
        }

        return in_array($row->type, self::PLACE_TYPES, true) && in_array($node->type, self::CITY_TYPES, true) ? $node : $row;
    }

    private function normal(string $value): string
    {
        return Str::lower(trim(preg_replace('/\s+/u', ' ', Str::ascii($value)) ?? ''));
    }
}
