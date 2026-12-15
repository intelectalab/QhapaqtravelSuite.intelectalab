<?php

declare(strict_types=1);

namespace App\Domain\Shared\Files;

use App\Domain\Shared\Errors\ApiException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use DateTimeInterface;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

final class TabularFile
{
    public const FORMATS = ['csv', 'txt', 'xlsx'];

    private const DATE_FORMATS = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'd/m/y', 'd.m.Y', 'Y/m/d', 'Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'd/m/Y H:i'];

    public static function rows(string $path, string $format, string $errorCode): array
    {
        return $format === 'xlsx' ? self::xlsxRows($path, $errorCode) : self::textRows($path);
    }

    public static function format(string $extension): string
    {
        $format = strtolower($extension);

        return in_array($format, self::FORMATS, true) ? $format : 'csv';
    }

    public static function date(string $value): ?string
    {
        $value = trim($value);

        foreach (self::DATE_FORMATS as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($parsed !== false && $parsed->format($format) === $value) {
                return $parsed->format('Y-m-d');
            }
        }

        return null;
    }

    public static function amount(string $value): ?string
    {
        $clean = (string) preg_replace('/[^\d,.\-()]/u', '', $value);
        $negative = str_starts_with($clean, '-') || (str_starts_with($clean, '(') && str_ends_with($clean, ')'));
        $clean = trim($clean, '-+()');

        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $clean = strrpos($clean, ',') > strrpos($clean, '.') ? str_replace(['.', ','], ['', '.'], $clean) : str_replace(',', '', $clean);
        } elseif (str_contains($clean, ',')) {
            $clean = preg_match('/,\d{1,2}$/', $clean) === 1 ? str_replace(',', '.', $clean) : str_replace(',', '', $clean);
        }

        if (preg_match('/^\d+(\.\d{1,2})?$/', $clean) !== 1) {
            return null;
        }

        $amount = BigDecimal::of($clean)->toScale(2, RoundingMode::HALF_UP);

        return (string) ($negative ? $amount->negated() : $amount);
    }

    public static function header(string $value): string
    {
        $plain = mb_strtolower(trim($value));
        $plain = strtr($plain, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $plain));
    }

    private static function textRows(string $path): array
    {
        $content = (string) file_get_contents($path);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $rows = [];

        foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $raw) {
            if (trim($raw) === '') {
                continue;
            }

            $separator = collect([';', "\t", '|', ','])->first(fn (string $candidate): bool => substr_count($raw, $candidate) >= 2) ?? ';';
            $rows[] = str_getcsv($raw, $separator, '"', '');
        }

        return $rows;
    }

    private static function xlsxRows(string $path, string $errorCode): array
    {
        $rows = [];

        try {
            $reader = new Reader;
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = array_map(fn (mixed $value): string => $value instanceof DateTimeInterface ? $value->format('Y-m-d') : (string) $value, $row->toArray());
                }

                break;
            }

            $reader->close();
        } catch (Throwable) {
            throw ApiException::unprocessable($errorCode, 'No pudimos leer el archivo de Excel.');
        }

        return $rows;
    }
}
