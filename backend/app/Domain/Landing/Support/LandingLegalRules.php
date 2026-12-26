<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class LandingLegalRules
{
    public const TITLE_MAX = 120;

    public const SUMMARY_MAX = 300;

    public const BODY_MAX = 8000;

    public const SECTIONS_MAX = 40;

    private const TOKENS = ['{producto}', '{razon_social}'];

    public function clean(array $input): array
    {
        $errors = [];
        $content = [
            'title' => $this->line($input['title'] ?? null, 'Título', 'title', self::TITLE_MAX, $errors),
            'summary' => $this->line($input['summary'] ?? null, 'Resumen', 'summary', self::SUMMARY_MAX, $errors),
            'sections' => [],
        ];
        $rows = is_array($input['sections'] ?? null) ? array_values(array_filter($input['sections'], 'is_array')) : [];

        if ($rows === [] || count($rows) > self::SECTIONS_MAX) {
            $errors['sections'] = 'El documento lleva de 1 a '.self::SECTIONS_MAX.' apartados.';
            $rows = [];
        }

        $anchors = [];

        foreach ($rows as $index => $row) {
            $title = $this->line($row['title'] ?? null, 'Título del apartado', "sections.{$index}.title", self::TITLE_MAX, $errors);
            $anchor = Str::slug($title);

            if ($title !== '' && in_array($anchor, $anchors, true)) {
                $errors["sections.{$index}.title"] = "Ya hay un apartado llamado «{$title}».";
            }

            $anchors[] = $anchor;
            $content['sections'][] = ['title' => $title, 'body' => $this->body($row['body'] ?? null, "sections.{$index}.body", $errors)];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $content;
    }

    private function line(mixed $input, string $label, string $path, int $max, array &$errors): string
    {
        $value = Str::squish(is_scalar($input) ? (string) $input : '');
        $this->check($value, $label, $path, $max, $errors);

        return $value;
    }

    private function body(mixed $input, string $path, array &$errors): string
    {
        $lines = array_map(Str::squish(...), preg_split('/\R/u', is_scalar($input) ? (string) $input : '') ?: []);
        $value = trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
        $this->check($value, 'Texto', $path, self::BODY_MAX, $errors);

        return $value;
    }

    private function check(string $value, string $label, string $path, int $max, array &$errors): void
    {
        preg_match_all('/\{[^{}\s]*\}/u', $value, $found);
        $unknown = array_values(array_diff($found[0], self::TOKENS));

        if ($value === '') {
            $errors[$path] = "Escribe «{$label}».";
        } elseif (mb_strlen($value) > $max) {
            $errors[$path] = "«{$label}» admite hasta {$max} caracteres.";
        } elseif ($unknown !== []) {
            $errors[$path] = "{$unknown[0]} no funciona en «{$label}». Puedes usar ".implode(' y ', self::TOKENS).'.';
        }
    }
}
