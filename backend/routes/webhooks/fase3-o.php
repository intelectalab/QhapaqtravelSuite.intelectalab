<?php

declare(strict_types=1);

use App\Domain\Growth\Http\Controllers\GetYourGuideSupplierController;
use App\Domain\Growth\Http\Controllers\OctoSupplierController;
use App\Domain\Growth\Http\Controllers\ViatorSupplierController;
use Illuminate\Support\Facades\Route;

Route::prefix('ota/getyourguide/1')->middleware('throttle:600,1')->controller(GetYourGuideSupplierController::class)->name('fase3-o.ota.getyourguide.')->group(function (): void {
    Route::get('get-availabilities', 'availabilities')->name('availabilities');
    Route::post('reserve', 'reserve')->name('reserve');
    Route::post('cancel-reservation', 'cancelReservation')->name('cancel-reservation');
    Route::post('book', 'book')->name('book');
    Route::post('cancel-booking', 'cancelBooking')->name('cancel-booking');
    Route::get('suppliers/{supplierId}/products', 'products')->where('supplierId', '[A-Za-z0-9]{1,40}')->name('products');
    Route::post('notify', 'notify')->name('notify');
});

Route::prefix('ota/viator')->middleware('throttle:600,1')->controller(ViatorSupplierController::class)->name('fase3-o.ota.viator.')->group(function (): void {
    Route::post('v2/availability/check', 'check')->name('check');
    Route::post('v2/availability/calendar', 'calendar')->name('calendar');
    Route::post('v2/reserve', 'reserve')->name('reserve');
    Route::post('tourlist', 'tourList')->name('tourlist');
    Route::post('booking', 'booking')->name('booking');
    Route::post('booking-cancellation', 'cancellation')->name('cancellation');
    Route::post('booking-amendment', 'amendment')->name('amendment');
});

Route::prefix('ota/civitatis/octo')->middleware('throttle:600,1')->controller(OctoSupplierController::class)->name('fase3-o.ota.civitatis.')->group(function (): void {
    Route::get('health', 'health')->name('health');
    Route::get('products', 'products')->name('products');
    Route::get('products/{id}', 'product')->where('id', '[A-Za-z0-9._-]{1,120}')->name('product');
    Route::post('availability', 'availability')->name('availability');
    Route::post('bookings', 'hold')->name('hold');
    Route::post('bookings/{uuid}/confirm', 'confirm')->whereUuid('uuid')->name('confirm');
    Route::get('bookings/{uuid}', 'show')->whereUuid('uuid')->name('show');
    Route::delete('bookings/{uuid}', 'cancel')->whereUuid('uuid')->name('destroy');
    Route::post('bookings/{uuid}/cancel', 'cancel')->whereUuid('uuid')->name('cancel');
});
