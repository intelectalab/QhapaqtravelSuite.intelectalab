<?php

declare(strict_types=1);

namespace App\Domain\Finance\Support;

use App\Domain\Admin\Support\TenantSettings;
use Closure;
use Illuminate\Support\Facades\DB;

final class DebitNoteSettings
{
    public const SECTION = 'currency';

    public const CATALOG = [
        '01' => 'Intereses por mora',
        '02' => 'Aumento en el valor',
        '03' => 'Penalidades u otros conceptos',
        '10' => 'Ajustes de operaciones de exportación',
        '11' => 'Ajustes afectos al IVAP',
    ];

    public const SERIES_KEYS = ['F' => 'debit_note_series_invoice', 'B' => 'debit_note_series_receipt'];

    public const SWITCHES = ['debit_note_receivable'];

    public const DEFAULTS = [
        'debit_note_series_invoice' => null,
        'debit_note_series_receipt' => null,
        'debit_note_reasons' => ['01', '02', '03'],
        'debit_note_receivable' => false,
    ];

    public function __construct(private readonly TenantSettings $settings) {}

    public static function withDefaults(array $stored): array
    {
        $reasons = self::codes((array) ($stored['debit_note_reasons'] ?? []));

        return [
            'debit_note_series_invoice' => self::series($stored['debit_note_series_invoice'] ?? null, 'F'),
            'debit_note_series_receipt' => self::series($stored['debit_note_series_receipt'] ?? null, 'B'),
            'debit_note_reasons' => $reasons === [] ? self::DEFAULTS['debit_note_reasons'] : $reasons,
            'debit_note_receivable' => (bool) ($stored['debit_note_receivable'] ?? false),
        ];
    }

    public static function codes(array $values): array
    {
        $wanted = array_map('strval', $values);

        return array_values(array_filter(array_map('strval', array_keys(self::CATALOG)), fn (string $code): bool => in_array($code, $wanted, true)));
    }

    public function values(): array
    {
        return self::withDefaults($this->settings->section(self::SECTION));
    }

    public function reasons(): array
    {
        return array_intersect_key(self::CATALOG, array_flip($this->values()['debit_note_reasons']));
    }

    public function seriesFor(string $prefix): ?string
    {
        return $this->values()[self::SERIES_KEYS[$prefix] ?? ''] ?? null;
    }

    public function createsReceivable(): bool
    {
        return $this->values()['debit_note_receivable'];
    }

    public static function automatic(): array
    {
        return collect(array_keys(self::SERIES_KEYS))->mapWithKeys(fn (string $prefix): array => [$prefix => DB::table('fin_document_series')->where('doc_type', '08')->where('active', true)->where('series', 'like', $prefix.'%')->orderBy('series')->value('series')])->all();
    }

    public static function seriesRules(string $prefix): array
    {
        $lower = mb_strtolower($prefix);

        return ['sometimes', 'nullable', 'string', "regex:/^[{$prefix}{$lower}][A-Za-z0-9]{3}$/", function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && DB::table('fin_document_series')->where('series', mb_strtoupper($value))->where('doc_type', '<>', '08')->exists()) {
                $fail('Esa serie ya la usa otro tipo de comprobante: elige otra para la nota de débito.');
            }
        }];
    }

    private static function series(mixed $value, string $prefix): ?string
    {
        $value = is_string($value) ? mb_strtoupper(trim($value)) : '';

        return preg_match('/^'.$prefix.'[A-Z0-9]{3}$/', $value) === 1 ? $value : null;
    }
}
