<?php

declare(strict_types=1);

use App\Domain\Quotes\Http\Controllers\QuoteFollowUpController;
use Illuminate\Support\Facades\Route;

Route::name('fase2-q.')->controller(QuoteFollowUpController::class)->group(function (): void {
    Route::get('quotes/{code}/follow-up', 'show')->middleware('permission:quotes.view')->name('quotes.follow-up.show');

    Route::middleware('permission:quotes.send')->group(function (): void {
        Route::post('quotes/{code}/follow-up/pause', 'pause')->name('quotes.follow-up.pause');
        Route::post('quotes/{code}/follow-up/resume', 'resume')->name('quotes.follow-up.resume');
        Route::post('quotes/{code}/follow-up/stop', 'stop')->name('quotes.follow-up.stop');
    });

    Route::middleware('permission:admin.settings.manage')->group(function (): void {
        Route::get('settings/quote-follow-up', 'settings')->name('settings.quote-follow-up.show');
        Route::put('settings/quote-follow-up', 'updateSettings')->name('settings.quote-follow-up.update');
    });
});
