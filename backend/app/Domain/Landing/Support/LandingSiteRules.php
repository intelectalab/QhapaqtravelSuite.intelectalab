<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use Illuminate\Validation\ValidationException;

final class LandingSiteRules
{
    private const TITLE_LINES = 3;

    private array $errors = [];

    public function __construct(private readonly LandingSiteContent $content) {}

    public function clean(array $section, array $input, array $state): array
    {
        $this->errors = [];
        $values = [];

        foreach ($section['fields'] as $field) {
            if (array_key_exists($field['key'], $input)) {
                $values[$field['key']] = $field['type'] === 'list'
                    ? $this->rows($field, $input[$field['key']], $state)
                    : $this->field($field, $input[$field['key']], "values.{$field['key']}", $state);
            }
        }

        $this->assertValid();

        return $values;
    }

    private function assertValid(): void
    {
        if ($this->errors !== []) {
            throw ValidationException::withMessages($this->errors);
        }
    }

    private function rows(array $field, mixed $input, array $state): array
    {
        $path = "values.{$field['key']}";
        $rows = is_array($input) ? array_values(array_filter($input, 'is_array')) : [];

        if (count($rows) < $field['min'] || count($rows) > $field['max']) {
            $this->errors[$path] = $field['fixed'] ? "«{$field['label']}» debe conservar sus {$field['min']} elementos." : "«{$field['label']}» admite de {$field['min']} a {$field['max']} elementos.";

            return [];
        }

        return array_map(function (array $row, int $index) use ($field, $path, $state): array {
            $clean = $field['fixed'] ? ['id' => $field['default'][$index]['id']] : [];

            foreach ($field['fields'] as $sub) {
                $clean[$sub['key']] = $this->field($sub, $row[$sub['key']] ?? null, "{$path}.{$index}.{$sub['key']}", $state);
            }

            return $clean;
        }, $rows, array_keys($rows));
    }

    private function field(array $field, mixed $input, string $path, array $state): string|int|bool
    {
        return match ($field['type']) {
            'switch' => filter_var($input, FILTER_VALIDATE_BOOL),
            'number' => $this->number($field, $input, $path),
            'photo' => $this->photo($field, $input, $path, $state),
            default => $this->text($field, $input, $path),
        };
    }

    private function number(array $field, mixed $input, string $path): int
    {
        $number = filter_var($input, FILTER_VALIDATE_INT);

        if ($number === false || $number < $field['min'] || $number > $field['max']) {
            $this->errors[$path] = "«{$field['label']}» va de {$field['min']} a {$field['max']}.";

            return (int) $field['min'];
        }

        return $number;
    }

    private function photo(array $field, mixed $input, string $path, array $state): string
    {
        $key = is_string($input) ? trim($input) : '';

        if ($key === '' && ($field['optional'] ?? false)) {
            return '';
        }

        if ($key === '' || ! $this->content->hasPhoto($state, $key)) {
            $this->errors[$path] = "Elige una foto para «{$field['label']}».";
        }

        return $key;
    }

    private function text(array $field, mixed $input, string $path): string
    {
        $raw = is_scalar($input) ? (string) $input : '';
        $lines = array_values(array_filter(array_map(fn (string $line): string => trim((string) preg_replace('/\s+/u', ' ', $line)), preg_split('/\R/u', $raw) ?: []), fn (string $line): bool => $line !== ''));
        $value = implode($field['type'] === 'title' ? "\n" : ' ', $lines);

        if ($value === '' && ($field['fallback'] ?? null) !== '') {
            $this->errors[$path] = "Escribe «{$field['label']}».";
        } elseif (mb_strlen($value) > $field['max']) {
            $this->errors[$path] = "«{$field['label']}» admite hasta {$field['max']} caracteres.";
        } elseif ($field['type'] === 'title' && count($lines) > self::TITLE_LINES) {
            $this->errors[$path] = "«{$field['label']}» admite hasta ".self::TITLE_LINES.' líneas.';
        } elseif (($unknown = $this->unknownToken($field, $value)) !== null) {
            $allowed = implode(', ', array_map(fn (string $token): string => '{'.$token.'}', $this->tokens($field)));
            $this->errors[$path] = "{$unknown} no funciona en «{$field['label']}». Puedes usar {$allowed}.";
        }

        return $value;
    }

    private function tokens(array $field): array
    {
        return [...LandingSiteCatalog::BASE_TOKENS, ...($field['tokens'] ?? [])];
    }

    private function unknownToken(array $field, string $value): ?string
    {
        preg_match_all('/\{([^{}]*)\}/u', $value, $matches);

        foreach ($matches[1] as $token) {
            if (! in_array($token, $this->tokens($field), true)) {
                return '{'.$token.'}';
            }
        }

        return null;
    }
}
