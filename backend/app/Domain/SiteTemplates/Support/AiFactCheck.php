<?php

declare(strict_types=1);

namespace App\Domain\SiteTemplates\Support;

final class AiFactCheck
{
    private const PATTERN = '/(?:S\/\s?|US\$\s?|\$\s?)?\d+(?:[.,:\s]\d+)*(?:\s?(?:m\.?s\.?n\.?m\.?|msnm|m|km|h|horas|hrs|am|pm|%))?/iu';

    public static function unverified(array $after, array $source): array
    {
        $known = self::digits(json_encode($source, JSON_UNESCAPED_UNICODE) ?: '');
        $found = [];

        foreach ($after as $text) {
            preg_match_all(self::PATTERN, (string) $text, $matches);

            foreach ($matches[0] as $match) {
                $value = trim((string) $match);
                $digits = preg_replace('/\D/', '', $value) ?? '';

                if ($digits === '' || in_array($digits, $known, true) || (strlen($digits) === 1 && $value === $digits)) {
                    continue;
                }

                $found[$value] = true;
            }
        }

        return array_slice(array_keys($found), 0, 10);
    }

    private static function digits(string $text): array
    {
        preg_match_all('/\d+(?:[.,:\s]\d+)*/u', $text, $matches);

        return array_values(array_unique(array_map(fn (string $value): string => preg_replace('/\D/', '', $value) ?? '', $matches[0])));
    }
}
