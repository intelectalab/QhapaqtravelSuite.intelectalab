<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Support;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class SitePhotoRule
{
    public const SECTION = 'catalog';

    public const RECOMMENDED = 3;

    public const MAX_MINIMUM = 10;

    public const SITE_CHANNELS = ['ecommerce', 'cms'];

    public function __construct(private readonly TenantSettings $settings) {}

    public static function withDefaults(array $values): array
    {
        return ['site_min_photos' => max(0, min(self::MAX_MINIMUM, (int) ($values['site_min_photos'] ?? 0)))];
    }

    public function minimum(): int
    {
        return self::withDefaults($this->settings->section(self::SECTION))['site_min_photos'];
    }

    public function visible(string $productId): int
    {
        return DB::table('catalog_product_media')->where('product_id', $productId)->where('is_visible', true)->count();
    }

    public function summary(): array
    {
        return ['recommended' => self::RECOMMENDED, 'minimum' => $this->minimum()];
    }

    public function ensure(object $product): void
    {
        $minimum = $this->minimum();

        if ($minimum === 0) {
            return;
        }

        $visible = $this->visible((string) $product->id);

        if ($visible < $minimum) {
            throw ApiException::unprocessable('CAT-BR-29', "Tu agencia pide al menos {$minimum} ".($minimum === 1 ? 'foto visible' : 'fotos visibles')." para publicar en el sitio y {$product->code} tiene {$visible}. Súbelas en la sección Carrusel y vuelve a publicar.", ['minimum' => $minimum, 'visible' => $visible]);
        }
    }
}
