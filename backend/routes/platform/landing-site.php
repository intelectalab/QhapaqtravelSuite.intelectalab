<?php

declare(strict_types=1);

use App\Domain\Landing\Http\Controllers\LandingSiteController;
use Illuminate\Support\Facades\Route;

Route::prefix('landing/site')->name('landing.site.')->middleware('platform.user:verified,admin.tenant.manage')->controller(LandingSiteController::class)->group(function (): void {
    Route::get('/', 'show')->name('show');
    Route::put('pages/{page}/layout', 'saveLayout')->name('layout');
    Route::put('pages/{page}/sections/{section}', 'saveSection')->name('sections.update');
    Route::post('pages/{page}/sections/{section}/reset', 'resetSection')->name('sections.reset');
    Route::post('photos', 'storePhoto')->middleware('throttle:30,1')->name('photos.store');
    Route::post('photos/{key}', 'savePhoto')->middleware('throttle:30,1')->name('photos.update');
    Route::delete('photos/{key}', 'removePhoto')->name('photos.destroy');
});
