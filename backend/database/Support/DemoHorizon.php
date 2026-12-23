<?php

declare(strict_types=1);

namespace Database\Support;

use App\Domain\Platform\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DemoHorizon
{
    public const FROM = '2026-12-31';

    public const TO = '2027-12-31';

    public const MAIN = 'TNT-0001';

    private const YEAR = '2026';

    private const NEXT = '2027';

    private const EASTER_SHIFT = 357;

    public function __construct(private readonly Tenant $tenant) {}

    public static function applies(string $tenantCode): bool
    {
        return $tenantCode === self::MAIN || KitSeeds::hasPack($tenantCode);
    }

    public function extend(): array
    {
        if ($this->tenant->isSuspended() || ! self::applies((string) $this->tenant->code)) {
            return ['rates' => 0, 'services' => 0, 'seasons' => 0];
        }

        $rates = collect($this->read('products'))->flatMap(fn (array $product): array => $product['rates'] ?? [])->where('validTo', self::FROM)->pluck('id')->all();
        $services = collect($this->read('services'))->where('validTo', self::FROM)->pluck('id')->all();

        return [
            'rates' => $this->prolong('catalog_rates', $rates),
            'services' => $this->prolong('catalog_services', $services),
            'seasons' => $this->seasons(),
        ];
    }

    private function prolong(string $table, array $refs): int
    {
        return DB::table($table)->where('tenant_id', $this->tenant->getKey())->whereIn('ref', $refs)->where('valid_to', self::FROM)->update(['valid_to' => self::TO]);
    }

    private function seasons(): int
    {
        $refs = collect($this->read('seasons'))->filter(fn (array $season): bool => str_starts_with((string) $season['from'], self::YEAR))->pluck('id')->all();
        $rows = DB::table('catalog_seasons')->where('tenant_id', $this->tenant->getKey())->whereIn('ref', $refs)->where('status', 'activa')->whereNull('deleted_at')->orderBy('date_from')->get();
        $created = 0;

        foreach ($rows as $row) {
            $ref = $row->ref.'-'.self::NEXT;
            $from = $this->next((string) $row->date_from, (string) $row->name);
            $to = $this->next((string) $row->date_to, (string) $row->name);

            if ($this->taken($ref, $from, $to, (int) $row->priority)) {
                continue;
            }

            $id = (string) Str::uuid7();
            DB::table('catalog_seasons')->insert([
                'id' => $id,
                'tenant_id' => $this->tenant->getKey(),
                'ref' => $ref,
                'name' => str_replace(self::YEAR, self::NEXT, (string) $row->name),
                'type' => $row->type,
                'date_from' => $from,
                'date_to' => $to,
                'priority' => $row->priority,
                'factor' => $row->factor,
                'status' => 'activa',
            ]);
            $this->link((string) $row->id, $id);
            $created++;
        }

        return $created;
    }

    private function link(string $source, string $target): void
    {
        foreach (DB::table('catalog_product_seasons')->where('season_id', $source)->get() as $link) {
            DB::table('catalog_product_seasons')->insert([...array_diff_key((array) $link, array_flip(['id', 'created_at', 'updated_at'])), 'season_id' => $target]);
        }
    }

    private function taken(string $ref, string $from, string $to, int $priority): bool
    {
        return DB::table('catalog_seasons')->where('tenant_id', $this->tenant->getKey())
            ->where(fn ($query) => $query->where('ref', $ref)
                ->orWhere(fn ($q) => $q->where('priority', $priority)->where('status', 'activa')->whereNull('deleted_at')->where('date_from', '<=', $to)->where('date_to', '>=', $from)))
            ->exists();
    }

    private function next(string $date, string $name): string
    {
        $day = Carbon::parse($date);

        return (str_starts_with($name, 'Semana Santa') ? $day->addDays(self::EASTER_SHIFT) : $day->addYear())->toDateString();
    }

    private function read(string $name): array
    {
        $code = (string) $this->tenant->code;

        return $code === self::MAIN ? KitSeeds::read($name) : KitSeeds::within($code, fn (): array => KitSeeds::read($name));
    }
}
