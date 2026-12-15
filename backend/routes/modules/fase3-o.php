<?php

declare(strict_types=1);

use App\Domain\Growth\Http\Controllers\OtaChannelController;
use App\Domain\Growth\Http\Controllers\OtaSettlementController;
use Illuminate\Support\Facades\Route;

Route::post('channels/ota/bookings/{id}/cancelled-in-ota', [OtaChannelController::class, 'cancelledInOta'])->middleware('permission:channels.ota.manage')->whereUuid('id')->name('fase3-o.channels.ota.bookings.cancelled');

Route::middleware('permission:finance.payments.register|finance.profitability')->controller(OtaSettlementController::class)->name('fase3-o.ota-settlements.')->group(function (): void {
    Route::get('finance/ota-settlements/overview', 'overview')->name('overview');
    Route::get('finance/ota-settlements/differences', 'differences')->name('differences');
    Route::get('finance/ota-settlements', 'index')->name('index');
    Route::get('finance/ota-settlements/{code}', 'show')->name('show');
    Route::get('finance/ota-settlements/{code}/lines', 'lines')->name('lines');
    Route::middleware('permission:finance.payments.register')->group(function (): void {
        Route::post('finance/ota-settlements', 'store')->middleware('throttle:20,1')->name('store');
        Route::patch('finance/ota-settlements/{code}', 'update')->name('update');
        Route::post('finance/ota-settlements/{code}/rematch', 'rematch')->name('rematch');
        Route::delete('finance/ota-settlements/{code}', 'destroy')->name('destroy');
        Route::post('finance/ota-settlement-lines/{id}/resolve', 'resolve')->whereUuid('id')->name('lines.resolve');
    });
});
