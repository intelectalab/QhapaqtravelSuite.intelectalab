<?php

declare(strict_types=1);

namespace App\Domain\Shared\Text;

final class ArticleText
{
    public const IMAGE = '/^!\[([^\]]*)\]\(imagen:([0-9a-f-]{36})\)$/i';

    public static function plain(string $body): string
    {
        $lines = [];

        foreach (preg_split('/\R/u', strip_tags($body)) ?: [] as $raw) {
            $line = trim($raw);

            if ($line === '' || preg_match(self::IMAGE, $line) === 1 || preg_match('/^\[\[maqueta:[a-z-]+\]\]$/', $line) === 1 || preg_match('/^(-{3,}|\*{3,})$/', $line) === 1 || preg_match('/^\|[\s:|-]+\|$/', $line) === 1) {
                continue;
            }

            $line = (string) preg_replace(['/^#+\s*/u', '/^[-*]\s+/u', '/^\d+[.)]\s+/u', '/^>\s*/u'], '', $line);
            $line = (string) preg_replace('/\[([^\]]+)\]\([^)\s]+\)/u', '$1', $line);
            $line = (string) preg_replace(['/\*+/u', '/(?<!\w)_|_(?!\w)/u', '/\|/u'], ['', '', ' '], $line);
            $lines[] = $line;
        }

        return trim(implode(' ', $lines));
    }

    public static function words(string $body): int
    {
        return count(preg_split('/\s+/u', self::plain($body), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    public static function imageIds(?string $body): array
    {
        preg_match_all('/!\[[^\]]*\]\(imagen:([0-9a-f-]{36})\)/i', (string) $body, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[1])));
    }
}
