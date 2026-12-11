<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Support;

use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class ProductCarousels
{
    public function __construct(private readonly TenantContext $context, private readonly ProductSubresourceViews $views, private readonly SitePhotoRule $rule) {}

    public function overview(): array
    {
        $counts = DB::table('catalog_product_media')
            ->groupBy('product_id')
            ->selectRaw('product_id, count(*) as total, count(*) filter (where is_visible) as visible')
            ->get()->keyBy('product_id');
        $covers = DB::table('catalog_product_media')->where('is_visible', true)
            ->orderByDesc('is_main')->orderBy('sort_order')
            ->get(['product_id', 'storage_path', 'alt_text'])->unique('product_id')->keyBy('product_id');

        $items = $this->products()->get()->map(function (stdClass $row) use ($counts, $covers): array {
            $count = $counts->get($row->id);
            $cover = $covers->get($row->id);

            return [
                ...$this->summary($row),
                'total' => (int) ($count->total ?? 0),
                'visible' => (int) ($count->visible ?? 0),
                'cover' => $cover ? ['url' => $cover->storage_path, 'alt_text' => $cover->alt_text] : null,
            ];
        })->all();

        return ['subdomain' => $this->subdomain(), 'photo_rule' => $this->rule->summary(), 'items' => $items];
    }

    public function show(string $code): array
    {
        $product = $this->views->product($code);
        $row = $this->products()->where('p.id', $product->id)->first();

        return ['subdomain' => $this->subdomain(), 'photo_rule' => $this->rule->summary(), 'product' => $this->summary($row), 'photos' => $this->views->media($product)];
    }

    private function products(): Builder
    {
        return DB::table('catalog_products as p')
            ->join('catalog_product_types as t', 't.id', '=', 'p.product_type_id')
            ->join('catalog_destinations as d', 'd.id', '=', 'p.primary_destination_id')
            ->whereNull('p.deleted_at')
            ->where('p.status', '<>', 'ARCHIVED')
            ->orderBy('t.name')->orderBy('p.name')
            ->select(['p.id', 'p.code', 'p.name', 'p.slug', 'p.status', 'p.is_ecommerce', 't.name as type_name', 'd.name as destination_name']);
    }

    private function summary(stdClass $row): array
    {
        return ['code' => $row->code, 'name' => $row->name, 'slug' => $row->slug, 'status' => $row->status, 'type' => $row->type_name, 'destination' => $row->destination_name, 'on_site' => (bool) $row->is_ecommerce && $row->status === 'ACTIVE' && $row->slug !== null, 'for_site' => (bool) $row->is_ecommerce];
    }

    private function subdomain(): string
    {
        return (string) $this->context->tenant()->subdomain;
    }
}
