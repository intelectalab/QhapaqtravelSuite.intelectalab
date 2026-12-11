<?php

declare(strict_types=1);

namespace App\Domain\Shared\Http;

use Illuminate\Http\Request;

final class Includes
{
    public static function wants(Request $request, string $block): bool
    {
        if (! $request->has('include')) {
            return true;
        }

        return in_array($block, array_map('trim', explode(',', (string) $request->query('include'))), true);
    }
}
