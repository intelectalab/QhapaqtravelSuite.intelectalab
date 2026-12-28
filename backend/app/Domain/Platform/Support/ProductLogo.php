<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

final class ProductLogo
{
    public const MIME = 'image/png';

    private const OFFICIAL = 'KipuControl';

    public static function bytes(): ?string
    {
        $path = resource_path('marca/kipucontrol-horizontal.png');

        return ProductName::current()->name() === self::OFFICIAL && is_file($path) ? (string) file_get_contents($path) : null;
    }

    public static function dataUri(): ?string
    {
        $bytes = self::bytes();

        return $bytes === null ? null : 'data:'.self::MIME.';base64,'.base64_encode($bytes);
    }
}
