<?php

declare(strict_types=1);

use App\Domain\Help\Http\Controllers\HelpInsightsController;
use Illuminate\Support\Facades\Route;

Route::controller(HelpInsightsController::class)->prefix('help')->name('help.')->group(function (): void {
    Route::get('first-steps', 'firstSteps')->name('first-steps.show');
    Route::post('first-steps/dismiss', 'dismissFirstSteps')->name('first-steps.dismiss');
    Route::post('signals', 'signal')->middleware('throttle:120,1')->name('signals.store');

    Route::middleware('permission:admin.settings.manage')->group(function (): void {
        Route::get('insights', 'insights')->name('insights.show');
        Route::post('insights/searches/resolve', 'resolveSearch')->name('insights.searches.resolve');
    });
});
