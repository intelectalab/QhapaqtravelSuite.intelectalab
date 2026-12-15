<?php

declare(strict_types=1);

use App\Domain\Finance\Http\Controllers\ThirdPartyBookingController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:finance.payables')->prefix('finance/third-party-bookings')->name('fase3-i.finance.third-party-bookings.')->controller(ThirdPartyBookingController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('reconcile', 'reconcile')->middleware('throttle:6,1')->name('reconcile');
    Route::post('{id}/accept-provider-amount', 'accept')->name('accept');
});
