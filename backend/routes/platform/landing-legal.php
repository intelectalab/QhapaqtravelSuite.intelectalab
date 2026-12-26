<?php

declare(strict_types=1);

use App\Domain\Landing\Http\Controllers\LandingLegalController;
use Illuminate\Support\Facades\Route;

Route::prefix('landing/legal')->name('landing.legal.')->middleware('platform.user:verified,admin.tenant.manage')->controller(LandingLegalController::class)->group(function (): void {
    Route::get('/', 'show')->name('show');
    Route::put('{document}/draft', 'saveDraft')->name('draft.update');
    Route::delete('{document}/draft', 'discardDraft')->name('draft.destroy');
    Route::post('{document}/publish', 'publish')->name('publish');
    Route::post('{document}/versions/{version}/withdraw', 'withdraw')->name('withdraw');
});
