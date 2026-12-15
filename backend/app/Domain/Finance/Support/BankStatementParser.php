<?php

declare(strict_types=1);

namespace App\Domain\Finance\Support;

use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Files\TabularFile;

final class BankStatementParser
{
    public const FORMATS = TabularFile::FORMATS;

    private const MAX_LINES = 500;

    public function parse(string $path, string $format): array
    {
        $rows = TabularFile::rows($path, $format, 'FIN-BR-51');
        $lines = [];

        foreach ($rows as $cells) {
            $line = $this->line($cells);
            if ($line !== null) {
                $lines[] = $line;
            }
        }

        if ($lines === []) {
            throw ApiException::unprocessable('FIN-BR-51', 'El archivo no tiene líneas reconocibles. Cada fila debe traer fecha, descripción e importe con signo.');
        }

        if (count($lines) > self::MAX_LINES) {
            throw ApiException::unprocessable('FIN-BR-51', 'El extracto supera las '.self::MAX_LINES.' líneas. Divídelo por periodos.');
        }

        return $lines;
    }

    private function line(array $cells): ?array
    {
        $cells = array_values(array_filter(array_map(fn (mixed $cell): string => trim((string) $cell), $cells), fn (string $cell): bool => $cell !== ''));

        if (count($cells) < 3) {
            return null;
        }

        $date = TabularFile::date($cells[0]);
        $amount = TabularFile::amount($cells[count($cells) - 1]);

        if ($date === null || $amount === null || $amount === '0.00') {
            return null;
        }

        $description = trim(implode(' ', array_slice($cells, 1, -1)));

        return [
            'date' => $date,
            'description' => mb_substr(mb_strtoupper(preg_replace('/\s+/', ' ', $description) ?? $description), 0, 255),
            'amount' => $amount,
        ];
    }
}
