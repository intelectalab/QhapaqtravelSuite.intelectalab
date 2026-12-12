<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Support;

use App\Domain\Shared\Money\Decimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PriceLimits
{
    private ?Collection $rules = null;

    public function clamp(string $productId, string $rateChannel, string $currency, string $price): ?array
    {
        $rules = $this->rules()->filter(fn (object $rule): bool => ($rule->channel === null || $rule->channel === $rateChannel)
            && ($rule->product_id === null || (string) $rule->product_id === $productId)
            && ($rule->currency === null || trim((string) $rule->currency) === $currency));
        $minimum = $rules->firstWhere('kind', 'Precio mínimo');
        $maximum = $rules->firstWhere('kind', 'Precio máximo');
        $amount = Decimal::money($price);

        if ($minimum !== null && $amount->isLessThan(Decimal::money($minimum->value))) {
            return ['price' => (string) Decimal::money($minimum->value), 'rule' => $minimum->ref, 'kind' => 'minimo', 'base_price' => (string) $amount];
        }

        if ($maximum !== null && $amount->isGreaterThan(Decimal::money($maximum->value))) {
            return ['price' => (string) Decimal::money($maximum->value), 'rule' => $maximum->ref, 'kind' => 'maximo', 'base_price' => (string) $amount];
        }

        return null;
    }

    private function rules(): Collection
    {
        return $this->rules ??= DB::table('catalog_price_rules')->where('status', 'activa')->whereIn('kind', ['Precio mínimo', 'Precio máximo'])
            ->whereNull('min_pax')->whereNull('customer_residency')
            ->orderBy('priority')->orderBy('ref')->get(['ref', 'kind', 'value', 'channel', 'product_id', 'currency']);
    }
}
