<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Booking\Support\TenantBookingEngine;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

final class ProductChildRatio
{
    public const DEFAULT_CHILDREN = 2;

    private const NO_PRODUCT = '00000000-0000-0000-0000-000000000000';

    public function __construct(
        private readonly TenantBookingEngine $engine,
        private readonly AuditLogger $audit,
    ) {}

    public function state(?string $productId): array
    {
        $stored = $productId === null ? null : DB::table('catalog_pax_rules')->where('product_id', $productId)->first(['max_children_per_adult', 'children_ratio_enabled', 'adults_per_children']);

        if ($stored !== null) {
            return [
                'enabled' => (bool) $stored->children_ratio_enabled,
                'adults' => (int) $stored->adults_per_children,
                'children' => max(1, (int) $stored->max_children_per_adult),
                'inherited' => false,
            ];
        }

        $effective = $this->engine->paxRulesFor($productId ?? self::NO_PRODUCT);
        $children = (int) ($effective['maxChildrenPerAdult'] ?? 99);

        return [
            'enabled' => $children < 99,
            'adults' => max(1, (int) ($effective['adultsPerChildren'] ?? 1)),
            'children' => $children < 99 ? max(1, $children) : self::DEFAULT_CHILDREN,
            'inherited' => true,
        ];
    }

    public function apply(object $product, ?array $ratio, User $actor): bool
    {
        if ($ratio === null) {
            return false;
        }

        $next = ['enabled' => (bool) $ratio['enabled'], 'adults' => (int) $ratio['adults'], 'children' => (int) $ratio['children']];
        $current = $this->state((string) $product->id);

        if ($next === array_intersect_key($current, $next)) {
            return false;
        }

        $values = ['children_ratio_enabled' => $next['enabled'], 'adults_per_children' => $next['adults'], 'max_children_per_adult' => $next['children']];
        $stored = DB::table('catalog_pax_rules')->where('product_id', $product->id)->value('id');

        $stored !== null
            ? DB::table('catalog_pax_rules')->where('id', $stored)->update([...$values, 'updated_by' => $actor->getKey(), 'updated_at' => now()])
            : DB::table('catalog_pax_rules')->insert([...$this->inheritedRow((string) $product->id), ...$values, 'product_id' => $product->id, 'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey()]);

        $this->audit->log('Producto', (string) $product->code, 'reglas_pasajeros', self::describe($current), self::describe($next));

        return true;
    }

    public static function describe(array $ratio): string
    {
        if (! $ratio['enabled']) {
            return 'Sin límite de niños por adulto';
        }

        return $ratio['adults'] === 1 ? "Máximo {$ratio['children']} niño(s) por adulto" : "Mínimo {$ratio['adults']} adultos por cada {$ratio['children']} niño(s)";
    }

    private function inheritedRow(string $productId): array
    {
        $rules = $this->engine->paxRulesFor($productId);

        return [
            'adult_min_age' => (int) $rules['adultMinAge'],
            'child_min_age' => (int) $rules['childMinAge'],
            'child_max_age' => (int) $rules['childMaxAge'],
            'infant_max_age' => (int) $rules['infantMaxAge'],
            'child_pays' => (bool) ($rules['childPays'] ?? true),
            'child_price_pct' => min(100, (float) ($rules['childPricePct'] ?? 100)),
            'infant_allowed' => (bool) ($rules['infantAllowed'] ?? true),
            'infant_pays' => (bool) ($rules['infantPays'] ?? false),
            'max_infants_per_adult' => min(5, (int) ($rules['maxInfantsPerAdult'] ?? 1)),
            'min_adults' => min(10, (int) ($rules['minAdults'] ?? 1)),
        ];
    }
}
