<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ProductRouteStops
{
    public const TABLE = 'catalog_product_route_stops';

    public const MAX = 30;

    public function __construct(private readonly ProductSections $sections, private readonly AuditLogger $audit) {}

    public function list(string $productId): array
    {
        return DB::table(self::TABLE)->where('product_id', $productId)->orderBy('position')->get(['id', 'position', 'name', 'lat', 'lng'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'position' => (int) $row->position,
                'name' => (string) $row->name,
                'lat' => $row->lat === null ? null : (float) $row->lat,
                'lng' => $row->lng === null ? null : (float) $row->lng,
            ])->all();
    }

    public function create(string $code, ?int $version, User $actor, array $data): int
    {
        return $this->sections->edit($code, $version, $actor, function (object $product) use ($actor, $data): void {
            $count = DB::table(self::TABLE)->where('product_id', $product->id)->count();

            if ($count >= self::MAX) {
                throw ApiException::unprocessable('CAT-RT-01', 'El recorrido admite hasta '.self::MAX.' paradas.');
            }

            DB::table(self::TABLE)->insert([
                'id' => (string) Str::uuid7(),
                'product_id' => $product->id,
                'position' => $count + 1,
                ...$this->values($data),
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);
            $this->note($product, "Agregó la parada «{$data['name']}» al recorrido");
        });
    }

    public function update(string $code, ?int $version, User $actor, string $id, array $data): int
    {
        return $this->sections->edit($code, $version, $actor, function (object $product) use ($actor, $id, $data): void {
            $stop = $this->owned($product, $id);
            DB::table(self::TABLE)->where('id', $stop->id)->update([...$this->values($data), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->note($product, "Editó la parada «{$data['name']}» del recorrido", $stop->name);
        });
    }

    public function delete(string $code, ?int $version, User $actor, string $id): int
    {
        return $this->sections->edit($code, $version, $actor, function (object $product) use ($actor, $id): void {
            $stop = $this->owned($product, $id);
            DB::table(self::TABLE)->where('id', $stop->id)->delete();
            $this->renumber(DB::table(self::TABLE)->where('product_id', $product->id)->orderBy('position')->pluck('id')->map(fn ($value): string => (string) $value)->all(), $actor);
            $this->note($product, "Quitó la parada «{$stop->name}» del recorrido");
        });
    }

    public function reorder(string $code, ?int $version, User $actor, array $ids): int
    {
        return $this->sections->edit($code, $version, $actor, function (object $product) use ($actor, $ids): void {
            $current = DB::table(self::TABLE)->where('product_id', $product->id)->orderBy('position')->pluck('id')->map(fn ($value): string => (string) $value)->all();
            $ids = array_values($ids);

            if (count($ids) !== count($current) || array_diff($ids, $current) !== []) {
                throw ApiException::unprocessable('CAT-RT-02', 'Envía todas las paradas del recorrido, cada una una sola vez.');
            }

            if ($ids !== $current) {
                $this->renumber($ids, $actor);
                $this->note($product, 'Reordenó las paradas del recorrido');
            }
        });
    }

    private function renumber(array $ids, User $actor): void
    {
        foreach ($ids as $index => $id) {
            DB::table(self::TABLE)->where('id', $id)->update(['position' => $index + 1, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        }
    }

    private function values(array $data): array
    {
        $located = isset($data['lat'], $data['lng']) && is_numeric($data['lat']) && is_numeric($data['lng']);

        return [
            'name' => trim((string) $data['name']),
            'lat' => $located ? round((float) $data['lat'], 6) : null,
            'lng' => $located ? round((float) $data['lng'], 6) : null,
        ];
    }

    private function owned(object $product, string $id): object
    {
        if (! Str::isUuid($id)) {
            throw ApiException::notFound('La parada no existe.');
        }

        return DB::table(self::TABLE)->where('id', $id)->where('product_id', $product->id)->first() ?? throw ApiException::notFound('La parada no existe.');
    }

    private function note(object $product, string $after, ?string $before = null): void
    {
        $this->audit->log('Producto', (string) $product->code, 'modificar', $before === null ? null : mb_substr($before, 0, 500), mb_substr($after, 0, 500));
    }
}
