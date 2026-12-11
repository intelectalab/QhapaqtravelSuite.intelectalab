<?php

declare(strict_types=1);

use App\Domain\Site\Http\Controllers\SiteBlogController;
use App\Domain\Site\Http\Middleware\ScopeSiteTenant;
use Illuminate\Support\Facades\Route;

Route::middleware(['public.site', ScopeSiteTenant::class])->name('tanda-12dic-g2.site.')->group(function (): void {
    Route::get('post-categories', [SiteBlogController::class, 'categories'])->name('post-categories.index');
});
