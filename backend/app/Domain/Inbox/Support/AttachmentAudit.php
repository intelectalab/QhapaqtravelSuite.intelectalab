<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

final class AttachmentAudit
{
    public static function summary(array $names): string
    {
        $types = collect($names)->map(fn (mixed $name): string => mb_strtolower(pathinfo((string) $name, PATHINFO_EXTENSION)) ?: 'sin extensión')->unique()->sort()->values()->all();
        $count = count($names);

        return ($count === 1 ? '1 archivo' : "{$count} archivos").($types === [] ? '' : ' ('.implode(', ', $types).')');
    }
}
