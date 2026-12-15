<?php

declare(strict_types=1);

namespace App\Domain\Help\Support;

final class HelpQuestion
{
    public const MAX_TERMS = 8;

    private const STOPWORDS = [
        'como', 'cual', 'cuales', 'cuando', 'donde', 'para', 'pero', 'porque', 'puedo', 'puede', 'pueden', 'quiero', 'tengo', 'debo', 'hago', 'hacer',
        'esta', 'este', 'esto', 'estos', 'estas', 'esos', 'esas', 'eso', 'otra', 'otro', 'otros', 'otras', 'sobre', 'entre', 'desde', 'hasta', 'tambien',
        'algun', 'alguna', 'alguno', 'cada', 'todo', 'toda', 'todos', 'todas', 'mismo', 'misma', 'sistema', 'ayuda', 'favor', 'gracias', 'hola', 'necesito',
        'donde', 'aqui', 'ahora', 'luego', 'antes', 'despues', 'solo', 'sola', 'tiene', 'tienen', 'esta', 'estan', 'seria', 'sera', 'hay', 'que', 'una', 'uno',
        'unos', 'unas', 'los', 'las', 'del', 'con', 'por', 'sin', 'mis', 'tus', 'sus', 'nuestra', 'nuestro', 'usar', 'cosa', 'cosas', 'forma', 'manera',
    ];

    public static function normalize(string $text): string
    {
        return HelpArticleShape::normalize((string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text));
    }

    public static function terms(string $question): array
    {
        return collect(explode(' ', self::normalize($question)))
            ->filter(fn (string $word): bool => mb_strlen($word) >= 4 && ! in_array($word, self::STOPWORDS, true))
            ->map(fn (string $word): string => mb_strlen($word) >= 7 ? mb_substr($word, 0, mb_strlen($word) - 2) : $word)
            ->unique()
            ->take(self::MAX_TERMS)
            ->values()
            ->all();
    }
}
