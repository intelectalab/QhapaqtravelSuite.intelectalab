<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CrmCatalog
{
    public const KINDS = ['lead_source', 'lead_channel', 'lead_interest', 'client_segment', 'activity_type', 'discard_reason', 'lost_reason'];

    public const UNCLASSIFIED = 'sin_clasificar';

    public const UNCLASSIFIED_LABEL = 'Sin clasificar';

    public const CLASSIFICATION = [
        'channel' => ['kind' => 'lead_channel', 'column' => 'channel_code', 'label' => 'canal'],
        'source' => ['kind' => 'lead_source', 'column' => 'source_code', 'label' => 'fuente'],
        'interest' => ['kind' => 'lead_interest', 'column' => 'interest_code', 'label' => 'interés'],
    ];

    private ?Collection $items = null;

    public function label(string $kind, ?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        return $this->items()->get($kind)?->firstWhere('code', $code)['label'] ?? (self::unclassifiable($kind, $code) ? self::UNCLASSIFIED_LABEL : $code);
    }

    public function has(string $kind, string $code): bool
    {
        return self::unclassifiable($kind, $code) || ($this->items()->get($kind)?->contains('code', $code) ?? false);
    }

    public function options(): Collection
    {
        return $this->items()->map(fn (Collection $items) => $items->values());
    }

    public static function classify(array $data): array
    {
        return collect(self::CLASSIFICATION)->mapWithKeys(fn (array $field, string $key): array => [$key => trim((string) ($data[$key] ?? '')) ?: self::UNCLASSIFIED])->all();
    }

    public static function missing(object $lead): array
    {
        return collect(self::CLASSIFICATION)->filter(fn (array $field): bool => ($lead->{$field['column']} ?? self::UNCLASSIFIED) === self::UNCLASSIFIED)->keys()->values()->all();
    }

    public static function missingText(array $missing): string
    {
        $labels = array_map(fn (string $key): string => self::CLASSIFICATION[$key]['label'], $missing);

        return count($labels) > 1 ? implode(', ', array_slice($labels, 0, -1)).' y '.end($labels) : (string) ($labels[0] ?? '');
    }

    private static function unclassifiable(string $kind, string $code): bool
    {
        return $code === self::UNCLASSIFIED && in_array($kind, array_column(self::CLASSIFICATION, 'kind'), true);
    }

    private function items(): Collection
    {
        return $this->items ??= DB::table('crm_catalog_items')->where('is_active', true)->orderBy('sort_order')->get(['kind', 'code', 'label', 'requires_detail'])
            ->map(fn (object $item) => ['kind' => $item->kind, 'code' => $item->code, 'label' => $item->label, 'requires_detail' => (bool) $item->requires_detail])
            ->groupBy('kind');
    }
}
