<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use Illuminate\Support\Str;

final class PersonName
{
    public const PARTS = ['given_names', 'paternal_surname', 'maternal_surname'];

    public const PARTICLES = ['de', 'del', 'la', 'las', 'los', 'y', 'da', 'das', 'do', 'dos', 'di', 'van', 'von', 'der', 'den', 'le', 'du', 'mac'];

    public static function rules(string $legacy = 'name', string $prefix = '', bool $required = true): array
    {
        return [
            $prefix.'given_names' => [...($required ? ['required_without:'.$prefix.$legacy] : []), 'nullable', 'string', 'min:2', 'max:80'],
            $prefix.'paternal_surname' => ['required_with:'.$prefix.'given_names', 'nullable', 'string', 'min:2', 'max:60'],
            $prefix.'maternal_surname' => ['nullable', 'string', 'max:60'],
        ];
    }

    public static function messages(string $prefix = ''): array
    {
        return [
            $prefix.'given_names.*' => 'Escribe los nombres.',
            $prefix.'paternal_surname.*' => 'Escribe el apellido paterno.',
            $prefix.'maternal_surname.*' => 'Revisa el apellido materno.',
        ];
    }

    public static function given(array $data): bool
    {
        return self::clean($data['given_names'] ?? null) !== null;
    }

    public static function values(array $data, string $legacy = 'name', string $column = 'full_name'): array
    {
        if (! self::given($data)) {
            return [$column => self::clean($data[$legacy] ?? null) ?? ''];
        }

        $parts = self::parts($data['given_names'] ?? null, $data['paternal_surname'] ?? null, $data['maternal_surname'] ?? null);

        return [$column => self::compose($parts), ...$parts];
    }

    public static function fromFirstLast(?string $first, ?string $last, string $column = 'full_name'): array
    {
        [$paternal, $maternal] = self::splitSurnames((string) $last);
        $parts = self::parts($first, $paternal, $maternal);

        return [$column => self::compose($parts), ...$parts];
    }

    public static function parts(?string $given, ?string $paternal, ?string $maternal): array
    {
        return [
            'given_names' => Str::limit((string) self::clean($given), 80, ''),
            'paternal_surname' => self::clean($paternal) === null ? null : Str::limit((string) self::clean($paternal), 60, ''),
            'maternal_surname' => self::clean($maternal) === null ? null : Str::limit((string) self::clean($maternal), 60, ''),
        ];
    }

    public static function compose(array $parts): string
    {
        return Str::limit(implode(' ', array_filter([$parts['given_names'] ?? null, $parts['paternal_surname'] ?? null, $parts['maternal_surname'] ?? null], fn (?string $part): bool => $part !== null && $part !== '')), 200, '');
    }

    public static function splitSurnames(string $surnames): array
    {
        $tokens = [];
        $pending = '';

        foreach (preg_split('/\s+/u', trim($surnames), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (in_array(mb_strtolower($word), self::PARTICLES, true)) {
                $pending .= $word.' ';

                continue;
            }

            $tokens[] = $pending.$word;
            $pending = '';
        }

        if ($pending !== '' && $tokens === []) {
            $tokens[] = trim($pending);
        } elseif ($pending !== '') {
            $tokens[count($tokens) - 1] .= ' '.trim($pending);
        }

        return match (count($tokens)) {
            0 => [null, null],
            1 => [$tokens[0], null],
            default => [implode(' ', array_slice($tokens, 0, -1)), $tokens[count($tokens) - 1]],
        };
    }

    public static function of(object $row): array
    {
        return [
            'given_names' => $row->given_names ?? null,
            'paternal_surname' => $row->paternal_surname ?? null,
            'maternal_surname' => $row->maternal_surname ?? null,
        ];
    }

    private static function clean(mixed $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : $value;
    }
}
