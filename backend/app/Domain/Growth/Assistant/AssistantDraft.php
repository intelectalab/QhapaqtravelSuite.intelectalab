<?php

declare(strict_types=1);

namespace App\Domain\Growth\Assistant;

use App\Domain\Catalog\Support\ProductDirectory;
use Illuminate\Support\Facades\DB;

final class AssistantDraft
{
    public const MAX_PENDING = 8;

    public function present(string $kind, array $output): array
    {
        $title = self::title((string) ($output['title'] ?? ''));
        [$pending, $notes] = self::pendingAndNotes($output);

        return match ($kind) {
            'itinerary' => [
                'title' => $title ?: 'Itinerario',
                'days' => collect($output['days'] ?? [])->map(fn (array $day): array => [
                    'day' => (int) ($day['day'] ?? 0),
                    'title' => (string) ($day['title'] ?? ''),
                    'detail' => (string) ($day['detail'] ?? ''),
                    'product_code' => $day['product_code'] ?? null,
                ])->values()->all(),
                'pending' => $pending,
                'notes' => $notes,
                'products' => $this->products(collect($output['days'] ?? [])->pluck('product_code')->all()),
            ],
            'quote_draft' => [
                'title' => $title ?: 'Propuesta',
                'pax' => (int) ($output['pax'] ?? 0),
                'items' => collect($output['items'] ?? [])->map(fn (array $item): array => [
                    'product_code' => (string) ($item['product_code'] ?? ''),
                    'name' => (string) ($item['name'] ?? ''),
                    'quantity' => (int) ($item['quantity'] ?? 1),
                ])->values()->all(),
                'pending' => $pending,
                'notes' => $notes,
                'products' => $this->products(collect($output['items'] ?? [])->pluck('product_code')->all()),
            ],
            'product_import' => [
                'title' => 'Productos propuestos',
                'text' => collect($output['products'] ?? [])->map(fn (mixed $product): string => '· '.(is_array($product) ? (string) ($product['name'] ?? '') : (string) $product))->filter(fn (string $line): bool => $line !== '· ')->implode("\n"),
                'pending' => [],
                'notes' => 'Se revisan y se crean desde Catálogo › Importar.',
            ],
            default => ['title' => null, 'text' => (string) ($output['text'] ?? ''), 'pending' => [], 'notes' => ''],
        };
    }

    public function text(string $kind, array $output): string
    {
        $draft = $this->present($kind, $output);
        $pending = $draft['pending'] === [] ? '' : "\n\nPor confirmar con el cliente:\n".collect($draft['pending'])->map(fn (string $line): string => '· '.$line)->implode("\n");
        $notes = $draft['notes'] === '' ? '' : "\n\n".$draft['notes'];

        if ($kind === 'itinerary') {
            $days = collect($draft['days'])->map(function (array $day) use ($draft): string {
                $product = $day['product_code'] !== null ? ($draft['products'][$day['product_code']]['name'] ?? null) : null;

                return 'Día '.$day['day'].': '.$day['title'].($day['detail'] !== '' ? "\n".$day['detail'] : '').($product !== null ? "\nServicio: ".$product : '');
            })->implode("\n\n");

            return 'Borrador del asistente · '.$draft['title']."\n\n".$days.$pending.$notes;
        }

        if ($kind === 'quote_draft') {
            $items = collect($draft['items'])->map(fn (array $item): string => '· '.$item['name'].' × '.$item['quantity'])->implode("\n");

            return 'Borrador del asistente · '.$draft['title']."\nPasajeros: ".$draft['pax'].($items !== '' ? "\n\n".$items : '').$pending.$notes;
        }

        return $draft['text'];
    }

    public static function title(string $title): string
    {
        $clean = trim((string) preg_replace('/^\s*borrador\s*[:·\-–—]\s*/iu', '', trim($title)));

        return mb_strtoupper(mb_substr($clean, 0, 1)).mb_substr($clean, 1);
    }

    private static function pendingAndNotes(array $output): array
    {
        $notes = trim((string) ($output['notes'] ?? ''));
        $pending = collect((array) ($output['pending'] ?? []))->map(fn ($line): string => trim((string) $line))->filter()->take(self::MAX_PENDING)->values()->all();

        if ($pending !== [] || $notes === '') {
            return [$pending, $notes];
        }

        $parts = preg_split('/\s*(?:^|\s)\d{1,2}\)\s+/u', $notes) ?: [];

        if (count($parts) < 3) {
            return [[], $notes];
        }

        $intro = trim((string) preg_replace('/(?:^|(?<=[.!?])\s+)[^.!?]*:\s*$/u', '', trim((string) array_shift($parts))));
        $lines = collect($parts)->map(fn (string $part): string => trim($part))->filter()->values();
        $last = (string) $lines->pop();
        $tail = '';

        if (preg_match('/^(.+?[.?!])\s+(Además|Adicionalmente|También|Nota)\b(.+)$/su', $last, $match) === 1) {
            $last = trim($match[1]);
            $tail = trim($match[2].$match[3]);
        }

        $pending = $lines->push($last)->filter()->take(self::MAX_PENDING)->values()->all();

        return [$pending, trim($intro.($tail !== '' ? ' '.$tail : ''))];
    }

    private function products(array $codes): array
    {
        $codes = array_values(array_unique(array_filter($codes, fn ($code): bool => is_string($code) && $code !== '')));

        if ($codes === []) {
            return [];
        }

        $rows = DB::table('catalog_products as p')->leftJoin('catalog_destinations as d', 'd.id', '=', 'p.primary_destination_id')
            ->whereIn('p.code', $codes)->whereNull('p.deleted_at')
            ->get(['p.id', 'p.code', 'p.name', 'd.name as destination', 'p.duration_value', 'p.duration_unit']);
        $prices = ProductDirectory::pricesFrom(null, $rows->pluck('id')->all());

        return $rows->mapWithKeys(fn (object $row): array => [(string) $row->code => [
            'code' => (string) $row->code,
            'name' => (string) $row->name,
            'destination' => $row->destination === null ? null : (string) $row->destination,
            'duration' => ['value' => (float) $row->duration_value, 'unit' => (string) $row->duration_unit],
            'price_from' => $prices[$row->id] ?? null,
        ]])->all();
    }
}
