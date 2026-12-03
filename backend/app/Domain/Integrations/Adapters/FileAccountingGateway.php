<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Integrations\Contracts\AccountingGateway;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Support\IntegrationReadiness;

final class FileAccountingGateway implements AccountingGateway
{
    public const LAYOUTS = [
        'quickbooks' => [',', ['JournalDate', 'JournalNo', 'Account', 'Debits', 'Credits', 'Description', 'Class', 'Currency', 'ExchangeRate']],
        'xero' => [',', ['Date', 'Reference', 'AccountCode', 'Debit', 'Credit', 'Narration', 'TrackingOption', 'Currency', 'Rate']],
        'csv' => [',', ['fecha', 'comprobante', 'cuenta', 'debe', 'haber', 'glosa', 'centro_costo', 'moneda', 'tipo_cambio']],
    ];

    public const PENDING = ['contasis' => 'Contasis', 'concar' => 'Concar', 'siigo' => 'Siigo'];

    public function render(string $target, array $entries): array
    {
        if (isset(self::PENDING[$target])) {
            throw IntegrationReadiness::exception('accounting', sprintf('El formato de importación de %s todavía se está validando con un contador. Mientras tanto, exporta en CSV y tu contador lo importa con su plantilla.', self::PENDING[$target]));
        }

        [$separator, $header] = self::LAYOUTS[$target] ?? self::LAYOUTS['csv'];
        $lines = [implode($separator, $header)];

        foreach ($entries as $entry) {
            $values = [$entry['date'], $entry['document'], $entry['account'], $entry['debit'], $entry['credit'], $entry['description'], $entry['cost_center'] ?? '', $entry['currency'], $entry['fx_rate'] ?? ''];
            $lines[] = implode($separator, array_map(fn (mixed $value): string => $this->cell((string) $value, $separator), $values));
        }

        return ['content' => "\u{FEFF}".implode("\r\n", $lines)."\r\n", 'extension' => 'csv', 'mime' => 'text/csv'];
    }

    public function healthcheck(): AdapterResult
    {
        return AdapterResult::success('ok', null, ['targets' => array_keys(self::LAYOUTS)]);
    }

    private function cell(string $value, string $separator): string
    {
        $value = str_replace(["\r", "\n"], ' ', $value);

        if (preg_match('/^[=+\-@]/', $value) === 1 && ! is_numeric($value)) {
            $value = "'".$value;
        }

        return str_contains($value, $separator) || str_contains($value, '"') ? '"'.str_replace('"', '""', $value).'"' : $value;
    }
}
