<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Site\Support\SiteDesignStudio;
use Illuminate\Support\Carbon;

final class PurgeSiteImages extends TenantJob
{
    public const QUEUE = 'low';

    protected function run(): string
    {
        $count = app(SiteDesignStudio::class)->purgeDeletedImages(Carbon::now()->subDays(SiteDesignStudio::PURGE_AFTER_DAYS));

        return $count === 0 ? 'Sin imágenes por depurar' : self::plural($count, 'imagen depurada', 'imágenes depuradas');
    }
}
