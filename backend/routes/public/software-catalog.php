<?php

declare(strict_types=1);

use App\Domain\Landing\Http\Controllers\LandingLegalController;
use App\Domain\Landing\Http\Controllers\LandingSiteController;
use App\Domain\Platform\Http\Controllers\PublicSoftwareController;
use Illuminate\Support\Facades\Route;

Route::prefix('software')->name('software.')->group(function (): void {
    Route::get('plans', [PublicSoftwareController::class, 'plans'])->name('plans');
    Route::get('overview', [PublicSoftwareController::class, 'overview'])->name('overview');
    Route::get('brand', [PublicSoftwareController::class, 'brand'])->name('brand');
    Route::get('site-content', [LandingSiteController::class, 'published'])->name('site-content');
    Route::get('legal', [LandingLegalController::class, 'status'])->name('legal.status');
    Route::get('legal/{document}', [LandingLegalController::class, 'published'])->name('legal.show');
});
