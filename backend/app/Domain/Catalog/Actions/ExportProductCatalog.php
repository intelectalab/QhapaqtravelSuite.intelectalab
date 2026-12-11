<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Support\ProductDirectory;
use App\Domain\Iam\Models\User;
use App\Domain\Reports\Actions\QueueRecordExport;
use App\Domain\Reports\Support\RecordExports;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Collection;

final class ExportProductCatalog
{
    public const FILTERS = ['status', 'type', 'category', 'destination', 'q'];

    private const COLUMNS = [
        'code' => 'Código',
        'name' => 'Producto',
        'type' => 'Tipo',
        'category' => 'Categoría',
        'subcategory' => 'Subcategoría',
        'destination' => 'Destino',
        'duration' => 'Duración',
        'modality' => 'Modalidad',
        'status' => 'Estado',
        'channels' => 'Canales',
        'price_from' => 'Precio desde',
        'featured' => 'Destacado',
    ];

    public const MAX_ROWS = 5000;

    public function __construct(private readonly ProductDirectory $directory, private readonly QueueRecordExport $queue) {}

    public function __invoke(array $filters, User $actor): array
    {
        $filters = array_intersect_key($filters, array_flip(self::FILTERS));
        $rows = $this->filtered($this->directory->list(), $filters)->count();

        if ($rows > self::MAX_ROWS) {
            throw ApiException::unprocessable('EXPORT_TOO_LARGE', 'La exportación supera '.self::MAX_ROWS.' productos. Aplica un filtro y vuelve a intentarlo.');
        }

        return [
            ...($this->queue)($actor, RecordExports::CATALOG, 'Productos del catálogo', $filters, 'CSV'),
            'filename' => 'productos-'.now('America/Lima')->format('Ymd-Hi').'.csv',
            'content_type' => 'text/csv; charset=UTF-8',
        ];
    }

    public function build(array $filters): array
    {
        $rows = $this->filtered($this->directory->list(), $filters)->take(self::MAX_ROWS);
        $handle = fopen('php://temp', 'w+');
        fputcsv($handle, array_values(self::COLUMNS));
        foreach ($rows as $row) {
            fputcsv($handle, [
                $row['code'],
                $row['name'],
                $row['type'],
                $row['category'],
                $row['subcategory'] ?? '',
                $row['destination'],
                rtrim(rtrim(number_format((float) $row['duration']['value'], 2, '.', ''), '0'), '.').' '.$row['duration']['unit'],
                $row['modality'],
                $row['status'],
                implode(' · ', $row['channels']),
                $row['price_from'] ? "{$row['price_from']['currency']} {$row['price_from']['amount']}" : '',
                $row['featured'] ? 'sí' : 'no',
            ]);
        }
        rewind($handle);
        $csv = "\u{FEFF}".stream_get_contents($handle);
        fclose($handle);

        return ['content' => $csv, 'rows' => $rows->count()];
    }

    private function filtered(Collection $rows, array $filters): Collection
    {
        $filters = array_intersect_key($filters, array_flip(self::FILTERS));
        $q = isset($filters['q']) ? mb_strtolower($filters['q']) : null;

        return $rows->filter(function (array $row) use ($filters, $q): bool {
            foreach (['status', 'type', 'category', 'destination'] as $field) {
                if (isset($filters[$field]) && mb_strtolower((string) $row[$field]) !== mb_strtolower($filters[$field])) {
                    return false;
                }
            }

            return $q === null || str_contains(mb_strtolower($row['name'].' '.$row['code']), $q);
        })->values();
    }
}
