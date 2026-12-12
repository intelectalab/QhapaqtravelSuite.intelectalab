<?php

declare(strict_types=1);

use App\Domain\Marketing\Http\Controllers\MeasurementController;
use Illuminate\Support\Facades\Route;

Route::name('tanda-13dic-h3.')->controller(MeasurementController::class)->middleware('permission:marketing.campaigns.manage')->group(function (): void {
    Route::get('marketing/measurement', 'show')->name('marketing.measurement.show');
    Route::put('marketing/measurement', 'update')->name('marketing.measurement.update');
    Route::delete('marketing/email-blocks/{id}', 'unblock')->whereUuid('id')->name('marketing.email-blocks.destroy');
});
