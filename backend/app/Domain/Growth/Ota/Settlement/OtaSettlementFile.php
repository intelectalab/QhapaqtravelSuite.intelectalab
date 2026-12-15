<?php

declare(strict_types=1);

namespace App\Domain\Growth\Ota\Settlement;

use App\Domain\Growth\Ota\OtaCatalog;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Files\TabularFile;
use Brick\Math\BigDecimal;

final class OtaSettlementFile
{
    public const ERROR = 'OTA-LIQ-01';

    public const MAX_LINES = 5000;

    private const HEADER_SCAN = 15;

    public function parse(string $path, string $format): array
    {
        $rows = TabularFile::rows($path, $format, self::ERROR);
        $aliases = OtaCatalog::SETTLEMENT_COLUMNS;
        [$index, $columns] = $this->header($rows, $aliases);

        if ($columns === null) {
            throw ApiException::unprocessable(self::ERROR, 'No encontramos los encabezados de la liquidación. La primera fila debe nombrar la referencia de la reserva y el neto (o el bruto y la comisión).');
        }

        $lines = [];

        foreach (array_slice($rows, $index + 1) as $cells) {
            $line = $this->line($cells, $columns);

            if ($line !== null) {
                $lines[] = $line;
            }
        }

        if ($lines === []) {
            throw ApiException::unprocessable(self::ERROR, 'La liquidación no tiene líneas con referencia de reserva e importe.');
        }

        if (count($lines) > self::MAX_LINES) {
            throw ApiException::unprocessable(self::ERROR, 'La liquidación supera las '.self::MAX_LINES.' líneas. Divídela por periodos.');
        }

        return $lines;
    }

    public static function normalize(array $line): ?array
    {
        $ref = trim((string) ($line['ref'] ?? ''));
        $gross = self::money($line['gross'] ?? null);
        $commission = self::money($line['commission'] ?? null);
        $net = self::money($line['net'] ?? null);

        if ($ref === '' || preg_match('/^(sub)?total\b/iu', $ref) === 1) {
            return null;
        }

        if ($net === null && $gross !== null && $commission !== null) {
            $net = (string) BigDecimal::of($gross)->minus($commission);
        }

        if ($net === null) {
            return null;
        }

        $currency = strtoupper(trim((string) ($line['currency'] ?? '')));
        $date = isset($line['date']) ? TabularFile::date((string) $line['date']) ?? TabularFile::date(substr((string) $line['date'], 0, 10)) : null;

        return [
            'ref' => mb_substr($ref, 0, 120),
            'date' => $date,
            'currency' => preg_match('/^[A-Z]{3}$/', $currency) === 1 ? $currency : null,
            'gross' => $gross,
            'commission' => $commission,
            'net' => $net,
        ];
    }

    private function header(array $rows, array $aliases): array
    {
        foreach (array_slice($rows, 0, self::HEADER_SCAN, true) as $index => $cells) {
            $names = array_map(fn (mixed $cell): string => TabularFile::header((string) $cell), $cells);
            $columns = [];

            foreach ($aliases as $field => $candidates) {
                $position = $this->find($names, $candidates);

                if ($position !== null) {
                    $columns[$field] = $position;
                }
            }

            if (isset($columns['ref']) && (isset($columns['net']) || (isset($columns['gross']) && isset($columns['commission'])))) {
                return [$index, $columns];
            }
        }

        return [0, null];
    }

    private function find(array $names, array $candidates): ?int
    {
        foreach ($candidates as $candidate) {
            $position = array_search(TabularFile::header($candidate), $names, true);

            if ($position !== false) {
                return (int) $position;
            }
        }

        return null;
    }

    private function line(array $cells, array $columns): ?array
    {
        $value = fn (string $field): ?string => isset($columns[$field]) ? trim((string) ($cells[$columns[$field]] ?? '')) : null;

        return self::normalize([
            'ref' => $value('ref'),
            'date' => $value('date'),
            'currency' => $value('currency'),
            'gross' => $value('gross'),
            'commission' => $value('commission'),
            'net' => $value('net'),
        ]);
    }

    private static function money(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $amount = is_int($value) || is_float($value) ? TabularFile::amount(number_format((float) $value, 2, '.', '')) : TabularFile::amount((string) $value);

        return $amount === null ? null : (string) BigDecimal::of($amount)->abs();
    }
}
